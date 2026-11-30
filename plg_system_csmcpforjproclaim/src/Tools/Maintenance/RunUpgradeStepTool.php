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
use CWM\Component\Proclaim\Administrator\Lib\Cwmbackup;
use Joomla\CMS\User\User;

/**
 * Admin Center → Upgrade wizard (9.x → 10.x), one step per call, each the
 * CwmadminController task the wizard calls (lines 2680-2902):
 *
 *   backup  upgradeBackupXHR  Cwmbackup::exportdb(2)
 *   params  upgradeParamsXHR  CwmupgradeHelper::convertIniToJson()
 *   schema  upgradeSchemaXHR  resetSchemaVersion() + runSchemaMigration()
 *   data    upgradeDataXHR    runDataFixes()
 *   assets  upgradeAssetsXHR  rebuildAssets()
 *   verify  upgradeVerifyXHR  verify(), then cleanup9xArtifacts() only when verify succeeds
 *
 * Refused unless detect9xSchema() finds a 9.x database: outside an upgrade the
 * schema step would reset Proclaim's schema version and replay every update.
 */
final class RunUpgradeStepTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	private const STEPS = ['backup', 'params', 'schema', 'data', 'assets', 'verify'];

	public function getName(): string { return 'run_proclaim_upgrade_step'; }

	public function getDescription(): string
	{
		return 'Run one step of Proclaim\'s 9.x → 10.x upgrade wizard: backup, params (INI → JSON), schema (replays every SQL '
			. 'update), data (menus, access, language, players, templates, teachers...), assets (permissions), verify (checks '
			. 'the 10.x tables and, only if they are all there, drops the 9.x version tables). Run them in that order. Only '
			. 'works while get_proclaim_upgrade_status reports a 9.x database (9.2.0 or later); otherwise it refuses. Without '
			. 'confirm it previews; confirm: true runs the step. Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'step'    => ['type' => 'string', 'enum' => self::STEPS],
				'confirm' => $this->mtConfirmProperty('run this upgrade step'),
			],
			'required'             => ['step'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// The upgrade*XHR tasks are CwmadminController tasks: global core.admin.
		$this->pcRequireSuperUser($actor, 'Proclaim\'s upgrade wizard');

		$step = (string) ($arguments['step'] ?? '');

		if (!\in_array($step, self::STEPS, true)) {
			throw new \InvalidArgumentException('step must be one of ' . implode(', ', self::STEPS) . '.');
		}

		$detection = CwmupgradeHelper::detect9xSchema();

		if (!$detection['detected']) {
			throw new \RuntimeException('There is no Proclaim 9.x database on this site, so there is nothing to upgrade and the wizard\'s steps would only '
				. 'replay updates on a current database. Nothing was changed. (For a schema that is merely behind, use Joomla\'s Database Fix.)');
		}

		if (!CwmupgradeHelper::meetsMinimumVersion((string) $detection['version'])) {
			throw new \RuntimeException('The 9.x data is version ' . ($detection['version'] ?: 'unknown') . '; Proclaim\'s wizard needs 9.2.0 or later. Update the old site to 9.2.x first. Nothing was changed.');
		}

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview'        => true,
				'step'           => $step,
				'legacy_version' => $detection['version'],
				'record_counts'  => CwmupgradeHelper::get9xInfo(),
				'note'           => 'Nothing was changed. Run the steps in order (backup, params, schema, data, assets, verify). Call again with confirm: true.',
			]);
		}

		$result = match ($step) {
			'backup' => (static function (): array {
				$ok = (new Cwmbackup())->exportdb(2);

				return ['success' => $ok, 'message' => $ok ? 'Backup saved to [site root]/media/com_proclaim/backup (see list_proclaim_backups).' : 'Backup failed'];
			})(),
			'params' => ['success' => true] + CwmupgradeHelper::convertIniToJson(),
			'schema' => CwmupgradeHelper::resetSchemaVersion()
				? CwmupgradeHelper::runSchemaMigration()
				: ['success' => false, 'message' => 'Could not reset schema version'],
			'data'   => (static function (): array {
				$r = CwmupgradeHelper::runDataFixes();

				return $r + ['success' => empty($r['errors'])];
			})(),
			'assets' => CwmupgradeHelper::rebuildAssets(),
			'verify' => (static function (): array {
				$r                      = CwmupgradeHelper::verify();
				$r['artifacts_dropped'] = $r['success'] ? CwmupgradeHelper::cleanup9xArtifacts() : 0;

				return $r;
			})(),
		};

		$this->pcTakeQueuedMessages();
		$this->mtLog('upgrade wizard step ' . $step . (($result['success'] ?? false) ? '' : ' (failed)'));

		return ToolResult::json(['step' => $step] + $this->mtRelativeAll($result));
	}
}
