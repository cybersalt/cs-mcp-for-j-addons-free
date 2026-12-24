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

final class SearchFilesTool extends JlogsToolBase
{
	/** For all files together, and for one. */
	private const SECONDS = 20;
	private const ONE     = 6;

	private const TOTAL = 100;

	public function getName(): string { return 'search_jlogs_files'; }

	public function getDescription(): string
	{
		return 'Look in all log files at once, for a level, a text, a period or a mix, for example every ERROR since yesterday. Gives the latest hits per file, the file changed last first. Hides the same as read_jlogs_file. To see more of one file, use read_jlogs_file with the same filters.';
	}

	public function getInputSchema(): array
	{
		return $this->jlSchema($this->jlFilterSchema() + [
			'name'     => ['type' => 'string', 'description' => 'Only files with this text in the name.'],
			'per_file' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'The latest hits to show per file. Default 5.'],
		]);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$filters = $this->jlFilters($arguments);
		if ($filters['levels'] === [] && $filters['search'] === null && $filters['since'] === null && $filters['until'] === null) {
			throw $this->jlBad('Give at least one of levels, search, since and until.');
		}
		$name  = $this->jlText($arguments, 'name', 200) ?? '';
		$each  = $this->jlInt($arguments, 'per_file', 1, 50) ?? 5;
		$stop  = microtime(true) + self::SECONDS;
		$files = array_values(array_filter($this->jlFiles(), static fn ($f) => $name === '' || mb_stripos($f['file'], $name) !== false));
		$hits  = $late = $other = $partly = $long = $older = [];
		$shown = $looked = $undated = $plain = 0;
		foreach ($this->jlSort($files, 'last_modified_desc') as $file) {
			if ($file['bytes'] === 0 || ($filters['since'] !== null && $file['time'] < $filters['since'])) {
				$looked++;
				continue;
			}
			if ($shown >= self::TOTAL || microtime(true) >= $stop) {
				$late[] = $file['file'];
				continue;
			}
			try {
				$read = $this->jlRead($file, $filters, min($each, self::TOTAL - $shown), null, min($stop, microtime(true) + self::ONE), 1000);
			} catch (McpException) {
				$other[] = $file['file'];
				continue;
			}
			$looked++;
			$undated += $read['undated'];
			$plain   += $read['no_level'];
			if ($read['cut']) {
				$long[] = $file['file'];
			}
			if ($read['old_at'] !== null) {
				$older[] = $file['file'];
			}
			if ($read['early']) {
				$partly[] = $file['file'];
			}
			if ($read['entries'] !== []) {
				$shown += count($read['entries']);
				$hits[] = $this->jlView($file) + ['entries' => $read['entries'], 'older' => $read['older']];
			}
		}
		if ($late !== []) {
			$this->jlLimit('Files that were not looked at, because ' . ($shown >= self::TOTAL ? 'there were enough hits' : 'time was up') . ': ' . count($late) . '. They are ' . $this->jlNames($late) . '. Use name to look in them.');
		}
		if ($partly !== []) {
			$this->jlLimit('Of these files only the last part was looked at, because time was up: ' . $this->jlNames($partly) . '. read_jlogs_file goes further back.');
		}
		if ($other !== []) {
			$this->jlLimit('These can\'t be read, because they are not text or can\'t be opened: ' . $this->jlNames($other) . '.');
		}
		if ($undated > 0) {
			$this->jlLimit('Entries without a date at the start, left out because of since or until: ' . $undated . '.');
		}

		if ($filters['levels'] !== [] && $plain > 0) {
			$this->jlLimit('Entries without a level, which levels left out: ' . $plain . '. Without levels they are found.');
		}
		if ($long !== []) {
			$this->jlLimit('Lines longer than 64 KB are in ' . $this->jlNames($long) . '. Only the first 64 KB of such a line is looked at.');
		}
		if ($older !== []) {
			$this->jlLimit('Stopped after ' . number_format(self::OLD_ENOUGH) . ' entries in a row older than since, so what is above them was not looked at, in ' . $this->jlNames($older) . '. read_jlogs_file with the same since says where, and goes on with before.');
		}

		return $this->jlAnswer([
			'files_looked_at' => $looked,
			'files_with_hits' => count($hits),
			'hits_shown'      => $shown,
			'files'           => $hits,
			'note'            => $this->jlNote(),
		]);
	}
}
