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
use CWM\Component\Proclaim\Administrator\Lib\Cwmassets;
use Joomla\CMS\User\User;

/**
 * Admin Center → Asset Check → Fix. The three fixes CwmassetsController offers:
 *
 *   clean_up      cleanupAssetsXHR → Cwmassets::fixAllAssets() (orphans, empty-rule rows, parents, tree)
 *   fix_records   fixAssetBatchXHR → Cwmassets::fixSingleRecord() per record, in batches
 *   rebuild_tree  rebuildAssetTreeXHR → Joomla's Asset::rebuild()
 */
final class FixAssetsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	public function getName(): string { return 'fix_proclaim_assets'; }

	public function getDescription(): string
	{
		return 'Repair Proclaim\'s permission assets, like Administration → Asset Check → Fix. action "clean_up" (default, '
			. 'what Proclaim\'s Fix button does) removes orphaned and empty-rule asset rows, re-parents the rest and rebuilds the '
			. 'tree; records keep their custom permissions. "fix_records" checks every record of one or all tables in batches '
			. '(offset/batch_size, call again while more is true); "rebuild_tree" only rebuilds Joomla\'s asset tree. Without '
			. 'confirm it returns the current status from check_proclaim_assets; confirm: true runs it and returns the status '
			. 'after. Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'action'     => ['type' => 'string', 'enum' => ['clean_up', 'fix_records', 'rebuild_tree'], 'default' => 'clean_up'],
				'table'      => ['type' => 'string', 'description' => 'fix_records: one table (e.g. #__bsms_studies); default every Proclaim table.'],
				'offset'     => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'fix_records: start at this row of the table.'],
				'batch_size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'default' => 100, 'description' => 'fix_records: rows per table in this call.'],
				'confirm'    => $this->mtConfirmProperty('run the fix'),
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// Reached only from the Admin Center (global core.admin); it rewrites #__assets, so Super Users only.
		$this->pcRequireSuperUser($actor, 'Fixing Proclaim\'s permission assets');

		$action = (string) ($arguments['action'] ?? 'clean_up');

		if (!\in_array($action, ['clean_up', 'fix_records', 'rebuild_tree'], true)) {
			throw new \InvalidArgumentException('action must be clean_up, fix_records or rebuild_tree.');
		}

		$objects = Cwmassets::getAssetObjects();
		$tables  = array_column($objects, 'assetname', 'name');
		$table   = (string) ($arguments['table'] ?? '');

		if ($table !== '' && !isset($tables[$table])) {
			throw new \InvalidArgumentException('table must be one of: ' . implode(', ', array_keys($tables)) . '.');
		}

		$before = $this->totals();

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview'      => true,
				'action'       => $action,
				'status_now'   => $before,
				'note'         => 'Nothing was changed. clean_up deletes asset rows that carry no permissions (records then inherit '
					. 'Proclaim\'s permissions, as Proclaim intends) and rows whose record no longer exists; custom permissions are kept. '
					. 'Call again with confirm: true.',
			]);
		}

		$parentId = Cwmassets::ensureParentAsset();

		if ($parentId < 1) {
			throw new \RuntimeException('Proclaim\'s own permission asset (com_proclaim) is missing and could not be created. Nothing was changed.');
		}

		$out = ['action' => $action];

		if ($action === 'clean_up') {
			Cwmassets::fixAllAssets();
		} elseif ($action === 'rebuild_tree') {
			(new \Joomla\CMS\Table\Asset($this->db))->rebuild();
		} else {
			$offset    = max(0, (int) ($arguments['offset'] ?? 0));
			$batchSize = max(1, min(1000, (int) ($arguments['batch_size'] ?? 100)));
			$more      = false;
			$perTable  = [];

			foreach ($table !== '' ? [$table => $tables[$table]] : $tables as $name => $assetName) {
				[$processed, $fixed, $total] = $this->fixBatch($name, $assetName, $offset, $batchSize, $parentId);
				$perTable[$name] = ['processed' => $processed, 'fixed' => $fixed, 'rows_in_table' => $total];
				$more            = $more || $offset + $batchSize < $total;
			}

			$out['tables']      = $perTable;
			$out['more']        = $more;
			$out['next_offset'] = $more ? $offset + $batchSize : null;
		}

		$after = $this->totals();
		$this->mtLog('asset fix (' . $action . ')');

		return ToolResult::json($out + [
			'status_before' => $before,
			'status_after'  => $after,
			'clean'         => !Cwmassets::hasAnyDrift($this->db, $parentId),
		]);
	}

	/** CwmassetsController::fixAssetBatchXHR() lines 241-277. */
	private function fixBatch(string $table, string $assetName, int $offset, int $batchSize, int $parentId): array
	{
		$db    = $this->db;
		$total = (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName($table)))->loadResult();

		$rows = $db->setQuery(
			$db->getQuery(true)
				->select([$db->quoteName('j.id'), $db->quoteName('j.asset_id'), $db->quoteName('a.id', 'aid'), $db->quoteName('a.parent_id'), $db->quoteName('a.rules')])
				->from($db->quoteName($table, 'j'))
				->leftJoin($db->quoteName('#__assets', 'a') . ' ON ' . $db->quoteName('a.id') . ' = ' . $db->quoteName('j.asset_id'))
				->order($db->quoteName('j.id'))
				->setLimit($batchSize, $offset)
		)->loadObjectList();

		$fixed = 0;

		foreach ($rows ?: [] as $item) {
			if (Cwmassets::fixSingleRecord($db, $table, $assetName, $item, $parentId)) {
				$fixed++;
			}
		}

		return [\count($rows ?: []), $fixed, $total];
	}

	private function totals(): array
	{
		$totals = ['numrows' => 0, 'inherited' => 0, 'custom_rules' => 0, 'needs_cleanup' => 0, 'drifted' => 0, 'orphans' => 0];

		foreach (Cwmassets::getAssetStatus() as $row) {
			foreach (array_keys($totals) as $key) {
				$totals[$key] += (int) ($row[$key] ?? 0);
			}
		}

		return $totals;
	}
}
