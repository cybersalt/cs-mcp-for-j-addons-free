<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

final class ListTopicsTool extends AbstractTool
{
	use KunenaBootTrait;

	private const STATES = ['published' => 0, 'unapproved' => 1, 'deleted' => 2, 'topic_deleted' => 3, 'empty' => 4];

	public function getName(): string { return 'list_kunena_topics'; }

	public function getDescription(): string
	{
		return 'List Kunena topics, newest activity first: filter by category (optionally with its children), state (published, '
			. 'unapproved, deleted/trashed), author, sticky, locked, shadows of moved topics, subject text, or last-post date. '
			. 'Each topic shows its counters, first and last post, and the articles whose Kunena Discuss topic it is. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'category_id'       => ['type' => 'integer'],
				'include_children'  => ['type' => 'boolean', 'description' => 'With category_id: also its child categories.'],
				'state'             => ['type' => 'string', 'enum' => ['published', 'unapproved', 'deleted', 'topic_deleted', 'empty', 'any'], 'description' => 'Default published.'],
				'user_id'           => ['type' => 'integer', 'description' => 'Topics started by this user.'],
				'sticky'            => ['type' => 'boolean'],
				'locked'            => ['type' => 'boolean'],
				'include_shadows'   => ['type' => 'boolean', 'description' => 'Include shadows of moved topics (default false).'],
				'search'            => ['type' => 'string', 'description' => 'Text in the subject.'],
				'since'             => ['type' => 'string', 'description' => 'Last post on or after this date (UTC).'],
				'discuss_only'      => ['type' => 'boolean', 'description' => 'Only topics that are an article\'s Kunena Discuss topic.'],
				'limit'             => ['type' => 'integer', 'description' => 'Default 50, max 200.'],
				'offset'            => ['type' => 'integer'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor);

		$db      = $this->db;
		$where   = [];
		$discuss = $this->kuDiscussMap();

		if (!empty($arguments['category_id'])) {
			$ids = [(int) $arguments['category_id']];

			if (!empty($arguments['include_children'])) {
				$ids = array_merge($ids, $this->kuDescendantCategoryIds((int) $arguments['category_id']));
			}

			$where[] = 'category_id IN (' . implode(',', $ids) . ')';
		}

		$state = (string) ($arguments['state'] ?? 'published');

		if ($state !== 'any') {
			if (!isset(self::STATES[$state])) {
				throw new \InvalidArgumentException('state must be one of: ' . implode(', ', array_keys(self::STATES)) . ', any.');
			}

			$where[] = 'hold = ' . self::STATES[$state];
		}

		if (empty($arguments['include_shadows'])) {
			$where[] = 'moved_id = 0';
		}

		if (!empty($arguments['user_id'])) {
			$where[] = 'first_post_userid = ' . (int) $arguments['user_id'];
		}

		if (isset($arguments['sticky'])) {
			$where[] = $arguments['sticky'] ? 'ordering > 0' : 'ordering = 0';
		}

		if (isset($arguments['locked'])) {
			$where[] = 'locked = ' . ($arguments['locked'] ? 1 : 0);
		}

		if (!empty($arguments['search'])) {
			$where[] = 'subject LIKE ' . $this->kuLike((string) $arguments['search']);
		}

		if (!empty($arguments['since'])) {
			$ts = strtotime((string) $arguments['since'] . ' UTC');

			if ($ts === false) {
				throw new \InvalidArgumentException('since is not a date.');
			}

			$where[] = 'last_post_time >= ' . $ts;
		}

		if (!empty($arguments['discuss_only'])) {
			$where[] = $discuss === [] ? '0' : 'id IN (' . implode(',', array_keys($discuss)) . ')';
		}

		$sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
		$total    = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__kunena_topics') . $sqlWhere)->loadResult();
		$rows     = $db->setQuery(
			'SELECT * FROM ' . $db->quoteName('#__kunena_topics') . $sqlWhere . ' ORDER BY last_post_time DESC, id DESC',
			$this->kuOffset($arguments),
			$this->kuLimit($arguments)
		)->loadAssocList() ?: [];

		$names = $db->setQuery('SELECT id, name FROM ' . $db->quoteName('#__kunena_categories'))->loadAssocList('id', 'name') ?: [];

		return ToolResult::json([
			'total'  => $total,
			'count'  => \count($rows),
			'topics' => array_map(function (array $r) use ($discuss, $names): array {
				$t                  = $this->kuFormatTopicRow($r, $discuss);
				$t['category_name'] = $names[(int) $r['category_id']] ?? null;

				return $t;
			}, $rows),
		]);
	}
}
