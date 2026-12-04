<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

final class ListCategoriesTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'list_kunena_categories'; }

	public function getDescription(): string
	{
		return 'List Kunena categories as a tree (sections first, their categories indented under them, in Kunena\'s order): id, '
			. 'name, alias, section flag, published, locked, moderated (review), access, the groups that may start topics '
			. '(access_post) and reply (access_reply), stored topic/post counts and the last post, and which articles\' Kunena '
			. 'Discuss topics live there. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'parent_id'      => ['type' => 'integer', 'description' => 'Only this category\'s children (0 = sections only).'],
				'published_only' => ['type' => 'boolean', 'description' => 'Only published categories.'],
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

		$rows = $this->db->setQuery(
			'SELECT * FROM ' . $this->db->quoteName('#__kunena_categories') . ' ORDER BY parentid, ordering, id'
		)->loadAssocList('id') ?: [];

		$discussCats = [];

		foreach ($this->kuDiscussMap() as $topicId => $articles) {
			$cat = (int) $this->db->setQuery('SELECT category_id FROM ' . $this->db->quoteName('#__kunena_topics') . ' WHERE id = ' . (int) $topicId)->loadResult();
			$discussCats[$cat] = ($discussCats[$cat] ?? 0) + \count($articles);
		}

		$children = [];

		foreach ($rows as $id => $row) {
			$children[(int) $row['parentid']][] = (int) $id;
		}

		$out  = [];
		$walk = function (int $parent, int $level) use (&$walk, &$out, $rows, $children, $discussCats, $arguments): void {
			foreach ($children[$parent] ?? [] as $id) {
				$row = $rows[$id];

				if (empty($arguments['published_only']) || (int) $row['published'] === 1) {
					$params = new Registry((string) $row['params']);
					$item   = [
						'id'           => (int) $id,
						'level'        => $level,
						'parent_id'    => (int) $row['parentid'],
						'name'         => (string) $row['name'],
						'alias'        => (string) $row['alias'],
						'section'      => (int) $row['parentid'] === 0,
						'published'    => (int) $row['published'],
						'locked'       => (int) $row['locked'] === 1,
						'review'       => (int) $row['review'] === 1,
						'access'       => ['type' => (string) $row['accesstype'], 'access' => (int) $row['access']],
						'access_post'  => array_map('intval', (array) $params->get('access_post', [2, 6, 8])),
						'access_reply' => array_map('intval', (array) $params->get('access_reply', [2, 6, 8])),
						'num_topics'   => (int) $row['numTopics'],
						'num_posts'    => (int) $row['numPosts'],
						'last_post'    => $this->kuDate((int) $row['last_post_time']),
					];

					if (isset($discussCats[$id])) {
						$item['discuss_topics'] = $discussCats[$id];
					}

					$out[] = $item;
				}

				$walk($id, $level + 1);
			}
		};

		$start = isset($arguments['parent_id']) ? (int) $arguments['parent_id'] : 0;
		$walk($start, $start === 0 ? 0 : 1);

		if (isset($arguments['parent_id']) && (int) $arguments['parent_id'] === 0) {
			$out = array_values(array_filter($out, static fn (array $c): bool => $c['section']));
		}

		return ToolResult::json([
			'count'      => \count($out),
			'categories' => $out,
			'note'       => 'Sections (section: true) hold categories, not topics. access_post / access_reply are Joomla group ids; empty means Kunena\'s defaults apply until the category is saved once.',
		]);
	}
}
