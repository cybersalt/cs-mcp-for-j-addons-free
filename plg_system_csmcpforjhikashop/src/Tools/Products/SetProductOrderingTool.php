<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * The order of products inside one category (HikaShop → Products, filtered by a
 * category, ordering arrows / "save order"): #__hikashop_product_category.ordering,
 * the column HikaShop's ordering helper changes.
 */
final class SetProductOrderingTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'set_hikashop_product_ordering'; }

	public function getDescription(): string
	{
		return 'Set the order of products inside one HikaShop category (what the shop shows when a listing sorts by "ordering"; '
			. 'HikaShop → Products filtered by that category, ordering arrows). Give product_ids in the order wanted: they go first, '
			. 'and the category\'s other products follow in their current order. Returns the new order.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'category_id' => ['type' => 'integer', 'description' => 'The category.'],
				'product_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Products of that category, first to last (at most 500).'],
			],
			'required'             => ['category_id', 'product_ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$catId = (int) ($arguments['category_id'] ?? 0);
		$ids   = $this->hkIds($arguments, 'product_ids', 500);

		return $this->hkExec($actor, 'product', 'manage', function () use ($catId, $ids): array {
			$db   = $this->db;
			$rows = $db->setQuery(
				'SELECT product_category_id, product_id FROM #__hikashop_product_category WHERE category_id = ' . $catId . ' ORDER BY ordering ASC, product_category_id ASC'
			)->loadAssocList('product_id', 'product_category_id') ?: [];

			if ($rows === []) {
				return ['ok' => false, 'error' => 'Category ' . $catId . ' has no products (or does not exist). Nothing was changed.'];
			}

			$notIn = array_values(array_diff($ids, array_map('intval', array_keys($rows))));

			if ($notIn !== []) {
				return ['ok' => false, 'error' => 'These products are not in category ' . $catId . ': ' . implode(', ', $notIn) . '. Nothing was changed.'];
			}

			$order = array_merge($ids, array_values(array_diff(array_map('intval', array_keys($rows)), $ids)));

			foreach ($order as $i => $pid) {
				$db->setQuery('UPDATE #__hikashop_product_category SET ordering = ' . ($i + 1) . ' WHERE product_category_id = ' . (int) $rows[$pid])->execute();
			}

			return ['ok' => true, 'category_id' => $catId, 'order' => $order];
		});
	}
}
