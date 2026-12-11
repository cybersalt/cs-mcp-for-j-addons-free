<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Variants;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\ProductsTrait;
use Joomla\CMS\User\User;

/** Delete variants of a product (class.product deleteVariants()). */
final class DeleteVariantsTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'delete_hikashop_variants'; }

	public function getDescription(): string
	{
		return 'Permanently delete variants of a HikaShop product (HikaShop\'s own deleteVariants(): their prices and files go too). There is no undo.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => ['product_id' => ['type' => 'integer'], 'variant_ids' => ['type' => 'array', 'items' => ['type' => 'integer']]],
			'required' => ['product_id', 'variant_ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'delete', function () use ($arguments): array {
			$pid = (int) $arguments['product_id'];
			$this->hkRequireProduct($pid, ['main', 'trash']);
			$ids = $this->hkIds($arguments, 'variant_ids');

			$mine = array_map('intval', $this->db->setQuery("SELECT product_id FROM #__hikashop_product WHERE product_type = 'variant' AND product_parent_id = " . $pid . ' AND product_id IN (' . implode(',', $ids) . ')')->loadColumn() ?: []);

			if ($mine === []) {
				return ['ok' => false, 'error' => 'None of those ids are variants of product ' . $pid . '. Nothing was deleted.'];
			}

			$this->hkClass('product')->deleteVariants($pid, $mine);
			$left = array_map('intval', $this->db->setQuery('SELECT product_id FROM #__hikashop_product WHERE product_id IN (' . implode(',', $mine) . ')')->loadColumn() ?: []);

			return ['ok' => $left === [], 'deleted' => array_values(array_diff($mine, $left)), 'not_deleted' => $left, 'not_variants_of_product' => array_values(array_diff($ids, $mine))];
		});
	}
}
