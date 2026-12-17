<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** HikaShop → Products → Categories → "Rebuild" (controllers/category.php rebuild()). */
final class RebuildCategoriesTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'rebuild_hikashop_categories'; }

	public function getDescription(): string
	{
		return 'Repair HikaShop\'s category tree (HikaShop → Categories → Rebuild): recomputes every category\'s left / right / depth '
			. 'from its parent, and hangs categories without a parent under the root, with HikaShop\'s own code. Use it when categories '
			. 'show in the wrong place or listings miss sub-categories. No arguments.';
	}

	public function getInputSchema(): array { return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false]; }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->hkRefuseArguments($arguments);

		return $this->hkExec($actor, 'category', 'manage', function (): array {
			$db     = $this->db;
			$class  = $this->hkClass('category');
			$select = 'SELECT category_left, category_right, category_depth, category_id, category_parent_id FROM #__hikashop_category ORDER BY category_left ASC';
			$cats   = $db->setQuery($select)->loadObjectList() ?: [];
			$root   = null;

			foreach ($cats as $cat) {
				if (empty($cat->category_parent_id) && ($root === null || (int) $cat->category_left < (int) $root->category_left)) {
					$root = $cat;
				}
			}

			if ($root === null) {
				return ['ok' => false, 'error' => 'HikaShop has no root category (a category with parent 0). Nothing was changed.'];
			}

			// As HikaShop's rebuild: parentless categories go under the root. Done before the tree is read
			// (HikaShop reads it first, so they are only placed on a second rebuild).
			$orphans = (int) $db->setQuery('SELECT COUNT(*) FROM #__hikashop_category WHERE category_parent_id = 0 AND category_id != ' . (int) $root->category_id)->loadResult();
			$db->setQuery('UPDATE #__hikashop_category SET category_parent_id = ' . (int) $root->category_id . ' WHERE category_parent_id = 0 AND category_id != ' . (int) $root->category_id)->execute();

			$class->categories = [];

			foreach ($db->setQuery($select)->loadObjectList() ?: [] as $cat) {
				$class->categories[$cat->category_parent_id][] = $cat;

				if ((int) $cat->category_id === (int) $root->category_id) {
					$root = $cat;
				}
			}

			$class->rebuildTree($root, 0, 1);

			return ['ok' => true, 'categories' => \count($cats), 'moved_under_root' => $orphans, 'root_id' => (int) $root->category_id];
		});
	}
}
