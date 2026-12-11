<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Shared by the order tools. */
trait OrdersTrait
{
	/** Core order columns; anything else on #__hikashop_order is a custom field. */
	private static array $hkOrderCore = [
		'order_id', 'order_billing_address_id', 'order_shipping_address_id', 'order_user_id', 'order_parent_id', 'order_status', 'order_type',
		'order_number', 'order_created', 'order_modified', 'order_invoice_id', 'order_invoice_number', 'order_invoice_created', 'order_currency_id',
		'order_currency_info', 'order_full_price', 'order_tax_info', 'order_discount_code', 'order_discount_price', 'order_discount_tax', 'order_payment_id',
		'order_payment_method', 'order_payment_price', 'order_payment_tax', 'order_payment_params', 'order_shipping_id', 'order_shipping_method',
		'order_shipping_price', 'order_shipping_tax', 'order_shipping_params', 'order_partner_id', 'order_partner_price', 'order_partner_paid',
		'order_partner_currency_id', 'order_ip', 'order_site_id', 'order_lang', 'order_token', 'order_weight', 'order_weight_unit', 'order_volume',
		'order_dimension_unit', 'order_shipped', 'order_delivered',
	];

	protected function hkOrderRow(int $id): ?array
	{
		$row = $this->db->setQuery('SELECT * FROM #__hikashop_order WHERE order_id = ' . $id)->loadAssoc();

		return $row ?: null;
	}

	/** An order id from id or order_number. */
	protected function hkOrderId(array $a): int
	{
		$id = (int) ($a['id'] ?? 0);

		if ($id <= 0 && !empty($a['order_number'])) {
			$id = (int) $this->db->setQuery('SELECT order_id FROM #__hikashop_order WHERE order_number = ' . $this->db->quote((string) $a['order_number']))->loadResult();
		}

		if ($id <= 0 || $this->hkOrderRow($id) === null) {
			throw new \InvalidArgumentException('Give id or order_number of an existing HikaShop order.');
		}

		return $id;
	}

	/**
	 * Order lines for products, priced the way HikaShop's order screen does
	 * (controllers/order.php product_add(): class.currency getPrices() for the
	 * order's currency, the shop zone and the customer, then pricesSelection()
	 * for the quantity). $items: [{product_id, quantity}]. Inside hkRun().
	 */
	protected function hkOrderLines(array $items, int $orderId, int $currencyId, int $userId): array
	{
		$qty = [];

		foreach ($items as $i => $it) {
			$pid = (int) ($it['product_id'] ?? 0);
			$q   = (int) ($it['quantity'] ?? 1);

			if ($pid <= 0 || $q <= 0) {
				throw new \InvalidArgumentException('products[' . $i . ']: product_id and a quantity of 1 or more are needed.');
			}

			$qty[$pid] = ($qty[$pid] ?? 0) + $q;
		}

		if ($qty === []) {
			throw new \InvalidArgumentException('products: list at least one product.');
		}

		$ids  = array_keys($qty);
		$rows = $this->db->setQuery("SELECT * FROM #__hikashop_product WHERE product_type IN ('main','variant') AND product_id IN (" . implode(',', $ids) . ')')->loadObjectList('product_id') ?: [];

		$missing = array_values(array_diff($ids, array_map('intval', array_keys($rows))));

		if ($missing !== []) {
			throw new \InvalidArgumentException('products: no product with id ' . implode(', ', $missing) . ' (trashed products cannot be ordered).');
		}

		$config        = hikashop_config();
		$currencyClass = $this->hkClass('currency');
		$list          = array_values($rows);
		$currencyClass->getPrices($list, $ids, $currencyId, (int) $config->get('main_currency', 1), hikashop_getZone(null), (int) $config->get('discount_before_tax', 0), $userId);

		$lines = [];

		foreach ($list as $row) {
			$o                               = new \stdClass();
			$o->order_product_name           = $row->product_name;
			$o->order_product_code           = $row->product_code;
			$o->order_product_weight         = $row->product_weight;
			$o->order_product_weight_unit    = $row->product_weight_unit;
			$o->order_product_width          = $row->product_width;
			$o->order_product_height         = $row->product_height;
			$o->order_product_length         = $row->product_length;
			$o->order_product_dimension_unit = $row->product_dimension_unit;
			$o->order_product_quantity       = $qty[(int) $row->product_id];
			$o->product_id                   = (int) $row->product_id;
			$o->order_id                     = $orderId;
			$o->order_product_price          = 0;
			$o->order_product_tax            = 0;

			if (!empty($row->prices)) {
				$currencyClass->pricesSelection($row->prices, $o->order_product_quantity);

				foreach ($row->prices as $price) {
					$o->order_product_price    = $price->price_value;
					$o->order_product_tax      = ($price->price_value_with_tax ?? $price->price_value) - $price->price_value;
					$o->order_product_tax_info = $price->taxes ?? [];
				}
			}

			$lines[] = $o;
		}

		return $lines;
	}

