<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products;

\defined('_JEXEC') or die;

/**
 * Shared by the product tools. Reads go straight to HikaShop's tables; writes
 * go through HikaShop's class.product (save, updatePrices, updateCategories,
 * updateRelated, trash, delete, the variant methods), so HikaShop's own
 * plugins (onBefore/AfterProductCreate/Update/Delete…) run.
 *
 * ⚠️ HikaShop's updatePrices() and updateCategories() REPLACE: every price /
 * category not in the list is deleted, and an empty category list puts the
 * product in the root product category. They are only called by the tools
 * whose job is to set that whole list (set_hikashop_product_prices,
 * set_hikashop_product_categories, and create_hikashop_product when the lists
 * are given). update_hikashop_product never touches them.
 */
trait ProductsTrait
{
	/** Columns of #__hikashop_product that HikaShop keeps up to date itself. */
	private static array $hkProductReadonly = [
		'product_id', 'product_created', 'product_modified', 'product_hit', 'product_sales', 'product_last_seen_date',
		'product_average_score', 'product_total_vote', 'product_sort_price', 'product_type',
	];

	protected function hkProductRow(int $id): ?array
	{
		$row = $this->db->setQuery('SELECT * FROM #__hikashop_product WHERE product_id = ' . $id, 0, 1)->loadAssoc();

		return $row ?: null;
	}

	/** Validate a product `data` object against the live columns; returns [object, error]. */
	protected function hkProductData(array $data, bool $isNew): array
	{
		$cols = $this->hkColumns('product');
		$obj  = new \stdClass();

		foreach ($data as $col => $val) {
			$col = (string) $col;

			if (!isset($cols[$col])) {
				return [null, '"' . $col . '" is not a column of #__hikashop_product (custom fields are columns too; see list_hikashop_tables with_columns).'];
			}

			if (\in_array($col, self::$hkProductReadonly, true)) {
				return [null, $col . ' is kept by HikaShop itself' . ($col === 'product_type' ? ' (use trash_ / restore_hikashop_products, create_hikashop_variants)' : '') . '.'];
			}

			if ($col === 'product_parent_id' && !$isNew) {
				return [null, 'product_parent_id cannot be changed on an existing product.'];
			}

			// Buying the product puts the buyer in this Joomla group (HikaShop's "group" plugin): Super Users only,
			// like the group settings of set_hikashop_config.
			if ($col === 'product_group_after_purchase' && (string) $val !== '' && (string) $val !== '0'
				&& !\Joomla\CMS\Factory::getApplication()->getIdentity()->authorise('core.admin')) {
				return [null, 'product_group_after_purchase (the Joomla group a buyer joins) can only be set by a Super User.'];
			}

			try {
				$obj->$col = \is_array($val) || \is_object($val) ? $this->hkCleanList('product', $col, (array) $val) : $this->hkCleanValue('product', $col, $val);
			} catch (\InvalidArgumentException $ex) {
				return [null, $ex->getMessage()];
			}
		}

		foreach (['product_sale_start', 'product_sale_end'] as $d) {
			if (isset($obj->$d) && $obj->$d !== '' && !is_numeric($obj->$d)) {
				$obj->$d = (string) $this->hkTime($obj->$d, $d);
			}
		}

		return [$obj, null];
	}

	/**
	 * Price list argument → HikaShop price objects. Each price:
	 * {value, currency (code or id; default main), min_quantity, access,
	 *  users, zone, start, end, site_id}. access / users / zone / dates are
	 * stored by HikaShop only on the Business edition.
	 */
	protected function hkPriceObjects(array $prices): array
	{
		$out  = [];
		$main = (int) hikashop_config()->get('main_currency', 1);

		foreach ($prices as $i => $p) {
			if (!\is_array($p) || !isset($p['value']) || !is_numeric($p['value'])) {
				throw new \InvalidArgumentException('prices[' . $i . ']: value must be a number.');
			}

			$cur = $p['currency'] ?? $main;

			if (!is_numeric($cur)) {
				$cur = (int) $this->db->setQuery('SELECT currency_id FROM #__hikashop_currency WHERE currency_code = ' . $this->db->quote(strtoupper((string) $cur)))->loadResult();

				if ($cur === 0) {
					throw new \InvalidArgumentException('prices[' . $i . ']: unknown currency code "' . $p['currency'] . '".');
				}
			} elseif (!(int) $this->db->setQuery('SELECT COUNT(*) FROM #__hikashop_currency WHERE currency_id = ' . (int) $cur)->loadResult()) {
				throw new \InvalidArgumentException('prices[' . $i . ']: no currency with id ' . (int) $cur . '.');
			}

			$o                     = new \stdClass();
			$o->price_value        = (string) $p['value'];
			$o->price_currency_id  = (int) $cur;
			$o->price_min_quantity = max(0, (int) ($p['min_quantity'] ?? 0));
			$o->price_access       = (string) $this->hkCleanValue('price', 'price_access', (string) ($p['access'] ?? 'all'));
			$o->price_users        = (string) $this->hkCleanValue('price', 'price_users', (string) ($p['users'] ?? ''));
			$o->price_zone_id      = (string) $this->hkCleanValue('price', 'price_zone_id', (string) ($p['zone'] ?? ''));
			$o->price_start_date   = (int) ($this->hkTime($p['start'] ?? null, 'prices[' . $i . '].start') ?? 0);
			$o->price_end_date     = (int) ($this->hkTime($p['end'] ?? null, 'prices[' . $i . '].end') ?? 0);
			$o->price_site_id      = (string) $this->hkCleanValue('price', 'price_site_id', (string) ($p['site_id'] ?? ''));

			if ((float) $o->price_value == 0.0) {
				// HikaShop's updatePrices() skips a 0 unless it is written exactly as "0.00000".
				$o->price_value = '0.00000';
			}

			$out[] = $o;
		}

		return $out;
	}

