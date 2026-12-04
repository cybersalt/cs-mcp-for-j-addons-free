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
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;

/**
 * Kunena's admin "Save order" (CategoriesController::saveOrder()): each listed
 * category gets ordering 1, 2, 3... in the order given, saved through
 * KunenaCategory, which needs administrator rights in its parent.
 */
final class ReorderCategoriesTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'reorder_kunena_categories'; }

	public function getDescription(): string
	{
		return 'Set the display order of sibling Kunena categories (or of the sections): pass their ids in the order wanted. '
			. 'All must share one parent. Saved through Kunena\'s category class, as its admin "Save order" does.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Category ids, first to last. Siblings not listed keep their place after these.'],
			],
			'required'             => ['ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.edit');

		$ids     = $this->kuIds($arguments, 'category');
		$parents = $this->db->setQuery(
			'SELECT id, parentid FROM ' . $this->db->quoteName('#__kunena_categories') . ' WHERE id IN (' . implode(',', $ids) . ')'
		)->loadAssocList('id', 'parentid') ?: [];

		if (\count($parents) !== \count($ids)) {
			throw new \InvalidArgumentException('Unknown category id(s): ' . implode(', ', array_diff($ids, array_map('intval', array_keys($parents)))) . '. Nothing was changed.');
		}

		if (\count(array_unique(array_map('intval', $parents))) > 1) {
			throw new \InvalidArgumentException('All ids must share one parent. Nothing was changed.');
		}

		$parentId = (int) reset($parents);
		$siblings = array_map('intval', $this->db->setQuery(
			'SELECT id FROM ' . $this->db->quoteName('#__kunena_categories') . ' WHERE parentid = ' . $parentId . ' ORDER BY ordering, id'
		)->loadColumn() ?: []);
		$order    = array_merge($ids, array_values(array_diff($siblings, $ids)));

		$this->kuRun($actor, function () use ($order): void {
			foreach ($order as $pos => $id) {
				$category = KunenaCategoryHelper::get($id, true);

				if ((int) $category->ordering === $pos + 1) {
					continue;
				}

				if (!$category->getParent()->isAuthorised('admin') && !$this->kuMe()->isAdmin()) {
					throw new \RuntimeException('This account is not a Kunena administrator of category ' . $id . '\'s parent.');
				}

				$category->ordering = $pos + 1;
				$category->save();
			}

			$this->kuClearCache();
		});

		$now = $this->db->setQuery(
			'SELECT id, name, ordering FROM ' . $this->db->quoteName('#__kunena_categories') . ' WHERE parentid = ' . $parentId . ' ORDER BY ordering, id'
		)->loadAssocList() ?: [];
		$got = array_map(static fn (array $r): int => (int) $r['id'], $now);

		return ToolResult::json([
			'ok'        => \array_slice($got, 0, \count($ids)) === $ids,
			'parent_id' => $parentId,
			'order'     => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'ordering' => (int) $r['ordering']], $now),
		]);
	}
}
