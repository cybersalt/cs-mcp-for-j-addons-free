<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

final class ListCategoriesTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'list_phocagallery_categories'; }

	public function getDescription(): string
	{
		return 'List Phoca Gallery categories with their parent, state, approval, access level, owner, upload folder and how many '
			. 'images and subcategories each has; filter by parent, state, approval, owner, language or a title search. '
			. 'tree: true returns them nested in their order.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'parent_id' => ['type' => 'integer', 'description' => 'Only the direct children of this category (0 = top level).'],
				'published' => ['type' => 'boolean'],
				'approved'  => ['type' => 'boolean'],
				'owner_id'  => ['type' => 'integer'],
				'language'  => ['type' => 'string'],
				'search'    => ['type' => 'string', 'description' => 'Part of the title or alias, or "id:12".'],
				'tree'      => ['type' => 'boolean', 'description' => 'Return every matching category nested under its parent (ignores limit/offset).'],
				'limit'     => ['type' => 'integer', 'description' => 'Default 100, max 500.'],
				'offset'    => ['type' => 'integer'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor);

		$db    = $this->db;
		$where = [];

		if (\array_key_exists('parent_id', $arguments)) {
			$where[] = 'c.parent_id = ' . (int) $arguments['parent_id'];
		}

		foreach (['published', 'approved'] as $flag) {
			if (\array_key_exists($flag, $arguments)) {
				$where[] = 'c.' . $flag . ' = ' . (int) (bool) $arguments[$flag];
			}
		}

		if (\array_key_exists('owner_id', $arguments)) {
			$where[] = 'c.owner_id = ' . (int) $arguments['owner_id'];
		}

		if (!empty($arguments['language'])) {
			$where[] = 'c.language = ' . $db->quote((string) $arguments['language']);
		}

		$search = trim((string) ($arguments['search'] ?? ''));

		if ($search !== '') {
			if (preg_match('/^id:(\d+)$/i', $search, $m)) {
				$where[] = 'c.id = ' . (int) $m[1];
			} else {
				$like    = $db->quote('%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%');
				$where[] = '(c.title LIKE ' . $like . ' OR c.alias LIKE ' . $like . ')';
			}
		}

		$sql = ' FROM ' . $db->quoteName('#__phocagallery_categories') . ' c' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
		$tree = !empty($arguments['tree']);

		$rows = $db->setQuery(
			'SELECT c.*,'
			. ' (SELECT COUNT(*) FROM ' . $db->quoteName('#__phocagallery') . ' i WHERE i.catid = c.id) AS image_count,'
			. ' (SELECT COUNT(*) FROM ' . $db->quoteName('#__phocagallery_categories') . ' s WHERE s.parent_id = c.id) AS subcategory_count'
			. $sql . ' ORDER BY c.parent_id, c.ordering, c.id',
			$tree ? 0 : $this->pgOffset($arguments),
			$tree ? 0 : $this->pgLimit($arguments, 100)
		)->loadAssocList() ?: [];

		$owners = $this->pgUsers(array_column($rows, 'owner_id'));
		$items  = [];

		foreach ($rows as $row) {
			$item                      = $this->pgFormatCategory($row);
			$item['image_count']       = (int) $row['image_count'];
			$item['subcategory_count'] = (int) $row['subcategory_count'];
			$item['owner']             = $owners[(int) $row['owner_id']] ?? null;
			$items[(int) $row['id']]   = $item;
		}

		if ($tree) {
			$roots = [];

			foreach ($items as $id => &$item) {
				$item['children'] = $item['children'] ?? [];
			}

			unset($item);

			foreach (array_keys($items) as $id) {
				$parent = $items[$id]['parent_id'];

				if ($parent && isset($items[$parent])) {
					$items[$parent]['children'][] = &$items[$id];
				} else {
					$roots[] = &$items[$id];
				}
			}

			return ToolResult::json(['total' => \count($items), 'tree' => $roots]);
		}

		return ToolResult::json([
			'total'      => (int) $db->setQuery('SELECT COUNT(*)' . $sql)->loadResult(),
			'categories' => array_values($items),
		]);
	}
}
