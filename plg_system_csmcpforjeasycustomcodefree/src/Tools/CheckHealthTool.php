<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class CheckHealthTool extends EasycustomcodeToolBase
{
	protected const ALWAYS = true;

	private ?float $began = null;

	public function getName(): string { return 'check_easycustomcode_health'; }

	public function getDescription(): string
	{
		return 'Look for problems with Easy Custom Code: a plugin that is off, missing or changed CSS and JavaScript files, codes that cannot be saved again or never run, page rules that can never match, HTML comments and elements such as script, style and iframe that are left open, PHP that visitors can read, and whether Joomla\'s page cache is on. Lists the other servers that running codes name. Changes nothing. It does not run a code, test JavaScript, or open pages or outside addresses.';
	}

	public function getInputSchema(): array { return $this->ecSchema([]); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		if ($this->ecComponent() === null) {
			return ToolResult::json(['installed' => false, 'note' => 'Easy Custom Code (com_easycustomcode, by Web357) is not installed on this site.']);
		}
		$found   = [];
		$servers = [];
		$skipped = [];
		$add   = static function (string $level, string $text) use (&$found): void { $found[$level][] = $text; };
		if ((int) $this->ecComponent()['enabled'] !== 1) {
			$add('look_at', 'The component is switched off in Joomla. Its screen is closed, but published codes keep running: only the system plugin stops them.');
		}
		if (!$this->ecLibrary()) {
			$add('problems', 'Program files of the extension are missing. Install it again.');
		}
		$edition = $this->ecEdition();
		if ($edition === 'unknown') {
			$add('look_at', 'It could not be read which edition this is.');
		}
		try {
			$this->ecRequireTable();
			$this->inspect($add, $servers, $skipped);
		} catch (\Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException $e) {
			$add('problems', $e->getMessage());
		}
		$problems = $found['problems'] ?? [];
		$look     = $found['look_at'] ?? [];

		$out = [
			'verdict'     => ($problems === [] && $look === [] ? 'Nothing found in what was checked.' : count($problems) . ' problem' . (count($problems) === 1 ? '' : 's') . ', ' . count($look) . ' to look at.') . ' Not checked: see not_checked.',
			'edition'     => $edition === 'unknown' ? 'could not be read' : $edition,
			'problems'    => $problems,
			'look_at'     => $look,
		];
		if ($servers !== []) {
			$out['servers_named'] = $servers;
		}
		$out['not_checked'] = array_merge($skipped, ['whether the JavaScript works and what it does', 'servers that a script calls without naming them in its text', 'whether outside addresses answer', 'how pages look', 'a CDN or another page cache in front of the site']);

		return ToolResult::json($out);
	}

	/** $servers gets the other servers that running codes name, with the ids; $skipped what there was no time for. */
	private function inspect(callable $add, array &$servers, array &$skipped): void
	{
		$late    = [];
		$rows    = $this->ecRows();
		$running = $this->ecRunning($rows);
		$pro     = $this->ecRunsAsPro();
		if ($rows === []) {
			$add('look_at', 'No code is stored yet.');
		}
		if (($why = $this->ecSilent()) !== null) {
			$add('problems', $why . ', so no code runs. Once that is put right, ' . count($running) . ' published code' . (count($running) === 1 ? '' : 's') . ' would run at once.');
		}
		if (!$this->ecPluginOn('system', 'web357framework')) {
			$add('look_at', 'The plugin "System - Web357 Framework" is off or missing. The codes run without it, but the screen of Easy Custom Code does not open.');
		}
		$folder = JPATH_ROOT . '/media/com_easycustomcode/generated';
		$there  = is_dir($folder) ? $folder : dirname($folder);
		if (!is_writable($there)) {
			$add('look_at', 'The folder ' . substr($there, strlen(JPATH_ROOT) + 1) . ' is not writable, so CSS and JavaScript go into every page as text instead of a file.');
		}
		foreach ($rows as $id => $row) {
			$name  = ucfirst($this->ecName($row));
			$level = isset($running[$id]) ? 'problems' : 'look_at';
			if (!isset(self::POSITIONS[$row['type']]) || !in_array($row['position'], self::POSITIONS[$row['type']], true)) {
				$add('problems', $name . ' has a type or position that is never printed.');
				continue;
			}
			foreach ($this->ecFindings($row) as $finding) {
				$add($level, $name . (isset($running[$id]) ? '' : ' (off)') . ': ' . $finding);
			}
			if ($row['published'] !== 1) {
				continue;
			}
			if (!isset($running[$id])) {
				$add('look_at', $name . ' is published but does not run: ' . ($this->ecPayload($row) === '' ? 'nothing comes out of it.' : 'the free edition prints only the first published code of each type and position.'));
				continue;
			}
			foreach ($this->ecHosts($row) as $host) {
				$servers[$host][] = $id;
			}
			$wrong = $this->wrong($row, $late);
			if ($wrong !== null) {
				$add($this->ecFile($row) === 'changed' ? 'problems' : 'look_at', $name . ': ' . $wrong);
			}
			$rules = $this->ecRules($row['rules']);
			if (!$pro) {
				if ($rules !== []) {
					$add('problems', $name . ' has page rules, but the free edition does not use them: it runs on every page.');
				}
				continue;
			}
			if ($rules === [] && !in_array(trim((string) $row['rules']), ['', '[]', '{}', 'null'], true)) {
				$add('problems', $name . ' has page rules that cannot be read, so it runs on every page.');
			}
			$dead = $this->ecDeadRules($rules);
			if ($dead !== []) {
				$for = count($this->ecEntries($rules, 'include'));
				$add('look_at', $name . ', page rules that can never match: ' . implode('; ', $dead) . '.' . ($for > 0 && count($this->ecDeadRules($rules, ['include'])) >= $for ? ' So it runs nowhere.' : ''));
			}
			if (($remark = $this->ecLanguageRemark($rules)) !== null) {
				$add('look_at', $name . ': ' . $remark . '.');
			}
			if (!empty($rules['devices']) && $this->ecPluginOn('system', 'cache')) {
				$add('problems', $name . ' has rules by device while Joomla\'s page cache is on: one visitor\'s version can go to all devices.');
			}
		}
		if ($late !== []) {
			$skipped[] = 'whether asset ' . implode(', ', $late) . ' would come out the same when saved again: there was no time left for that in this call';
		}
		if ($running !== [] && $this->ecPluginOn('system', 'cache')) {
			$add('look_at', 'Joomla\'s page cache is on. After every change of a code, empty it with clear_cache (group "page").');
		}
	}

	/** What is wrong with the stored or written text of an asset; the same question as in the rebuild tool. */
	private function wrong(array $row, array &$late): ?string
	{
		if ($this->ecFile($row) === null) {
			return null;
		}
		if (!$this->ecLibrary()) {
			return $this->ecFileWrong($row) . '.';
		}
		$this->began ??= microtime(true);
		if (microtime(true) - $this->began > 8 || $this->ecTimeLeft() < 3) {
			$late[] = $row['id'];
			$why    = $this->ecFileWrong($row);
		} else {
			try {
				$why = $this->ecOutdated($row, $this->ecPrepare($row));
			} catch (\Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException $e) {
				return 'it cannot be saved again as it is. ' . $e->getMessage() . (($file = $this->ecFileWrong($row)) === null ? '' : ' And ' . $file . '.');
			}
		}

		return $why === null ? null : $why . '. rebuild_easycustomcode_files puts that right.';
	}
}