	protected function hkPriceSchema(): array
	{
		return [
			'type'  => 'array',
			'items' => [
				'type'       => 'object',
				'properties' => [
					'value'        => ['type' => 'number', 'description' => 'Price (without tax unless the store enters prices with tax).'],
					'currency'     => ['type' => 'string', 'description' => 'Currency code (e.g. "USD") or currency_id; default the main currency.'],
					'min_quantity' => ['type' => 'integer', 'description' => 'Quantity this price starts at (volume pricing). 0 or 1 = from the first unit.'],
					'access'       => ['type' => 'string', 'description' => 'Business edition: "all" or a comma list of Joomla group ids that get this price.'],
					'users'        => ['type' => 'string', 'description' => 'Business edition: comma list of Joomla user ids that get this price.'],
					'zone'         => ['type' => 'string', 'description' => 'Business edition: zone_namekey this price applies in.'],
					'start'        => ['type' => 'string', 'description' => 'Business edition: price valid from (YYYY-MM-DD HH:MM:SS).'],
					'end'          => ['type' => 'string', 'description' => 'Business edition: price valid until.'],
				],
				'required' => ['value'],
			],
		];
	}

	/** Everything about one product, for get_hikashop_product and write results. */
	protected function hkProductFull(int $id, bool $withVariants = true): ?array
	{
		$db  = $this->db;
		$row = $this->hkProductRow($id);

		if ($row === null) {
			return null;
		}

		$row['product_created_date']  = $this->hkDate($row['product_created'] ?? 0);
		$row['product_modified_date'] = $this->hkDate($row['product_modified'] ?? 0);

		$prices = $db->setQuery(
			'SELECT p.*, c.currency_code FROM #__hikashop_price p LEFT JOIN #__hikashop_currency c ON c.currency_id = p.price_currency_id
			 WHERE p.price_product_id = ' . $id . ' ORDER BY p.price_currency_id, p.price_min_quantity'
		)->loadAssocList() ?: [];

		$cats = $db->setQuery(
			'SELECT c.category_id, c.category_name, c.category_type, pc.ordering FROM #__hikashop_product_category pc
			 JOIN #__hikashop_category c ON c.category_id = pc.category_id WHERE pc.product_id = ' . $id . ' ORDER BY pc.ordering'
		)->loadAssocList() ?: [];

		$related = $db->setQuery(
			'SELECT r.product_related_type AS type, r.product_related_id AS product_id, p.product_name, p.product_code, r.product_related_ordering AS ordering, r.product_related_quantity AS quantity
			 FROM #__hikashop_product_related r LEFT JOIN #__hikashop_product p ON p.product_id = r.product_related_id
			 WHERE r.product_id = ' . $id . ' ORDER BY r.product_related_type, r.product_related_ordering'
		)->loadAssocList() ?: [];

		$files = $db->setQuery(
			"SELECT file_id, file_name, file_description, file_path, file_type, file_ordering, file_free_download, file_limit
			 FROM #__hikashop_file WHERE file_ref_id = " . $id . " AND file_type IN ('product','file') ORDER BY file_type, file_ordering"
		)->loadAssocList() ?: [];

		$chars = $db->setQuery(
			'SELECT c.characteristic_id, c.characteristic_parent_id, c.characteristic_value, v.ordering FROM #__hikashop_variant v
			 JOIN #__hikashop_characteristic c ON c.characteristic_id = v.variant_characteristic_id WHERE v.variant_product_id = ' . $id . ' ORDER BY v.ordering'
		)->loadAssocList() ?: [];

		$out = [
			'product'         => $row,
			'prices'          => $prices,
			'categories'      => $cats,
			'related'         => $related,
			'files'           => $files,
			'characteristics' => $row['product_type'] === 'variant'
				? ['values' => $chars]
				: ['attached' => array_values(array_filter($chars, static fn ($c) => (int) $c['characteristic_parent_id'] === 0)),
					'default_values' => array_values(array_filter($chars, static fn ($c) => (int) $c['characteristic_parent_id'] > 0))],
		];

		if ($withVariants && $row['product_type'] !== 'variant') {
			$variants = $db->setQuery(
				"SELECT product_id, product_code, product_name, product_published, product_quantity, product_sort_price
				 FROM #__hikashop_product WHERE product_parent_id = " . $id . " AND product_type = 'variant' ORDER BY product_id",
				0,
				200
			)->loadAssocList() ?: [];

			foreach ($variants as &$v) {
				$v['values'] = $db->setQuery(
					'SELECT c.characteristic_parent_id AS characteristic_id, c.characteristic_id AS value_id, c.characteristic_value AS value
					 FROM #__hikashop_variant x JOIN #__hikashop_characteristic c ON c.characteristic_id = x.variant_characteristic_id
					 WHERE x.variant_product_id = ' . (int) $v['product_id'] . ' AND c.characteristic_parent_id > 0'
				)->loadAssocList() ?: [];
			}

			unset($v);
			$out['variants'] = $variants;
		}

		return $out;
	}

	/** A product id must exist (any type unless $types given). */
	protected function hkRequireProduct(int $id, array $types = []): array
	{
		$row = $this->hkProductRow($id);

		if ($row === null) {
			throw new \InvalidArgumentException('No HikaShop product with product_id ' . $id . '.');
		}

		if ($types !== [] && !\in_array($row['product_type'], $types, true)) {
			throw new \InvalidArgumentException('Product ' . $id . ' is a ' . $row['product_type'] . ' product; this needs ' . implode(' or ', $types) . '.');
		}

		return $row;
	}
}
