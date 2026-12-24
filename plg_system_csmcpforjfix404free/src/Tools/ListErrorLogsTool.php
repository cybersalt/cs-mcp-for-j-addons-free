<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class ListErrorLogsTool extends Fix404ToolBase
{
	private const SORTS = ['hits' => 'hits', 'first_seen' => 'datetime_created', 'address' => 'error_url', 'id' => 'id'];

	public function getName(): string { return 'list_fix404_error_logs'; }

	public function getDescription(): string
	{
		return 'The 404 log of Fix 404 Error Links: missing pages visitors asked for, with the number of hits. Search in the address, filter by hits or date, sort. The log holds no IP addresses. To fix one, use create_fix404_redirect with error_log_id.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema([
			'search'     => ['type' => 'string', 'description' => 'Text in the address. For an address with letters such as é, give the whole address.'],
			'code'       => ['type' => 'integer', 'description' => 'Only this error code, for example 404.'],
			'min_hits'   => ['type' => 'integer', 'minimum' => 1],
			'since'      => ['type' => 'string', 'description' => 'First seen on or after this date (YYYY-MM-DD, UTC).'],
			'sort'       => ['type' => 'string', 'enum' => array_keys(self::SORTS), 'description' => 'Default first_seen.'],
			'direction'  => ['type' => 'string', 'enum' => ['asc', 'desc'], 'description' => 'Default desc.'],
			'limit'      => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Default 30.'],
			'offset'     => ['type' => 'integer', 'minimum' => 0],
		]);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$db              = $this->db;
		[$limit, $start] = $this->fxPage($arguments);
		$where           = [];
		$search          = trim((string) $this->fxText($arguments, 'search', 500));
		if ($search !== '') {
			$where[] = '(' . $this->fxLike('error_url', htmlentities($search, ENT_COMPAT, 'UTF-8')) . ' OR ' . $this->fxLike('error_url', $this->fxEncoded(ltrim($search, '/'))) . ')';
		}
		if (($code = $this->fxInt($arguments, 'code', 100, 599)) !== null) {
			$where[] = $db->quoteName('error_code') . ' = ' . $code;
		}
		if (($hits = $this->fxInt($arguments, 'min_hits', 1, PHP_INT_MAX)) !== null) {
			$where[] = $db->quoteName('hits') . ' >= ' . $hits;
		}
		if (($since = $this->fxText($arguments, 'since', 10)) !== null) {
			$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $since);
			if ($date === false || $date->format('Y-m-d') !== $since) {
				throw $this->fxBad('since must be a date like 2026-12-31.');
			}
			$where[] = $db->quoteName('datetime_created') . ' >= ' . $db->quote($since . ' 00:00:00');
		}
		$sort  = self::SORTS[$this->fxChoice($arguments, 'sort', array_keys(self::SORTS)) ?? 'first_seen'];
		$dir   = ($this->fxChoice($arguments, 'direction', ['asc', 'desc']) ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
		$query = $this->fxQuery()->select('*')->from($db->quoteName('#__fix404errorlinks_error404logs'))->order($db->quoteName($sort) . ' ' . $dir . ', ' . $db->quoteName('id') . ' ' . $dir);
		if ($where !== []) {
			$query->where($where);
		}

		return ToolResult::json([
			'total'   => $this->fxCount('#__fix404errorlinks_error404logs', implode(' AND ', $where)),
			'offset'  => $start,
			'entries' => array_map(fn ($r) => $this->fxLogView($r), $db->setQuery($query, $start, $limit)->loadAssocList()),
			'note'    => $this->fxLogNote(),
		]);
	}
}
