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

final class ListFilesTool extends JlogsToolBase
{
	public function getName(): string { return 'list_jlogs_files'; }

	public function getDescription(): string
	{
		return 'The log files JLogs shows: everything in Joomla\'s log folder and the folders in it, with size and the time of the last change (UTC). In the order set in the options of JLogs, unless you choose one. Use the name in file for the other JLogs tools.';
	}

	public function getInputSchema(): array
	{
		return $this->jlSchema([
			'name'          => ['type' => 'string', 'description' => 'Only files with this text in the name.'],
			'changed_since' => ['type' => 'string', 'description' => 'Only files changed since then: 2026-12-31 or 2026-12-31 14:30, UTC.'],
			'min_bytes'     => ['type' => 'integer', 'minimum' => 0, 'description' => 'Only files of this size or more.'],
			'sort'          => ['type' => 'string', 'enum' => self::ORDERS, 'description' => 'Left out: the order in the options of JLogs.'],
			'limit'         => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Default 50.'],
			'offset'        => ['type' => 'integer', 'minimum' => 0],
		]);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		[$limit, $offset] = $this->jlPage($arguments, 50);
		$name             = $this->jlText($arguments, 'name', 200) ?? '';
		$since            = $this->jlMoment($arguments, 'changed_since', false);
		$least            = $this->jlInt($arguments, 'min_bytes', 0, PHP_INT_MAX) ?? 0;
		$sort             = $this->jlChoice($arguments, 'sort', self::ORDERS) ?? $this->jlOptions()['sorting'];
		$files            = array_filter($this->jlFiles(), static fn ($f) => $f['bytes'] >= $least && ($since === null || $f['time'] >= $since) && ($name === '' || mb_stripos($f['file'], $name) !== false));

		return $this->jlAnswer([
			'folder' => $this->jlFolderName($this->jlFolder()),
			'total'  => count($files),
			'size'   => $this->jlSize(array_sum(array_column($files, 'bytes'))),
			'sort'   => $sort,
			'offset' => $offset,
			'files'  => array_map(fn ($f) => $this->jlView($f), array_slice($this->jlSort($files, $sort), $offset, $limit)),
			'note'   => $this->jlNote(),
		]);
	}
}
