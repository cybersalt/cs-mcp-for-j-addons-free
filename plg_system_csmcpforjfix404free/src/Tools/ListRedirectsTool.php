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

final class ListRedirectsTool extends Fix404ToolBase
{
	private const SORTS = ['order' => 'ordering', 'hits' => 'hits', 'last_visit' => 'last_access', 'source' => 'source_url', 'id' => 'id'];

	public function getName(): string { return 'list_fix404_redirects'; }

	public function getDescription(): string
	{
		return 'The redirects of Fix 404 Error Links with their source, target, HTTP code, notes and number of visits. Search in source, target and notes; filter by state, action or code; sort. Joomla\'s own redirects are in list_redirects.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema([
			'search'     => ['type' => 'string', 'description' => 'Text in the source, the target or the notes.'],
			'state'      => ['type' => 'string', 'enum' => ['published', 'unpublished']],
			'action'     => ['type' => 'string', 'enum' => self::ACTIONS],
			'http_code'  => ['type' => 'integer'],
			'match_type' => ['type' => 'string', 'enum' => self::MATCH_TYPES],
			'regex'      => ['type' => 'boolean'],
			'sort'       => ['type' => 'string', 'enum' => array_keys(self::SORTS), 'description' => 'Default order: the order in which they run.'],
			'direction'  => ['type' => 'string', 'enum' => ['asc', 'desc'], 'description' => 'Default asc.'],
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
			$where[] = '(' . implode(' OR ', array_map(fn ($c) => $this->fxLike($c, $search), ['source_url', 'target_url', 'notes'])) . ')';
		}
		if (($state = $this->fxChoice($arguments, 'state', ['published', 'unpublished'])) !== null) {
			$where[] = $db->quoteName('state') . ' = ' . ($state === 'published' ? 1 : 0);
		}
		if (($action = $this->fxChoice($arguments, 'action', self::ACTIONS)) !== null) {
			$where[] = $db->quoteName('action_type') . ' = ' . $db->quote($action);
		}
		if (($code = $this->fxInt($arguments, 'http_code', 100, 599)) !== null) {
			$where[] = $db->quoteName('action_code') . ' = ' . $code;
		}
		if (($type = $this->fxChoice($arguments, 'match_type', self::MATCH_TYPES)) !== null) {
			$where[] = $db->quoteName('match_type') . ' = ' . $db->quote($type);
		}
		if (($regex = $this->fxBool($arguments, 'regex')) !== null) {
			$where[] = $db->quoteName('regex') . ' = ' . (int) $regex;
		}
		$sort  = self::SORTS[$this->fxChoice($arguments, 'sort', array_keys(self::SORTS)) ?? 'order'];
		$dir   = ($this->fxChoice($arguments, 'direction', ['asc', 'desc']) ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
		$query = $this->fxQuery()->select('*')->from($db->quoteName('#__fix404errorlinks_redirects'))->order($db->quoteName($sort) . ' ' . $dir . ', ' . $db->quoteName('id') . ' ' . $dir);
		if ($where !== []) {
			$query->where($where);
		}

		return ToolResult::json([
			'total'     => $this->fxCount('#__fix404errorlinks_redirects', implode(' AND ', $where)),
			'offset'    => $start,
			'redirects' => array_map(fn ($r) => $this->fxRuleView($r), $db->setQuery($query, $start, $limit)->loadAssocList()),
			'note'      => 'Redirects run on every address of the site, in this order; the first one that matches wins. Between redirects with the same order number the order is not certain; move_fix404_redirect gives each a number of its own. Sources and targets are relative to the site address.',
		]);
	}
}
