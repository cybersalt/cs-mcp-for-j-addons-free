<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Backup;

\defined('_JEXEC') or die;

use Joomla\Filesystem\Folder;

/**
 * The backup folder as Proclaim sees it: which files are in it, which one a
 * name points to (never anything outside it), and which ones Proclaim's own
 * retention (Cwmbackup::updatefiles(), "Files to keep") would delete next.
 */
trait BackupSupport
{
	/** Real path of media/com_proclaim/backup, or '' when it does not exist. */
	protected function bkDir(): string
	{
		$dir = realpath(JPATH_SITE . '/media/com_proclaim/backup');

		return $dir === false ? '' : $dir;
	}

	/**
	 * Proclaim ships media/com_proclaim/backup with a deny-all .htaccess and
	 * web.config. Backups hold Proclaim's stored keys, so when the folder has to
	 * be created again, put the same two files back.
	 */
	protected function bkProtectDir(string $dirPath): void
	{
		$files = [
			'.htaccess'  => "<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n<IfModule mod_authz_core.c>\n  <RequireAll>\n    Require all denied\n  </RequireAll>\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration>\n    <system.webServer>\n        <security>\n            <requestFiltering>\n"
				. "                <fileExtensions allowUnlisted=\"false\" >\n                    <clear />\n                    <add fileExtension=\".html\" allowed=\"true\"/>\n"
				. "                </fileExtensions>\n            </requestFiltering>\n        </security>\n    </system.webServer>\n</configuration>\n",
		];

		foreach ($files as $name => $content) {
			if (is_dir($dirPath) && !is_file($dirPath . '/' . $name)) {
				@file_put_contents($dirPath . '/' . $name, $content);
			}
		}
	}

	/** Backup files (.sql / .sql.zip) by name => [path, size, modified], newest first. */
	protected function bkFiles(): array
	{
		$dir = $this->bkDir();

		if ($dir === '') {
			return [];
		}

		$out = [];

		foreach ((array) scandir($dir) as $name) {
			if (!\is_string($name) || !preg_match('/\.sql(\.zip)?$/i', $name)) {
				continue;
			}

			$path = $dir . DIRECTORY_SEPARATOR . $name;

			if (!is_file($path) || is_link($path)) {
				continue;
			}

			$out[$name] = ['path' => $path, 'size' => (int) filesize($path), 'modified' => gmdate('Y-m-d H:i:s', (int) filemtime($path)) . ' UTC'];
		}

		uasort($out, static fn (array $a, array $b): int => strcmp($b['modified'], $a['modified']));

		return $out;
	}

	/**
	 * A backup file by bare name, resolved inside Proclaim's backup folder only:
	 * no path separators, no "..", no symlink, realpath must stay in the folder.
	 */
	protected function bkResolve(string $name): string
	{
		$name = trim($name);

		if ($name === '' || $name !== basename($name) || str_contains($name, '..') || !preg_match('/^[A-Za-z0-9._-]+\.sql(\.zip)?$/i', $name)) {
			throw new \InvalidArgumentException('file must be the bare name of a backup in Proclaim\'s backup folder (e.g. proclaim-backup_site_2026-11-30_v10.7.9.sql.zip), as list_proclaim_backups shows it. Paths and URLs are refused.');
		}

		$dir  = $this->bkDir();
		$path = $dir === '' ? false : realpath($dir . DIRECTORY_SEPARATOR . $name);

		if ($path === false || !is_file($path) || is_link($dir . DIRECTORY_SEPARATOR . $name) || !str_starts_with($path, $dir . DIRECTORY_SEPARATOR)) {
			throw new \InvalidArgumentException('There is no backup named ' . $name . ' in Proclaim\'s backup folder. Call list_proclaim_backups for the names.');
		}

		return $path;
	}

	/** Proclaim's "Files to keep" (Administration → Privacy & Maintenance), default 5. */
	protected function bkKeep(): int
	{
		$params = \CWM\Component\Proclaim\Administrator\Helper\Cwmparams::getAdmin()->params ?? null;

		return max(0, (int) ($params?->get('filestokeep', 5) ?? 5));
	}

	/**
	 * What Cwmbackup::updatefiles() would delete with $extra (new backups, the
	 * newest) added. Since 10.7.11 it keeps the newest backups by modification
	 * time and counts only backup files (Cwmbackup::backupsBeyond()); before, it
	 * listed every file in the folder (dot files and .html excluded, web.config
	 * counted), sorted by full path descending and deleted from the end until
	 * "Files to keep" remained.
	 */
	protected function bkWouldPrune(array $extra = []): array
	{
		$dir = $this->bkDir();

		if ($dir === '') {
			return [];
		}

		if (method_exists(\CWM\Component\Proclaim\Administrator\Lib\Cwmbackup::class, 'backupsBeyond')) {
			// The new backups are the newest, so they take the first places kept.
			$extra = array_values(array_unique($extra));
			$keep  = $this->bkKeep();
			$old   = \CWM\Component\Proclaim\Administrator\Lib\Cwmbackup::backupsBeyond($dir, max(0, $keep - \count($extra)));

			return array_map('basename', array_merge(\array_slice($extra, $keep), $old));
		}

		$files = Folder::files($dir, '.', true, true, ['.git', '.svn', 'CVS', '.DS_Store', '__MACOSX', '.html'], ['^\..*', '.*~']);
		$files = array_values(array_unique(array_merge(array_map(static fn ($f) => str_replace('\\', '/', (string) $f), $files), $extra)));
		arsort($files, SORT_STRING);

		$gone = [];

		for ($counter = \count($files), $keep = $this->bkKeep(); $counter > $keep; $counter--) {
			$gone[] = basename((string) array_pop($files));
		}

		return $gone;
	}
}
