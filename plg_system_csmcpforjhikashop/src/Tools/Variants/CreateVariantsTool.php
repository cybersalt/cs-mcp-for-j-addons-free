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

/** Generate variants for value combinations (class.product populateVariant()). */
final class CreateVariantsTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'create_hikashop_variants'; }

	public function getDescription(): string
	{
		return 'Create variants of a HikaShop product for every combination of the values you list, one list per characteristic '
			. 'the product has (HikaShop\'s own populateVariant(), the Variants tab\'s "Add variants"). Combinations that already exist are skipped. '
			. 'New variants copy the product; set their price, stock or code with set_hikashop_product_prices / update_hikashop_product.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'product_id' => ['type' => 'integer'],
				'values'     => [
					'type' => 'array',
					'items' => [
						'type' => 'object',
						'properties' => ['characteristic_id' => ['type' => 'integer'], 'value_ids' => ['type' => 'array', 'items' => ['type' => 'integer']]],
						'required' => ['characteristic_id', 'value_ids'],
					],
					'description' => 'One entry for EACH characteristic attached to the product.',
				],
				'quantity' => ['type' => 'integer', 'description' => 'Stock for the new variants (-1 unlimited). Default: as HikaShop sets it.'],
			],
			'required' => ['product_id', 'values'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$pid = (int) $arguments['product_id'];
			$this->hkRequireProduct($pid, ['main']);

			$add   = [];
			$combo = 1;

			foreach ((array) $arguments['values'] as $i => $v) {
				$cid  = (int) ($v['characteristic_id'] ?? 0);
				$vals = array_values(array_unique(array_filter(array_map('intval', (array) ($v['value_ids'] ?? [])))));

				if ($cid <= 0 || $vals === []) {
					return ['ok' => false, 'error' => 'values[' . $i . ']: characteristic_id and at least one value id are needed. Nothing was created.'];
				}

				$ok = (int) $this->db->setQuery('SELECT COUNT(*) FROM #__hikashop_characteristic WHERE characteristic_parent_id = ' . $cid . ' AND characteristic_id IN (' . implode(',', $vals) . ')')->loadResult();

				if ($ok !== \count($vals)) {
					return ['ok' => false, 'error' => 'values[' . $i . ']: some value ids are not values of characteristic ' . $cid . '. Nothing was created.'];
				}

				$add[$cid] = $vals;
				$combo    *= \count($vals);
			}

			if ($combo > 500) {
				return ['ok' => false, 'error' => 'That makes ' . $combo . ' combinations; the most at once is 500. Nothing was created.'];
			}

			$before = array_map('intval', $this->db->setQuery("SELECT product_id FROM #__hikashop_product WHERE product_type = 'variant' AND product_parent_id = " . $pid)->loadColumn() ?: []);

			if (!$this->hkClass('product')->populateVariant($pid, ['variant_add' => $add])) {
				return ['ok' => false, 'error' => 'HikaShop refused: list exactly one entry per characteristic attached to the product (see get_hikashop_product → characteristics.attached). Nothing was created.'];
			}

			$after   = array_map('intval', $this->db->setQuery("SELECT product_id FROM #__hikashop_product WHERE product_type = 'variant' AND product_parent_id = " . $pid)->loadColumn() ?: []);
			$created = array_values(array_diff($after, $before));

			if ($created !== [] && isset($arguments['quantity'])) {
				$this->db->setQuery('UPDATE #__hikashop_product SET product_quantity = ' . (int) $arguments['quantity'] . ' WHERE product_id IN (' . implode(',', $created) . ')')->execute();
			}

			return ['ok' => true, 'product_id' => $pid, 'created' => $created, 'variants_total' => \count($after)];
		});
	}
}
