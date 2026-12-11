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

/** Create a HikaShop product through class.product. */
final class CreateProductTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'create_hikashop_product'; }

	public function getDescription(): string
	{
		return 'Create a HikaShop product through HikaShop\'s own save (its plugins run). data holds #__hikashop_product columns: '
			. 'product_name (required), product_code (made from the name if left out), product_description (HTML), product_published, '
			. 'product_quantity (-1 = unlimited), product_weight / _unit, product_width / _length / _height / product_dimension_unit, '
			. 'product_tax_id (a tax category id), product_manufacturer_id, product_alias, product_page_title, product_meta_description, '
			. 'product_keywords, product_msrp, product_min_per_order / product_max_per_order, product_sale_start / _end, product_access, '
			. 'product_warehouse_id, product_condition, product_gtin, and custom-field columns. Optional prices, category_ids (else the root '
			. 'product category) and related / options product ids. Created unpublished unless product_published is 1.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'data'         => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Product columns.'],
				'prices'       => $this->hkPriceSchema(),
				'category_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
				'related_ids'  => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Related products.'],
				'option_ids'   => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Products offered as options.'],
			],
			'required'             => ['data'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$data = (array) ($arguments['data'] ?? []);

			if (trim((string) ($data['product_name'] ?? '')) === '') {
				return ['ok' => false, 'error' => 'data.product_name is required. Nothing was saved.'];
			}

			if (isset($data['product_parent_id'])) {
				return ['ok' => false, 'error' => 'Variants are made with create_hikashop_variants, not here. Nothing was saved.'];
			}

			[$obj, $err] = $this->hkProductData($data, true);

			if ($err !== null) {
				return ['ok' => false, 'error' => $err . ' Nothing was saved.'];
			}

			if (!empty($obj->product_code)) {
				$dupe = (int) $this->db->setQuery('SELECT product_id FROM #__hikashop_product WHERE product_code = ' . $this->db->quote((string) $obj->product_code))->loadResult();

				if ($dupe) {
					return ['ok' => false, 'error' => 'product_code "' . $obj->product_code . '" is already used by product ' . $dupe . '. Nothing was saved.'];
				}
			}

			$cats = isset($arguments['category_ids']) ? array_values(array_filter(array_map('intval', (array) $arguments['category_ids']))) : [];

			foreach ($cats as $c) {
				if (!(int) $this->db->setQuery("SELECT COUNT(*) FROM #__hikashop_category WHERE category_id = " . $c . " AND category_type IN ('product','root')")->loadResult()) {
					return ['ok' => false, 'error' => 'category ' . $c . ' is not a HikaShop product category. Nothing was saved.'];
				}
			}

			$prices = isset($arguments['prices']) ? $this->hkPriceObjects((array) $arguments['prices']) : null;

			$obj->product_type = 'main';

			if (!isset($obj->product_published)) {
				$obj->product_published = 0;
			}

			if ($prices !== null) {
				$obj->prices = $prices;
			}

			$class = $this->hkClass('product');
			$id    = $class->save($obj);

			if (!$id) {
				return ['ok' => false, 'error' => 'HikaShop refused to create the product (save() returned false). Most often the product_code (made from the name when not given) already exists: HikaShop inserts with INSERT IGNORE, so that fails without a message. Give a unique product_code; otherwise see hikashop_messages.'];
			}

			$id = (int) $id;

			if ($prices !== null) {
				$class->updatePrices($obj, $id);
			}

			$obj->categories = $cats;
			$class->updateCategories($obj, $id);

			foreach (['related' => 'related_ids', 'options' => 'option_ids'] as $type => $arg) {
				if (!empty($arguments[$arg])) {
					$list = [];
					$n    = 0;

					foreach (array_map('intval', (array) $arguments[$arg]) as $rid) {
						$list[] = (object) ['product_related_id' => $rid, 'product_related_ordering' => $n++];
					}

					$obj->{$type} = $list;
					$class->updateRelated($obj, $id, $type);
				}
			}

			return ['ok' => true, 'created' => true, 'product_id' => $id] + ($this->hkProductFull($id) ?? []);
		});
	}
}
