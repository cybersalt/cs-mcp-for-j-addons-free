<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use CWM\Component\Proclaim\Administrator\Helper\CwmschemaorgHelper;
use Joomla\CMS\User\User;

/**
 * Admin Center → Schema.org Sync, and the "refresh this item" link Proclaim
 * shows after a save. Runs CwmschemaorgHelper::syncChunk() in the same
 * cursor loop as schemaSyncXHR (lines 1939-1999), and syncOne() for
 * schemaForceRefresh (lines 2010-2030).
 */
final class SyncSchemaTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	private const CONTEXTS = [
		'message' => 'com_proclaim.cwmmessage',
		'teacher' => 'com_proclaim.teacher',
		'series'  => 'com_proclaim.serie',
	];

	public function getName(): string { return 'sync_proclaim_schema'; }

	public function getDescription(): string
	{
		return 'Rebuild the Schema.org (structured data) rows Joomla shows for Proclaim messages, teachers and series, like '
			. 'Administration → Schema.org Sync. mode "new" only adds missing rows, "smart" (default) also refreshes rows '
			. 'nobody edited by hand, "force" overwrites hand edits too (needs confirm: true). Large sites are done in '
			. 'chunks of 100: if done is false, call again with the returned cursor. Pass item_type + item_id instead to '
			. 'refresh one item (Proclaim\'s "refresh schema" link). Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'mode'       => ['type' => 'string', 'enum' => ['new', 'smart', 'force'], 'default' => 'smart'],
				'cursor'     => [
					'type'        => 'object',
					'description' => 'Where to resume, from a previous call: {"type": "messages|teachers|series", "last_id": n}.',
					'properties'  => ['type' => ['type' => 'string', 'enum' => ['messages', 'teachers', 'series']], 'last_id' => ['type' => 'integer']],
				],
				'max_chunks' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 20, 'description' => 'Chunks of 100 items to run in this call.'],
				'item_type'  => ['type' => 'string', 'enum' => array_keys(self::CONTEXTS), 'description' => 'Refresh just one item: its type.'],
				'item_id'    => ['type' => 'integer', 'minimum' => 1, 'description' => 'Refresh just one item: its id.'],
				'confirm'    => $this->mtConfirmProperty('overwrite hand-edited Schema.org data (mode force or a single-item refresh)'),
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// CwmadminController::execute(): global core.admin for schemaSyncXHR and schemaForceRefresh.
		$this->pcRequireSuperUser($actor, 'Syncing Schema.org data');

		if (isset($arguments['item_type']) || isset($arguments['item_id'])) {
			return $this->one($arguments);
		}

		$mode = (string) ($arguments['mode'] ?? CwmschemaorgHelper::SYNC_SMART);

		if (!\in_array($mode, [CwmschemaorgHelper::SYNC_NEW, CwmschemaorgHelper::SYNC_SMART, CwmschemaorgHelper::SYNC_FORCE], true)) {
			throw new \InvalidArgumentException('mode must be new, smart or force.');
		}

		if ($mode === CwmschemaorgHelper::SYNC_FORCE && !$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview' => true,
				'note'    => 'mode force rewrites every message, teacher and series Schema.org row, including ones edited by hand on the '
					. 'Schema tab. Nothing was changed. Call again with confirm: true, or use mode smart to keep hand edits.',
			]);
		}

		$cursor = (array) ($arguments['cursor'] ?? []);
		$type   = \in_array($cursor['type'] ?? '', ['messages', 'teachers', 'series'], true) ? (string) $cursor['type'] : 'messages';
		$lastId = max(0, (int) ($cursor['last_id'] ?? 0));
		$max    = max(1, min(200, (int) ($arguments['max_chunks'] ?? 20)));
		$counts = ['messages' => 0, 'teachers' => 0, 'series' => 0, 'skipped' => 0];
		$done   = false;
		$chunks = 0;

		while (!$done && $chunks < $max) {
			$result = CwmschemaorgHelper::syncChunk($mode, $type, $lastId);

			foreach ($counts as $key => $value) {
				$counts[$key] = $value + (int) ($result['counts'][$key] ?? 0);
			}

			$advanced = $result['type'] !== $type || (int) $result['lastId'] !== $lastId;
			$type     = (string) $result['type'];
			$lastId   = (int) $result['lastId'];
			$done     = (bool) $result['done'];
			$chunks++;

			if (!$done && !$advanced) {
				// The same guard syncAll() has: a cursor that stops moving ends the walk.
				break;
			}
		}

		$this->mtLog('Schema.org sync (' . $mode . '): ' . $counts['messages'] . ' messages, ' . $counts['teachers'] . ' teachers, ' . $counts['series'] . ' series');

		return ToolResult::json([
			'mode'    => $mode,
			'synced'  => $counts,
			'done'    => $done,
			'cursor'  => $done ? null : ['type' => $type, 'last_id' => $lastId],
			'note'    => $done ? 'Every item has been processed.' : 'Not finished: call again with this cursor (and the same mode) to continue.',
		]);
	}

	private function one(array $arguments): ToolResult
	{
		$itemType = (string) ($arguments['item_type'] ?? '');
		$itemId   = (int) ($arguments['item_id'] ?? 0);

		if (!isset(self::CONTEXTS[$itemType]) || $itemId < 1) {
			throw new \InvalidArgumentException('To refresh one item pass both item_type (message, teacher or series) and item_id.');
		}

		$table = ['message' => '#__bsms_studies', 'teacher' => '#__bsms_teachers', 'series' => '#__bsms_series'][$itemType];

		if ($this->pcRow($table, $itemId) === null) {
			throw new \InvalidArgumentException('No Proclaim ' . $itemType . ' with id ' . $itemId . '.');
		}

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview' => true,
				'note'    => 'This rebuilds the ' . $itemType . '\'s Schema.org data from its current fields and replaces anything edited by hand on its Schema tab. Nothing was changed. Call again with confirm: true.',
			]);
		}

		$ok = CwmschemaorgHelper::syncOne($itemId, self::CONTEXTS[$itemType]);

		if ($ok) {
			$this->mtLog('Schema.org refresh of ' . $itemType . ' #' . $itemId);
		}

		return ToolResult::json(['item_type' => $itemType, 'item_id' => $itemId, 'refreshed' => $ok]);
	}
}