	protected function hkStatusExists(string $status): bool
	{
		return (bool) $this->db->setQuery('SELECT COUNT(*) FROM #__hikashop_orderstatus WHERE orderstatus_namekey = ' . $this->db->quote($status))->loadResult();
	}

	/** One order with lines, addresses, history and customer, secrets masked. */
	protected function hkOrderFull(int $id, User $actor): ?array
	{
		$db    = $this->db;
		$order = $this->hkOrderRow($id);

		if ($order === null) {
			return null;
		}

		foreach (['order_payment_params', 'order_shipping_params', 'order_currency_info', 'order_tax_info'] as $p) {
			if (isset($order[$p])) {
				$order[$p] = $this->hkMaskParams($this->hkDecodeParams($order[$p]));
			}
		}

		if (!empty($order['order_token'])) {
			$order['order_token'] = $this->hkMask($order['order_token']);
		}

		foreach (['order_created', 'order_modified', 'order_invoice_created', 'order_shipped', 'order_delivered'] as $t) {
			$order[$t . '_date'] = $this->hkDate($order[$t] ?? 0);
		}

		$order['currency_code'] = $db->setQuery('SELECT currency_code FROM #__hikashop_currency WHERE currency_id = ' . (int) $order['order_currency_id'])->loadResult();

		$lines = $db->setQuery('SELECT * FROM #__hikashop_order_product WHERE order_id = ' . $id . ' ORDER BY order_product_id')->loadAssocList() ?: [];

		foreach ($lines as &$l) {
			foreach (['order_product_tax_info', 'order_product_options', 'order_product_params', 'order_product_shipping_params', 'order_product_discount_info'] as $p) {
				if (isset($l[$p])) {
					$l[$p] = $this->hkMaskParams($this->hkDecodeParams($l[$p]));
				}
			}
		}

		unset($l);

		$addr = [];

		foreach (['billing' => 'order_billing_address_id', 'shipping' => 'order_shipping_address_id'] as $k => $col) {
			$addr[$k] = (int) $order[$col] > 0 ? ($db->setQuery('SELECT * FROM #__hikashop_address WHERE address_id = ' . (int) $order[$col])->loadAssoc() ?: null) : null;
		}

		$history = $db->setQuery('SELECT history_id, history_created, history_new_status, history_reason, history_notified, history_amount, history_payment_method, history_type, history_data, history_user_id FROM #__hikashop_history WHERE history_order_id = ' . $id . ' ORDER BY history_created, history_id')->loadAssocList() ?: [];

		foreach ($history as &$h) {
			$h['history_created'] = $this->hkDate($h['history_created']);
		}

		unset($h);

		$customer = $db->setQuery(
			'SELECT hu.user_id, hu.user_cms_id, hu.user_email, u.name, u.username FROM #__hikashop_user hu LEFT JOIN #__users u ON u.id = hu.user_cms_id WHERE hu.user_id = ' . (int) $order['order_user_id']
		)->loadAssoc() ?: null;

		return [
			'order'      => $order,
			'products'   => $lines,
			'addresses'  => $addr,
			'customer'   => $customer,
			'history'    => $history,
			'custom_fields' => array_values(array_diff(array_keys($order), self::$hkOrderCore, array_map(static fn ($k) => $k, array_filter(array_keys($order), static fn ($k) => str_ends_with((string) $k, '_date') || $k === 'currency_code')))),
		];
	}
}
