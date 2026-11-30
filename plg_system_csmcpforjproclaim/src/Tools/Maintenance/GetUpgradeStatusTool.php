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
use CWM\Component\Proclaim\Administrator\Helper\CwmupgradeHelper;
use Joomla\CMS\User\User;

/**
 * Admin Center → Upgrade (9.x → 10.x wizard), the detection step:
 * CwmadminController::detectUpgradeXHR() → CwmupgradeHelper::detect9xSchema(),
 * meetsMinimumVersion(), get9xInfo(); plus isSchemaOutOfDate(), the banner
 * Proclaim shows when its tables are behind the installed version.
 */
final class GetUpgradeStatusTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'get_proclaim_upgrade_status'; }

	public function getDescription(): string
	{
		return 'Check whether this site still has a Proclaim 9.x database that needs Proclaim\'s 9.x → 10.x upgrade wizard '
			. '(the 9.x version found, whether it is 9.2.0 or later as the wizard requires, and the record counts it would '
			. 'upgrade), and whether Proclaim\'s database schema is behind its installed version. If an upgrade is needed, '
			. 'run the steps with run_proclaim_upgrade_step. Super Users only.';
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
		// detectUpgradeXHR is a CwmadminController task: global core.admin.
		$this->pcRequireSuperUser($actor, 'Proclaim\'s upgrade wizard');

		$detection = CwmupgradeHelper::detect9xSchema();

		if ($detection['detected']) {
			$detection['meets_minimum'] = CwmupgradeHelper::meetsMinimumVersion((string) $detection['version']);
			$detection['record_counts'] = CwmupgradeHelper::get9xInfo();
		}

		$outOfDate = CwmupgradeHelper::isSchemaOutOfDate();

		return ToolResult::json([
			'legacy_9x_schema_detected' => (bool) $detection['detected'],
			'legacy_version'            => $detection['version'] !== '' ? $detection['version'] : null,
			'meets_minimum_9_2_0'       => $detection['meets_minimum'] ?? null,
			'record_counts'             => $detection['record_counts'] ?: null,
			'schema_out_of_date'        => $outOfDate,
			'next'                      => $detection['detected']
				? (($detection['meets_minimum'] ?? false)
					? 'Run run_proclaim_upgrade_step with step backup, then params, schema, data, assets, verify, in that order.'
					: 'The 9.x data is older than 9.2.0: update the old site to Proclaim 9.2.x first; the wizard refuses older data.')
				: 'No 9.x upgrade is needed.' . ($outOfDate !== null ? ' The schema is behind: run Joomla\'s Extensions → Database → Fix (or MCP for J\'s fix_database_schema).' : ''),
		]);
	}
}
