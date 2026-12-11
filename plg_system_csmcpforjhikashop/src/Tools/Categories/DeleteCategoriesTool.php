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

/** Delete HikaShop categories through class.category delete(). */
final class DeleteCategoriesTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'delete_hikashop_categories'; }

	public function getDescription(): string
	{
		return 'Delete HikaShop categories through HikaShop\'s own delete: sub-categories move up one level and products stay '
			. '(they lose that category; one left with none goes to the root category). HikaShop\'s built-in categories '
			. '(root, product, tax, manufacturer, status) cannot be deleted. There is no undo.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'At most 50.']], 'required' => ['ids'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'category', 'delete', function () use ($arguments): array {
			$ids   = $this->hkIds($arguments, 'ids', 50);
			$found = array_map('intval', $this->db->setQuery('SELECT category_id FROM #__hikashop_category WHERE category_id IN (' . implode(',', $ids) . ')')->loadColumn() ?: []);

			if ($found === []) {
				return ['ok' => false, 'error' => 'None of those categories exist. Nothing was deleted.'];
			}

			$copy = $found;
			$this->hkClass('category')->delete($copy);
			$left = array_map('intval', $this->db->setQuery('SELECT category_id FROM #__hikashop_category WHERE category_id IN (' . implode(',', $found) . ')')->loadColumn() ?: []);

			return ['ok' => $left === [], 'deleted' => array_values(array_diff($found, $left)), 'not_deleted' => $left, 'missing' => array_values(array_diff($ids, $found))];
		});
	}
}
