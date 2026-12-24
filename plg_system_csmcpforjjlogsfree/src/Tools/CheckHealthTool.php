<?php
/**
 * @package     MCP for JLogs
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class CheckHealthTool extends JlogsToolBase
{
	private const SHOWN = 20;

	/** From here on a file, or all of them together, is worth a word. */
	private const LARGE = 52428800;
	private const FULL  = 524288000;

	private array $found = [];

	/** What was seen of the log folder. */
	private array $place = [];

	public function getName(): string { return 'check_jlogs_health'; }

	public function getDescription(): string
	{
		return 'Look for problems with JLogs and the log files: the Web357 Framework plugin that is off, a log folder that is missing, shared with the site or can\'t be written to, files that visitors may be able to open, log files in PHP that are empty, files that don\'t look like logs, very large files, and links. For visitors it looks at where the folder is, at the first line of the files and at rule files for the web server; it doesn\'t try to open a file from outside. Changes nothing.';
	}

	public function getInputSchema(): array { return $this->jlSchema([]); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->found = $this->place = [];
		$framework   = $this->jlExtension('plugin', 'web357framework', 'system');
		if ((int) ($framework['enabled'] ?? 0) !== 1) {
			$this->add('error', 'framework_plugin', 'The plugin System - Web357 Framework is ' . ($framework === null ? 'missing' : 'off') . '. JLogs\' own screen does not open without it.');
		}
		$main   = $this->jlVariant();
		$plugin = JPATH_PLUGINS . '/installer/jlogs/jlogs.xml';
		if ($main === 'unknown') {
			$this->add('warning', 'edition', 'The edition, free or Pro, could not be read from the manifest of the component. Install JLogs again to restore that file.');
		} elseif (is_file($plugin) && !in_array($this->jlVariant($plugin), [$main, 'unknown'], true)) {
			$this->add('warning', 'edition', 'The component is the ' . $main . ' edition and its installer plugin the ' . $this->jlVariant($plugin) . ' edition. Install the package of the right edition again.');
		}
		$count = 0;
		try {
			$count = $this->files();
		} catch (McpException $e) {
			$this->add('error', 'log_folder', $e->getMessage());
		}
		try {
			$this->jlStored();
		} catch (McpException $e) {
			$this->add('error', 'options', $e->getMessage());
		}
		usort($this->found, static fn ($a, $b) => ($a['level'] === 'error' ? 0 : 1) <=> ($b['level'] === 'error' ? 0 : 1));

		$number = count($this->found);

		return $this->jlAnswer(['result' => ($number === 0 ? 'Nothing wrong in what was looked at.' : ($number === 1 ? '1 problem.' : $number . ' problems.')) . ' Not everything can be seen from here: see not_checked.', 'problems' => $this->found]
			+ $this->place + ['checked_files' => $count, 'note' => $this->jlNote()]);
	}

	private function add(string $level, string $check, string $message, array $files = []): void
	{
		$item = ['level' => $level, 'check' => $check, 'message' => $message];
		if ($files !== []) {
			$item['files'] = array_slice($files, 0, self::SHOWN);
			if (count($files) > self::SHOWN) {
				$item['more'] = count($files) - self::SHOWN;
			}
		}
		$this->found[] = $item;
	}

	private function files(): int
	{
		$folder = $this->jlFolder();
		$files  = $this->jlSort($this->jlFiles(), 'filesize_desc');
		if (!is_writable($folder)) {
			$this->add('error', 'log_folder', 'The site can\'t write to the log folder, so Joomla and its extensions can\'t log anything new.');
		}
		$open = $empty = $large = [];
		$size          = 0;
		$closed        = $this->closed($folder);
		foreach ($files as $file) {
			$size += $file['bytes'];
			if ($file['bytes'] >= self::LARGE) {
				$large[] = $file['file'] . ' (' . $this->jlSize($file['bytes']) . ')';
			}
			if ($closed || $this->jlIsGuard($file)) {
				continue;
			}
			if ($file['bytes'] === 0) {
				if ($this->jlIsPhp($file['file'])) {
					$empty[] = $file['file'];
				}
			} elseif (!$this->guarded($file)) {
				$open[] = $file['file'];
			}
		}
		$where = $this->jlFolderInSite($folder) ? 'inside the site' : 'in a folder that looks public';
		if ($open !== []) {
			$this->add('warning', 'open_files', 'The log folder is ' . $where . ', and these files don\'t start with the line that keeps visitors out of a log file in PHP. Unless the web server blocks the folder, a visitor who knows the name can read them. A log folder outside the public folder solves this for all files (System → Global Configuration → Logging).', $open);
		}
		if ($empty !== []) {
			$this->add('warning', 'empty_php_files', 'The log folder is ' . $where . ', and these log files in PHP are empty, without the line that keeps visitors out. What is logged in them next can be open to visitors. Delete them, or empty them with clear_jlogs_file (add-on for JLogs Pro), which puts the line in.', $empty);
		}
		$other = array_column($this->jlNoLogs($files), 'file');
		if ($other !== []) {
			$this->add('warning', 'other_files', 'These files don\'t look like logs. JLogs lists everything in the log folder, so what empties or deletes all log files takes these too. Move them if they belong elsewhere.', $other);
		}
		if ($large !== []) {
			$this->add('warning', 'large_files', 'These files are large. JLogs\' screen opens a file as a whole, which may need more memory than PHP has (memory_limit ' . ini_get('memory_limit') . '); read_jlogs_file reads in parts.', $large);
		}
		if ($size >= self::FULL) {
			$this->add('warning', 'log_size', 'All log files together take up ' . $this->jlSize($size) . '.');
		}
		if ($this->jlLinks !== []) {
			$this->add('warning', 'links', 'There are links in the log folder. These tools don\'t follow them.', $this->jlLinks);
		}

		return count($files);
	}

	/**
	 * Does something keep visitors out of the whole folder: its place, or a rule file with a
	 * rule that denies access? What was seen goes into the answer, and what was not tried.
	 */
	private function closed(string $folder): bool
	{
		$inside = $this->jlFolderInSite($folder);
		$public = $inside || $this->jlFolderLooksPublic($folder);
		$site   = $this->jlSlashes((string) realpath(JPATH_ROOT));
		$denies = $silent = [];
		for ($path = $folder, $up = 0; $public && $up < 10 && $path !== $site && $path !== dirname($path); $path = dirname($path), $up++) {
			foreach (['.htaccess', 'web.config'] as $name) {
				$rules = @is_file($path . '/' . $name) ? (string) @file_get_contents($path . '/' . $name, false, null, 0, 65536) : null;
				if ($rules === null) {
					continue;
				}
				$shown = $inside ? substr($path, strlen($site) + 1) . '/' . $name : $name;
				if ($name === '.htaccess' ? $this->denies($rules) : $this->iisDenies($rules)) {
					$denies[] = $shown;
				} else {
					$silent[] = $shown;
				}
			}
		}
		$this->place = ['log_folder' => ['place' => $inside ? 'inside the site' : ($public ? 'outside this site, in a folder that looks public' : 'outside the site')]
			+ ($public ? ['rule_files_that_deny_access' => $denies] : [])
			+ ($silent !== [] ? ['rule_files_without_such_a_rule' => $silent] : [])];
		$this->jlLimit('No file was opened as a visitor, so whether the web server really keeps them out is not known. ' . match (true) {
			!$public       => 'The folder is outside the site; that no other address leads to it was not checked.',
			$denies !== [] => 'There is a rule file that denies access; .htaccess works on Apache and LiteSpeed, web.config on IIS, and neither on nginx.',
			default        => 'Rules in the settings of the web server itself can\'t be seen from here.',
		});

		return !$public || $denies !== [];
	}

	/** A .htaccess that denies the whole folder; rules for some files, or taken back by another one, don't count. */
	private function denies(string $rules): bool
	{
		$part = 0;
		$yes  = $no = $condition = false;
		foreach (preg_split('/\R/', (string) preg_replace('/\\\\\R/', ' ', $rules)) ?: [] as $line) {
			$line = trim($line);
			if ($line === '' || $line[0] === '#') {
				continue;
			}
			if (preg_match('/^<(\/?)(?:Files|FilesMatch|Limit|LimitExcept|If|ElseIf|Else|RequireAny|RequireNone)\b/i', $line, $m)) {
				$part = max(0, $part + ($m[1] === '' ? 1 : -1));
				continue;
			}
			if ($part === 0) {
				$yes = $yes || preg_match('/^(?:Require\s+all\s+denied|Deny\s+from\s+all|Redirect(?:Match)?\s+(?:403|404|410)\s+"?(?:\/|\^|\.\*)?"?)\s*$/i', $line) === 1
					|| (!$condition && preg_match('/^RewriteRule\s+"?\^?\(?(?:\.\*)?\)?\$?"?\s+"?-"?\s+\[(?:[^\]]*,)?\s*(?:F|forbidden|G|gone|R=40[34])\s*[,\]]/i', $line) === 1);
			}
			$no        = $no || preg_match('/^(?:Require\s+(?!all\s+denied)|Allow\s+from\s|Satisfy\s+any)/i', $line) === 1;
			$condition = preg_match('/^RewriteCond\s/i', $line) === 1;
		}

		return $yes && !$no;
	}

	/** The same for a web.config. */
	private function iisDenies(string $rules): bool
	{
		$rules = (string) preg_replace('/<!--.*?-->/s', '', $rules);

		return !preg_match('/<location\b|<allow\b|accessType\s*=\s*"Allow"/i', $rules)
			&& preg_match('/<deny\s[^>]*users\s*=\s*"\*"|<add\s[^>]*accessType\s*=\s*"Deny"[^>]*users\s*=\s*"\*"|<add\s[^>]*users\s*=\s*"\*"[^>]*accessType\s*=\s*"Deny"/i', $rules) === 1;
	}

	/** Is this a PHP file that stops before it shows anything? One that can't be opened gets no warning. */
	private function guarded(array $file): bool
	{
		if (!$this->jlIsPhp($file['file'])) {
			return false;
		}
		try {
			$handle = $this->jlOpen($file);
		} catch (McpException) {
			return true;
		}
		$start = (string) fread($handle, 4096);
		fclose($handle);

		return $this->jlGuardEnd($start, true) !== null;
	}
}
