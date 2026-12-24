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

final class CountLevelsTool extends JlogsToolBase
{
	private const SECONDS = 15;

	public function getName(): string { return 'count_jlogs_levels'; }

	public function getDescription(): string
	{
		return 'How many entries of each level (ERROR, WARNING and so on) a log file has, in all or in a period, with the first and the last date. The errors, warnings and notices of PHP\'s own log are counted with them. For a very large file it counts from the end for some seconds and says how far it came.';
	}

	public function getInputSchema(): array
	{
		return $this->jlSchema(['file' => ['type' => 'string', 'description' => 'The name from list_jlogs_files.']]
			+ array_intersect_key($this->jlFilterSchema(), ['since' => 1, 'until' => 1])
			+ ['before' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Count back from this byte of the file: the value of older in the last answer.']], ['file']);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$filters = $this->jlFilters($arguments);
		$before  = $this->jlInt($arguments, 'before', 1, PHP_INT_MAX);
		$file    = $this->jlFile($arguments);
		[$count, $left] = $this->jlCount($file, $filters, $before, microtime(true) + self::SECONDS);
		if ($count['older'] !== null) {
			$this->jlLimit('Time was up at byte ' . $count['older'] . ' of the file. Call again with before: ' . $count['older'] . ' for the part above it, and add the numbers up.');
		}

		$this->jlLeftOut($left, false);

		return $this->jlAnswer($this->jlView($file) + $count + ['note' => 'The words of PHP count as levels: Fatal error, Parse error, Recoverable fatal error, Core error, Compile error and Uncaught are in ERROR, Warning in WARNING, Notice, Deprecated and Strict Standards in NOTICE. without_level: entries without a level in their first line; levels does not find those, search does.']);
	}
}
