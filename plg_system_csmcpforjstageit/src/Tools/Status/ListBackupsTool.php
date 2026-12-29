<?php
/**
 * @package     MCP for StageIt
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjstageit\Tools\Status;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjstageit\Tools\StageItBootTrait;
use Joomla\CMS\User\User;

/**
 * List the backup snapshots StageIt has taken before its pushes, from every
 * folder StageIt itself looks in (StageItBootTrait::stageitBackups()): outside
 * the website since 6.7.0 when it can, the Backup Folder set in its
 * Configuration, and <docroot>/stgbackups/. Used as the restore source for
 * the restore_stageit_backup tool.
 */
final class ListBackupsTool extends AbstractTool
{
	use StageItBootTrait;

	public function getName(): string { return 'list_stageit_backups'; }

	public function getDescription(): string
	{
		return 'List StageIt\'s backups, newest first: the same ones its Backups screen shows. Each is a folder with a copy of the live '
			. 'site\'s files and database, made before a push. StageIt 6.7.0+ keeps them outside the website when it can (or in the '
			. 'Backup Folder set in its Configuration), and older ones may still be in <docroot>/stgbackups/; StageIt 5 always uses '
			. '<docroot>/stgbackups/. Both places are listed. Returns name, path, size_bytes, created and modified (ISO 8601 UTC), complete '
			. '(false: the backup was not finished), has_database, and can_restore. backups_folder is where new backups go. Pass a '
			. 'returned `name` as backup_name to restore_stageit_backup. No input required.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => new \stdClass(),
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (($refusal = $this->stageitRefusal($actor, false)) !== null) {
			return $refusal;
		}

		if ($this->stageitAdminBase() === null) {
			return $this->notInstalledError();
		}

		$backups = [];

		foreach ($this->stageitBackups() as $b) {
			// StageIt writes a finished backup's size next to it; an unfinished one is counted here.
			$size      = $b['complete'] ? $b['bytes'] : ($b['safe'] !== null ? $this->folderSize($b['path']) : 0);
			$modified  = @filemtime($b['path']);
			$backups[] = [
				'name'          => $b['name'],
				'path'          => $b['path'],
				'size_bytes'    => $size,
				'size_readable' => $this->humanSize($size),
				'created'       => gmdate('Y-m-d\TH:i:s\Z', $b['time']),
				'modified'      => $modified ? gmdate('Y-m-d\TH:i:s\Z', $modified) : null,
				'complete'      => $b['complete'],
				// As StageItCli::backups(): a backup without its SQL dump can't restore the database.
				'has_database'  => is_file($b['path'] . '/sql.sql.gz') || is_file($b['path'] . '/sql.sql'),
				'can_restore'   => $b['complete'] && $b['safe'] !== null,
			];
		}

		$out = [
			'ok'             => true,
			'count'          => \count($backups),
			'backups_folder' => $this->stageitBackupRoot(),
			'backups'        => $backups,
		];

		if ($backups === []) {
			$out['note'] = 'No backups yet. StageIt makes one before each push.';
		}

		if (($warning = $this->stageitBackupFolderNote($actor)) !== null) {
			$out['warning'] = $warning;
		}

		// The last completed push, which StageIt records next to the backups (last-push.php).
		if ($this->ensureStageItLoaded() && ($cli = $this->stageitCli()) !== null && ($push = $cli->lastPush()) !== null) {
			$out['last_push'] = ['time' => gmdate('Y-m-d\TH:i:s\Z', (int) $push['time']), 'source' => $push['source'] ?? null];
		}

		return $this->stageitJson($out);
	}

	/**
	 * Cheap recursive folder-size — sums direct + subdirectory bytes. Only
	 * called for top-level backup folders (dozens, not thousands), so a
	 * naive scandir loop is fine.
	 */
	private function folderSize(string $dir): int
	{
		$total = 0;
		$entries = @scandir($dir) ?: [];
		foreach ($entries as $e) {
			if ($e === '.' || $e === '..') continue;
			$p = $dir . '/' . $e;
			if (is_link($p)) continue;
			if (is_dir($p)) {
				$total += $this->folderSize($p);
			} elseif (is_file($p)) {
				$total += @filesize($p) ?: 0;
			}
		}
		return $total;
	}

	private function humanSize(int $bytes): string
	{
		if ($bytes < 1024) return $bytes . ' B';
		$units = ['KB', 'MB', 'GB', 'TB'];
		$v = $bytes / 1024;
		foreach ($units as $u) {
			if ($v < 1024) return sprintf('%.1f %s', $v, $u);
			$v /= 1024;
		}
		return sprintf('%.1f PB', $v);
	}
}
