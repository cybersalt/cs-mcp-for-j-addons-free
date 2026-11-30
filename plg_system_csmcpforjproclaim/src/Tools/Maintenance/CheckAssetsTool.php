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
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * Admin Center → Asset Check: the per-table permission-asset status Proclaim's
 * Assets screen shows (CwmassetsController::checkAssetsXHR → Cwmassets::
 * getAssetStatus()), plus the table list getAssetTablesXHR feeds the fixer.
 */
final class CheckAssetsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	public function getName(): string { return 'check_proclaim_assets'; }

	public function getDescription(): string
	{
		return 'Check Proclaim\'s permission assets (#__assets rows), like Administration → Asset Check. Per table it returns: '
			. 'numrows, inherited (no own asset, permissions come from Proclaim: the normal state), custom_rules (records with '
			. 'their own permissions), needs_cleanup (asset rows with empty rules), drifted (asset under the wrong parent) and '
			. 'orphans (asset rows whose record is gone), and whether anything needs fixing. Fix with fix_proclaim_assets. '
			. 'Super Users only.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		/*
		 * CwmassetsController itself only sits behind core.manage, but Proclaim
		 * reaches it solely from the Admin Center, whose view and controller ask
		 * global core.admin; this tool asks the same.
		 */
		$this->pcRequireSuperUser($actor, 'Checking Proclaim\'s permission assets');

		$tables = [];
		$totals = ['numrows' => 0, 'inherited' => 0, 'custom_rules' => 0, 'needs_cleanup' => 0, 'drifted' => 0, 'orphans' => 0];

		foreach (Cwmassets::getAssetStatus() as $row) {
			$entry = [
				'table'         => (string) $row['tablename'],
				'section'       => (string) $row['assetname'],
				'label'         => Text::_((string) $row['realname']),
			];

			foreach (array_keys($totals) as $key) {
				$entry[$key]   = (int) ($row[$key] ?? 0);
				$totals[$key] += $entry[$key];
			}

			$tables[] = $entry;
		}

		$parentId = (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName('id'))
				->from($this->db->quoteName('#__assets'))
				->where($this->db->quoteName('name') . ' = ' . $this->db->quote('com_proclaim'))
		)->loadResult();

		$drift = $parentId > 0 && Cwmassets::hasAnyDrift($this->db, $parentId);

		return ToolResult::json([
			'proclaim_parent_asset_exists' => $parentId > 0,
			'needs_fix'                    => $parentId === 0 || $drift,
			'totals'                       => $totals,
			'tables'                       => $tables,
			'next'                         => ($parentId === 0 || $drift)
				? 'Run fix_proclaim_assets (preview first, then confirm: true).'
				: 'Nothing to fix.',
		]);
	}
}
