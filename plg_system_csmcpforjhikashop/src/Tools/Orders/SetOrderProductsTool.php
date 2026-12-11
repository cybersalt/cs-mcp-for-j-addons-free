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

/** Add, change or remove order lines the way HikaShop's order screen does (class.order_product update() + recalculateFullPrice()). */
final class SetOrderProductsTool extends AbstractTool
{
	use HikashopBootTrait;
	use OrdersTrait;

	public function getName(): string { return 'set_hikashop_order_products'; }

	public function getDescription(): string
	{
		return 'Edit the product lines of a HikaShop order as its order screen does: add products (priced by HikaShop for the order\'s '
			. 'customer and currency), change a line\'s quantity or unit price, or remove a line (quantity 0). HikaShop moves stock and '
			. 'recalculates the order total. HikaShop refuses this on orders in a locked status. A history entry is written; nobody is mailed.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'id'           => ['type' => 'integer'],
				'order_number' => ['type' => 'string'],
				'add'          => [
					'type'  => 'array',
					'items' => ['type' => 'object', 'properties' => ['product_id' => ['type' => 'integer'], 'quantity' => ['type' => 'integer']], 'required' => ['product_id']],
				],
				'change' => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'order_product_id' => ['type' => 'integer'],
							'quantity'         => ['type' => 'integer', 'description' => '0 removes the line.'],
							'price'            => ['type' => 'number', 'description' => 'New unit price without tax.'],
						],
						'required' => ['order_product_id'],
					],
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'order', 'manage', function () use ($arguments, $actor): array {
			$id    = $this->hkOrderId($arguments);
			$order = $this->hkOrderRow($id);
			$lines = [];

			if (empty($arguments['add']) && empty($arguments['change'])) {
				return ['ok' => false, 'error' => 'Give add and / or change. Nothing was changed.'];
			}

			$locked = array_filter(array_map('trim', explode(',', (string) hikashop_config()->get('order_locked_statuses', ''))));

			if (\in_array($order['order_status'], $locked, true)) {
				return ['ok' => false, 'error' => 'The order is in status "' . $order['order_status'] . '", which HikaShop locks (Configuration → locked statuses). Nothing was changed.'];
			}

			if (!empty($arguments['add'])) {
				$lines = $this->hkOrderLines((array) $arguments['add'], $id, (int) $order['order_currency_id'], (int) $order['order_user_id']);
			}

			foreach ((array) ($arguments['change'] ?? []) as $i => $c) {
				$opid = (int) ($c['order_product_id'] ?? 0);
				$row  = $this->db->setQuery('SELECT * FROM #__hikashop_order_product WHERE order_product_id = ' . $opid . ' AND order_id = ' . $id)->loadObject();

				if (!$row) {
					return ['ok' => false, 'error' => 'change[' . $i . ']: line ' . $opid . ' is not on this order. Nothing was changed.'];
				}

				$l                         = (object) ['order_product_id' => $opid, 'order_id' => $id, 'product_id' => (int) $row->product_id];
				$l->order_product_quantity = isset($c['quantity']) ? max(0, (int) $c['quantity']) : (int) $row->order_product_quantity;
				$l->order_product_price    = isset($c['price']) ? (float) $c['price'] : $row->order_product_price;
				$l->order_product_tax      = $row->order_product_tax;
				$lines[]                   = $l;
			}

			$data          = (object) ['order_id' => $id, 'product' => $lines];
			$data->history = (object) ['history_reason' => 'Order lines changed by MCP for HikaShop (' . $actor->username . ')', 'history_notified' => 0, 'history_type' => 'modification'];

			$orderClass = $this->hkClass('order');
			$orderClass->recalculateFullPrice($data);
			$ok = $orderClass->save($data);

			$after = $this->hkOrderFull($id, $actor);

			return ['ok' => (bool) $ok, 'total_before' => $order['order_full_price'], 'total_after' => $after['order']['order_full_price'] ?? null, 'products' => $after['products'] ?? []];
		});
	}
}
