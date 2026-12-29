<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

/**
 * The error logs Code Snippets writes when it switches a snippet off by itself: one
 * file per snippet in tassos_code_snippets in Joomla's log folder.
 *
 * Every entry also holds the whole server environment of the visitor's request, with
 * cookies and other values that belong to that visitor. That part, and the visitor's
 * IP address, never go into an answer.
 */
trait CodesnippetsLogsTrait
{
	private static int $csLogLimit = 5242880;

	private function csLogFolder(): string
	{
		return rtrim((string) Factory::getApplication()->get('log_path', JPATH_ADMINISTRATOR . '/logs'), '/\\') . '/tassos_code_snippets';
	}

	/** @return array<string, array{file: string, snippet_id: int, size: int, changed: string}> newest first */
	protected function csLogFiles(): array
	{
		$out    = [];
		$folder = $this->csLogFolder();
		foreach (is_dir($folder) ? (scandir($folder) ?: []) : [] as $name) {
			$path = "$folder/$name";
			if (preg_match('/^snippet_[a-z0-9_-]+_(\d{1,18})\.log\z/i', $name, $m) && is_file($path) && !is_link($path)) {
				$out[$name] = ['file' => $name, 'snippet_id' => (int) $m[1], 'size' => (int) filesize($path), 'time' => (int) filemtime($path)];
			}
		}
		uasort($out, static fn ($a, $b) => [$b['time'], $a['file']] <=> [$a['time'], $b['file']]);

		return $out;
	}

	/** The name of an existing log file, exactly as list_code_snippet_error_logs gives it. */
	protected function csLogName(mixed $v, string $label): string
	{
		$name = $this->csString($v, $label, 300);
		if (!isset($this->csLogFiles()[$name])) {
			$this->csBad("$label: there is no error log " . $this->csShow($name) . '. list_code_snippet_error_logs gives the names.');
		}

		return $name;
	}

	/**
	 * The entries of a log, newest first.
	 *
	 * @return array{entries: array[], cut: bool, unread: int}
	 */
	protected function csReadLog(string $name, bool $all): array
	{
		$path = $this->csLogFolder() . '/' . $name;
		$size = (int) filesize($path);
		$text = (string) file_get_contents($path, false, null, max(0, $size - self::$csLogLimit));
		$text = str_replace("\r\n", "\n", $text);

		$starts = preg_match_all('/^(\S+)\t[A-Z]+[\t ]\S*\ttassos_code_snippets\tSnippet Auto-Disabled \| ID: (\d+) \| Title: (.*?) \| Alias: (\S*) \| Type: (\S+)\n/m', $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
		$out    = [];
		$unread = substr_count($text, "\ttassos_code_snippets\t") - (int) $starts;
		for ($i = 0; $i < (int) $starts; $i++) {
			$from = $m[$i][0][1] + strlen($m[$i][0][0]);
			$body = substr($text, $from, ($i + 1 < $starts ? $m[$i + 1][0][1] : strlen($text)) - $from);
			// Error, place and address stand in front of the environment, the trace behind it.
			if (!preg_match('/\AError: (.*?)\nFile: ([^\n]*) \| Line: (\d+)\n\nRequest URL: ([^\n]*)\n\nRequest Headers:\n/s', $body, $e)) {
				$unread++;
				continue;
			}
			$entry = [
				'date'  => $m[$i][1][0],
				'title' => $m[$i][3][0],
				'type'  => $m[$i][5][0],
				'error' => $all || $m[$i][5][0] !== 'php' ? $this->csShortPath($e[1]) : 'shown to Super Users only, as it can hold parts of the PHP code',
				'file'  => $this->csShortPath($e[2]),
				'line'  => (int) $e[3],
			] + (str_contains($e[2], 'tassos_snippet_') ? ['line_in_code' => max(1, (int) $e[3] - 2)] : []) + [
				'url'   => $all ? $e[4] : (string) preg_replace('/[?#].*/s', '', $e[4]) . (preg_match('/[?#]/', $e[4]) ? ' (what follows the address is shown to Super Users only)' : ''),
			];
			if ($all && ($at = strrpos($body, "\n\nStack Trace:\n")) !== false) {
				$entry['stack_trace'] = array_slice(array_map(fn ($l) => $this->csShortPath($l), explode("\n", trim(substr($body, $at + 15)))), 0, 40);
			}
			$out[] = $entry;
		}

		return ['entries' => array_reverse($out), 'cut' => $size > self::$csLogLimit, 'unread' => $unread];
	}

	/** Paths on the server: inside the site from its folder on, others by their last part. */
	protected function csShortPath(string $text): string
	{
		foreach (array_unique([JPATH_ROOT, realpath(JPATH_ROOT) ?: JPATH_ROOT]) as $root) {
			$parts = array_map(static fn ($p) => preg_quote($p, '#'), preg_split('#[\\\\/]+#', rtrim($root, '/\\')) ?: []);
			if (count($parts) > 1) {
				$text = (string) preg_replace('#' . implode('[\\\\/]+', $parts) . '(?=[\\\\/])[\\\\/]+#' . (DIRECTORY_SEPARATOR === '\\' ? 'i' : ''), '', $text);
			}
		}

		$text = (string) preg_replace('#(?<![A-Za-z])[A-Za-z]:[\\\\/]+(?:(?![^\\\\/"\'<>|:*?\r\n]*?\.php\b)[^\\\\/"\'<>|:*?;,\r\n]+[\\\\/]+)*(?=[^\\\\/\s])#', '…/', $text);

		return (string) preg_replace('#(?<![\w:/.\\\\}>)…-])[\\\\/]+(?:[^\\\\/\s"\'<>|:*?()]+[\\\\/]+)+(?=[^\\\\/\s])#u', '…/', $text);
	}

	/** @param string[] $names existing logs. @return string[] the ones that are gone now */
	protected function csDeleteLogs(array $names): array
	{
		$gone = [];
		foreach ($names as $name) {
			$path = $this->csLogFolder() . '/' . $name;
			if (@unlink($path) || !is_file($path)) {
				$gone[] = $name;
			}
		}
		clearstatcache();

		return $gone;
	}
}
