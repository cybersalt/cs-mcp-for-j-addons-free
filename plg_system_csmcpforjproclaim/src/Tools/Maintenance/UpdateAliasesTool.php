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
use Joomla\CMS\User\User;

/**
 * Admin Center → Reset Alias: fill in every empty alias on messages, series,
 * teachers and message types from the title, unique per table. Runs
 * Cwmalias::updateAlias() (aliasUpdate / aliasUpdateXHR). Aliases that are
 * already set are never touched.
 */
final class UpdateAliasesTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	/** Cwmalias::getObjects(). */
	private const TABLES = [
		'#__bsms_series'       => ['series', 'series_text'],
		'#__bsms_studies'      => ['messages', 'studytitle'],
		'#__bsms_message_type' => ['message_types', 'message_type'],
		'#__bsms_teachers'     => ['teachers', 'teachername'],
	];

	public function getName(): string { return 'update_proclaim_aliases'; }

	public function getDescription(): string
	{
		return 'Fill in missing URL aliases on Proclaim messages, series, teachers and message types from their titles, '
			. 'like Administration → Reset Alias. Only empty aliases are written; existing ones are kept. Without confirm it '
			. 'returns how many records per type have no alias; confirm: true fills them and returns how many were written. '
			. 'Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['confirm' => $this->mtConfirmProperty('write the missing aliases')],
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
		// CwmadminController::execute(): global core.admin.
		$this->pcRequireSuperUser($actor, 'Updating Proclaim aliases');

		$before = $this->missing();

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview'           => true,
				'missing_alias'     => $before,
				'note'              => 'Nothing was changed. Records without a title stay without an alias. Call again with confirm: true to fill them.',
			]);
		}

		$written = \CWM\Component\Proclaim\Administrator\Helper\Cwmalias::updateAlias();
		$after   = $this->missing();

		$this->mtLog('alias update: ' . $written . ' aliases written');

		return ToolResult::json([
			'aliases_written'         => $written,
			'still_missing'           => $after,
			'success'                 => array_sum(array_column($after, 'with_title')) === 0,
		]);
	}

	private function missing(): array
	{
		$db  = $this->db;
		$out = [];

		foreach (self::TABLES as $table => [$label, $titleField]) {
			$row = $db->setQuery(
				$db->getQuery(true)
					->select([
						'COUNT(*) AS ' . $db->quoteName('total'),
						'SUM(CASE WHEN ' . $db->quoteName($titleField) . ' <> ' . $db->quote('') . ' THEN 1 ELSE 0 END) AS ' . $db->quoteName('with_title'),
					])
					->from($db->quoteName($table))
					->where('(' . $db->quoteName('alias') . ' IS NULL OR ' . $db->quoteName('alias') . ' = ' . $db->quote('') . ')')
			)->loadAssoc();

			$out[$label] = ['empty_alias' => (int) ($row['total'] ?? 0), 'with_title' => (int) ($row['with_title'] ?? 0)];
		}

		return $out;
	}
}
