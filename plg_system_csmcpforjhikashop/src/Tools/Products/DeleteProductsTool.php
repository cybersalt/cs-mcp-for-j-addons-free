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

/** Permanently delete trashed products (and their variants, prices, files, custom-field data) with class.product delete(). */
final class DeleteProductsTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'delete_hikashop_products'; }

	public function getDescription(): string
	{
		return 'Permanently delete HikaShop products through HikaShop\'s own delete: their variants, prices, images and files go too. '
			. 'There is no undo. A main product must be in the trash first (trash_hikashop_products); variants can be deleted directly. '
			. 'Orders keep their own copy of the product lines.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'product_id values (at most 50).']],
			'required'   => ['ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'delete', function () use ($arguments): array {
			$ids   = $this->hkIds($arguments, 'ids', 50);
			$types = $this->db->setQuery('SELECT product_id, product_type FROM #__hikashop_product WHERE product_id IN (' . implode(',', $ids) . ')')->loadAssocList('product_id', 'product_type') ?: [];

			foreach ($types as $pid => $type) {
				if ($type === 'main') {
					return ['ok' => false, 'error' => 'Product ' . $pid . ' is not in the trash. Trash it first with trash_hikashop_products. Nothing was deleted.'];
				}
			}

			if ($types === []) {
				return ['ok' => false, 'error' => 'None of those products exist. Nothing was deleted.'];
			}

			$found = array_map('intval', array_keys($types));
			$copy  = $found;
			$this->hkClass('product')->delete($copy);

			$left = array_map('intval', $this->db->setQuery('SELECT product_id FROM #__hikashop_product WHERE product_id IN (' . implode(',', $found) . ')')->loadColumn() ?: []);

			return [
				'ok'          => $left === [],
				'deleted'     => array_values(array_diff($found, $left)),
				'not_deleted' => $left,
				'with_variants' => array_values(array_diff(array_map('intval', $copy), $found)),
				'missing'     => array_values(array_diff($ids, $found)),
			];
		});
	}
}
