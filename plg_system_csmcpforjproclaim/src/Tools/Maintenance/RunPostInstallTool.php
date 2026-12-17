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
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Backup\BackupSupport;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use CWM\Component\Proclaim\Administrator\Lib\Cwmbackup;
use Joomla\CMS\User\User;
use Joomla\Filesystem\Folder;

/**
 * CwminstallController (browse / run / clear): Proclaim's post-install and
 * post-update runner. Joomla's installer redirects to it after every install or
 * update (proclaim.script.php postflight); it applies pending SQL and PHP
 * migration steps, then the finishing steps (assets, menus, guided tours,
 * update site, Database Fix...). When Proclaim is updated without that
 * redirect (CLI, MCP for J's install_extension, an update site run by cron),
 * it never runs; this tool runs it.
 *
 * CwminstallModel::startScanning() + run() until it reports finished, in one
 * request. With pending migrations a Proclaim backup is taken first: before
 * 10.7.10 Proclaim's runner called CwmdbHelper::resetdb() (wiped every
 * Proclaim table) when a migration step failed; since 10.7.10 a failed step
 * stops the migration and keeps the steps before it, which a backup still
 * makes easy to undo.
 */
final class RunPostInstallTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;
	use BackupSupport;

	public function getName(): string { return 'run_proclaim_post_install'; }

	public function getDescription(): string
	{
		return 'Run Proclaim\'s post-install / post-update steps (the "installer" screen Joomla opens after a Proclaim update): '
			. 'pending SQL and PHP migrations, then the finishing steps (permission assets, menus, guided tours, update site, '
			. 'Proclaim\'s Database Fix). Needed when Proclaim was updated without that screen (CLI, install_extension, an automatic '
			. 'update). Without confirm it reports the schema version, any pending migrations and the steps it would run; '
			. 'confirm: true runs them, taking a Proclaim backup first when migrations are pending (Proclaim before 10.7.10 emptied '
			. 'its tables when a migration step failed; since then a failed step stops the migration). Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['confirm' => $this->mtConfirmProperty('run the post-install steps')],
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
		// An install-time screen that rewrites schema, assets and update sites: Super Users only, like the Admin Center.
		$this->pcRequireSuperUser($actor, 'Proclaim\'s post-install steps');

		$plan = $this->plan();

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json(['preview' => true] + $plan + [
				'note' => 'Nothing was changed. Call again with confirm: true.'
					. ($plan['pending_migrations'] ? ' Pending migrations: a Proclaim backup is taken first, so a migration step that fails can be undone.' : ''),
			]);
		}

		$backup = null;

		if ($plan['pending_migrations']) {
			if (!is_dir(JPATH_SITE . '/media/com_proclaim/backup')) {
				Folder::create(JPATH_SITE . '/media/com_proclaim/backup');
			}

			$this->bkProtectDir(JPATH_SITE . '/media/com_proclaim/backup');

			if (!(new Cwmbackup())->exportdb(2)) {
				throw new \RuntimeException('The safety backup failed, so the migrations were not started. Nothing was changed. Try create_proclaim_backup to see why.');
			}

			$backup = 'taken (see list_proclaim_backups)';
		}

		if (\function_exists('set_time_limit')) {
			@set_time_limit(900);
		}

		$session = $this->app()->getSession();
		$session->set('migration_stack', '', 'CWM');

		/** @var \CWM\Component\Proclaim\Administrator\Model\CwminstallModel $model */
		$model  = $this->pcModel('Cwminstall');
		$more   = $model->startScanning();
		$rounds = 1;

		// browse() → run() until the model reports it is finished (each run() works for ~2 seconds).
		while ($more && $rounds < 300) {
			$more = $model->run();
			$rounds++;
		}

		$session->set('migration_stack', '', 'CWM');
		$messages = $this->pcTakeQueuedMessages();
		$after    = $this->plan();

		$this->mtLog('post-install steps run' . ($more ? ' (stopped before finishing)' : ''));

		return ToolResult::json([
			'finished'       => !$more,
			'rounds'         => $rounds,
			'backup'         => $backup,
			'schema_version' => $after['schema_version'],
			'still_pending'  => $after['pending_migrations'],
			'messages'       => $this->mtRelativeAll($messages),
			'success'        => !$more && !$after['pending_migrations'],
		]);
	}

	/** CwminstallModel::getSteps(), read-only: what the runner would find to do. */
	private function plan(): array
	{
		$db      = $this->db;
		$version = (string) $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName('s.version_id'))
				->from($db->quoteName('#__schemas', 's'))
				->join('INNER', $db->quoteName('#__extensions', 'e'), $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('s.extension_id'))
				->where($db->quoteName('e.element') . ' = ' . $db->quote('com_proclaim'))
				->where($db->quoteName('e.type') . ' = ' . $db->quote('component'))
		)->loadResult();

		$newer = static function (string $dir, string $ext) use ($version): array {
			if (!is_dir($dir)) {
				return [];
			}

			$files = array_map(static fn (string $f): string => substr($f, 0, -\strlen($ext)), Folder::files($dir, '\\' . $ext . '$'));
			usort($files, 'version_compare');

			return $version === '' ? $files : array_values(array_filter($files, static fn (string $f): bool => version_compare($f, $version) > 0));
		};

		$sql     = $newer(JPATH_ADMINISTRATOR . '/components/com_proclaim/sql/updates/mysql', '.sql');
		$php     = $newer(JPATH_ADMINISTRATOR . '/components/com_proclaim/install/updates', '.php');
		$pending = $sql !== [] || $php !== [] || $version === '';

		return [
			'schema_version'     => $version !== '' ? $version : null,
			'proclaim_version'   => \CWM\Component\Proclaim\Administrator\Helper\CwmproclaimHelper::getVersion(),
			'pending_migrations' => $pending,
			'pending_sql'        => $sql,
			'pending_php'        => $php,
			'finish_steps'       => $pending
				? ['fixassets', 'fixmenus', 'fixemptyaccess', 'fixemptylanguage', 'migratedeprecatedplayers', 'updatetemplatedefaults', 'seedbibletranslations', 'populatestudyteachers', 'fixteacheraliases', 'migrateaccesstolocations', 'migratelegacyservers', 'registerguidedtours', 'rmoldurl', 'setupdateurl', 'podcastlinkmissing', 'finish', 'Database Fix']
				: ['fixassets', 'registerguidedtours', 'rmoldurl (drops Proclaim\'s old update-site entries)', 'setupdateurl', 'finish', 'Database Fix'],
		];
	}
}
