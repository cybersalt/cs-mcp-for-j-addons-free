<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimTypes;
use Joomla\CMS\User\User;

/**
 * The Check-in button of every Proclaim list (AdminController::checkin() →
 * the type's model checkin()): a row someone left open in an edit screen is
 * released. Joomla's own rule applies per row: your own check-outs, or anyone's
 * with Manage on Global Check-in (FormModel::checkin()).
 */
final class CheckInRecordsTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'checkin_proclaim_records'; }

	public function getDescription(): string
	{
		return 'Check in Proclaim records left checked out (open in someone\'s edit screen), like the Check-in button on '
			. 'Proclaim\'s lists. type is the record type (message, mediafile, teacher, serie, topic, location, messagetype, '
			. 'server, podcast, template, templatecode, comment, playlist). Your own check-outs always; other people\'s need '
			. 'Manage on Joomla\'s Global Check-in. Returns which ids were checked in and why any were not.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'type' => ['type' => 'string', 'enum' => array_keys(ProclaimTypes::TYPES)],
				'ids'  => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 100],
			],
			'required'             => ['type', 'ids'],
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
		$this->pcRequireRead($actor);

		$t   = ProclaimTypes::get((string) ($arguments['type'] ?? ''));
		$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['ids'] ?? [])))));

		if ($ids === [] || \count($ids) > 100) {
			throw new \InvalidArgumentException('ids must list 1 to 100 record ids.');
		}

		$model = $this->pcModel($t['model']);
		$out   = [];

		foreach ($ids as $id) {
			$row = $this->pcRow($t['table'], $id);

			if ($row === null) {
				$out[] = ['id' => $id, 'ok' => false, 'reason' => 'no such ' . $t['label']];
				continue;
			}

			$this->pcRequireCampusAccess($actor, $row, ucfirst($t['label']) . ' ' . $id);

			$by = (int) ($row['checked_out'] ?? 0);

			if ($by === 0) {
				$out[] = ['id' => $id, 'ok' => true, 'was_checked_out_by' => null];
				continue;
			}

			$ok    = (bool) $model->checkin($id);
			$after = (int) ($this->pcRow($t['table'], $id)['checked_out'] ?? 0);

			if ($ok && $after === 0) {
				$this->pcLog('UPDATED', $t['title'] !== '' ? (string) ($row[$t['title']] ?? '') : '', $t['log'], $id);
			}

			$out[] = ['id' => $id, 'ok' => $ok && $after === 0, 'was_checked_out_by' => $by, 'reason' => $ok && $after === 0 ? null : ($this->pcModelErrors($model) ?: 'still checked out')];
		}

		return ToolResult::json(['type' => $t['type'], 'results' => $out]);
	}
}
