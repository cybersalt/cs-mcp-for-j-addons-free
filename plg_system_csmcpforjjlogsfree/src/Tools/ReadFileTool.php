<?php
/**
 * @package     MCP for JLogs
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class ReadFileTool extends JlogsToolBase
{
	private const SECONDS = 10;

	public function getName(): string { return 'read_jlogs_file'; }

	public function getDescription(): string
	{
		return 'Read a log file from its end: the last 50 entries, or the last ones that fit a level, a text or a period. Answers in the order of the file. older in the answer is for before in the next call, to go further back. Works for files of any size. Passwords, keys and tokens it recognises are hidden; IP addresses, email addresses and labelled user names and phone numbers too, unless you ask for them. Other text is shown as it is. The site\'s own folder shows as [site].';
	}

	public function getInputSchema(): array
	{
		return $this->jlSchema([
			'file' => ['type' => 'string', 'description' => 'The name from list_jlogs_files, for example error.php.'],
		] + $this->jlFilterSchema() + [
			'limit'           => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'How many entries. Default 50.'],
			'before'          => ['type' => 'integer', 'minimum' => 1, 'description' => 'Read back from this byte of the file: the value of older in the last answer.'],
			'max_entry_chars' => ['type' => 'integer', 'minimum' => 200, 'maximum' => 20000, 'description' => 'Longer entries, such as stack traces, are cut here. Default 2000.'],
		], ['file']);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$filters = $this->jlFilters($arguments);
		$limit   = $this->jlInt($arguments, 'limit', 1, 500) ?? 50;
		$before  = $this->jlInt($arguments, 'before', 1, PHP_INT_MAX);
		$chars   = $this->jlInt($arguments, 'max_entry_chars', 200, 20000) ?? 2000;
		$file    = $this->jlFile($arguments);
		$read    = $this->jlRead($file, $filters, $limit, $before, microtime(true) + self::SECONDS, $chars);

		if ($read['early']) {
			$this->jlLimit('Time was up at byte ' . $read['from'] . ' of the file, so what is above it was not looked at yet.' . ($read['older'] !== null ? ' Call again with before: ' . $read['older'] . '.' : ''));
		}

		$this->jlLeftOut($read, $filters['levels'] !== []);

		return $this->jlAnswer($this->jlView($file) + [
			'returned' => count($read['entries']),
			'entries'  => $read['entries'],
			'older'    => $read['older'],
		] + ($read['undated'] > 0 ? ['without_date' => 'Entries without a date at the start, left out because of since or until: ' . $read['undated'] . '.'] : []) + ['note' => $this->jlNote()]);
	}
}
