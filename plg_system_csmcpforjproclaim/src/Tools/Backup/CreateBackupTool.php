<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Backup;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\MaintenanceSupport;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use CWM\Component\Proclaim\Administrator\Lib\Cwmbackup;
use Joomla\CMS\User\User;
use Joomla\Filesystem\Folder;

/**
 * Backup & Restore → Export → "Save to server". Runs Cwmbackup::exportdb(2),
 * the one-pass export Proclaim's scheduled backup task and its upgrade wizard
 * use: every Proclaim table, its Options, its scheduled tasks and its custom
 * permissions, into media/com_proclaim/backup (zipped unless compress=false),
 * then Proclaim's "Files to keep" retention.
 */
final class CreateBackupTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;
	use BackupSupport;

	public function getName(): string { return 'create_proclaim_backup'; }

	public function getDescription(): string
	{
		return 'Back up Proclaim\'s database to a file in Proclaim\'s own backup folder, like Backup & Restore → Export → Save '
			. 'to server: all Proclaim tables, Proclaim\'s Options, its scheduled tasks and its custom permissions. Returns the '
			. 'file name, its [site root] path and size. Proclaim keeps only the newest "Files to keep" backups (default 5) '
			. 'and a second backup on the same day replaces that day\'s file, so when either would delete or replace a file '
			. 'the tool previews that and needs confirm: true. Restore with restore_proclaim_backup. Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'compress' => ['type' => 'boolean', 'default' => true, 'description' => 'Zip the .sql file (Proclaim\'s default).'],
				'confirm'  => $this->mtConfirmProperty('go ahead even though older backups would be deleted or today\'s replaced'),
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		// Proclaim's retention can delete older backups (only after a preview and confirm: true).
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// Backup & Restore is an Admin Center screen (global core.admin); a full dump includes Proclaim's Options.
		$this->pcRequireSuperUser($actor, 'Backing up Proclaim');

		$compress = ($arguments['compress'] ?? true) !== false;
		$dirPath  = JPATH_SITE . '/media/com_proclaim/backup';

		// exportdb() writes straight into the folder; finalizeExportXHR() creates it first, so do the same.
		if (!is_dir($dirPath) && !Folder::create($dirPath)) {
			throw new \RuntimeException('Proclaim\'s backup folder ([site root]/media/com_proclaim/backup) does not exist and could not be created. Check folder permissions.');
		}

		$this->bkProtectDir($dirPath);

		$name     = Cwmbackup::generateBackupFilename() . ($compress ? '.zip' : '');
		$existing = $this->bkFiles();
		$replaces = isset($existing[$name]);
		$prune    = array_values(array_diff($this->bkWouldPrune([str_replace('\\', '/', $this->bkDir() . '/' . $name)]), [$name]));

		if (($replaces || $prune !== []) && !$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview'               => true,
				'file'                  => $name,
				'replaces_existing'     => $replaces,
				'would_delete_old'      => $prune,
				'files_to_keep_setting' => $this->bkKeep(),
				'note'                  => 'Nothing was written. Proclaim\'s retention would delete the files listed (and a backup made today replaces '
					. 'today\'s file). Call again with confirm: true to go ahead, or raise "Files to keep" in Proclaim\'s Administration first.',
			]);
		}

		$input = $this->app()->getInput();
		$input->set('jbs_compress', $compress ? 1 : 0);

		if (\function_exists('set_time_limit')) {
			@set_time_limit(600);
		}

		$ok = (new Cwmbackup())->exportdb(2);

		// exportdb() queues "Backup File Stored at: <absolute path>"; never pass that on.
		$this->pcTakeQueuedMessages();

		$after = $this->bkFiles();

		if (!$ok || !isset($after[$name])) {
			throw new \RuntimeException('Proclaim\'s export did not produce ' . $name . '. Check that [site root]/media/com_proclaim/backup and Joomla\'s tmp folder are writable, and Joomla\'s logs.');
		}

		$this->mtLog('backup created: ' . $name);

		$out = [
			'file'              => $name,
			'path'              => $this->mtRelative($after[$name]['path']),
			'size_bytes'        => $after[$name]['size'],
			'compressed'        => $compress,
			'replaced_existing' => $replaces,
			'deleted_old'       => array_values(array_diff(array_keys($existing), array_keys($after))),
			'backups_now'       => array_keys($after),
			'next'              => 'list_proclaim_backups lists them; restore_proclaim_backup restores one.',
		];

		// The backup holds Proclaim's stored keys, and only .htaccess / web.config keep the folder private.
		$software = strtolower((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''));

		if (!preg_match('/apache|litespeed|microsoft-iis/', $software)) {
			$out['warning'] = 'This web server (' . ($software !== '' ? $software : 'unknown') . ') may not obey the .htaccess / web.config that keep '
				. 'media/com_proclaim/backup private, and the backup holds Proclaim\'s stored API keys. Block that folder in the server\'s own '
				. 'configuration (for nginx: location ^~ /media/com_proclaim/backup/ { deny all; }), or move the file somewhere safe and delete it here.';
		}

		return ToolResult::json($out);
	}
}
