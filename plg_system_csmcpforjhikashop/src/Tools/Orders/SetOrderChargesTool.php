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

/**
 * The order screen's "Coupon / discount" and "Shipping / payment method" edit
 * boxes (controllers/order.php savediscount / savechangeplugin → class.order
 * save(), which recalculates the total and refuses orders in a locked status).
 */
final class SetOrderChargesTool extends AbstractTool
{
	use HikashopBootTrait;
	use OrdersTrait;

	private const AMOUNTS = ['order_discount_price', 'order_discount_tax', 'order_shipping_price', 'order_shipping_tax', 'order_payment_price', 'order_payment_tax'];

	public function getName(): string { return 'set_hikashop_order_charges'; }

	public function getDescription(): string
	{
		return 'Change a HikaShop order\'s coupon / discount, shipping method and fee, or payment method and fee, as the order screen\'s '
			. '"edit" boxes do: discount_code, discount_price, discount_tax, shipping_id (a shipping method id), shipping_price, shipping_tax, '
			. 'payment_id (a payment method id), payment_price, payment_tax. Amounts are in the order\'s currency, discount_price as a positive '
			. 'amount taken off. HikaShop recalculates the order total and refuses orders in a locked status. A history entry is written; the '
			. 'customer is not e-mailed.';
	}

	public function getInputSchema(): array
	{
		$num = static fn (string $d) => ['type' => 'number', 'description' => $d];

		return [
			'type'       => 'object',
			'properties' => [
				'id'             => ['type' => 'integer', 'description' => 'The order_id (or give order_number).'],
				'order_number'   => ['type' => 'string'],
				'discount_code'  => ['type' => 'string', 'description' => 'Coupon code shown on the order ("" to clear).'],
				'discount_price' => $num('Discount amount (positive, taken off the total).'),
				'discount_tax'   => $num('Tax part of the discount.'),
				'shipping_id'    => ['type' => 'integer', 'description' => 'A shipping method id (list_hikashop_shipping_methods); 0 for none.'],
				'shipping_price' => $num('Shipping fee.'),
				'shipping_tax'   => $num('Tax part of the shipping fee.'),
				'payment_id'     => ['type' => 'integer', 'description' => 'A payment method id (list_hikashop_payment_methods); 0 for none.'],
				'payment_price'  => $num('Payment fee.'),
				'payment_tax'    => $num('Tax part of the payment fee.'),
				'reason'         => ['type' => 'string', 'description' => 'History note (default: who changed it).'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'order', 'manage', function () use ($arguments, $actor): array {
			$id     = $this->hkOrderId($arguments);
			$before = $this->hkOrderRow($id);
			$order  = (object) ['order_id' => $id];
			$given  = [];

			foreach (['discount', 'shipping', 'payment'] as $part) {
				foreach (['price', 'tax'] as $what) {
					$arg = $part . '_' . $what;

					if (\array_key_exists($arg, $arguments)) {
						if (!is_numeric($arguments[$arg])) {
							return ['ok' => false, 'error' => $arg . ' must be a number. Nothing was saved.'];
						}

						$order->{'order_' . $arg} = (float) $arguments[$arg];
						$given[] = 'order_' . $arg;
					}
				}
			}

			if (\array_key_exists('discount_code', $arguments)) {
				$order->order_discount_code = $this->hkPlainText((string) $arguments['discount_code']);
				$given[] = 'order_discount_code';
			}

			foreach (['shipping', 'payment'] as $part) {
				if (!\array_key_exists($part . '_id', $arguments)) {
					continue;
				}

				$mid = (int) $arguments[$part . '_id'];

				if ($mid === 0) {
					$order->{'order_' . $part . '_id'}     = 0;
					$order->{'order_' . $part . '_method'} = '';
				} else {
					$type = $this->db->setQuery('SELECT ' . $part . '_type FROM #__hikashop_' . $part . ' WHERE ' . $part . '_id = ' . $mid)->loadResult();

					if ($type === null) {
						return ['ok' => false, 'error' => $part . '_id ' . $mid . ' is not a HikaShop ' . $part . ' method. Nothing was saved.'];
					}

					$order->{'order_' . $part . '_id'}     = $mid;
					$order->{'order_' . $part . '_method'} = (string) $type;
				}

				array_push($given, 'order_' . $part . '_id', 'order_' . $part . '_method');
			}

			if ($given === []) {
				return ['ok' => false, 'error' => 'Give at least one of discount_code, discount_price, discount_tax, shipping_id, shipping_price, shipping_tax, payment_id, payment_price, payment_tax. Nothing was saved.'];
			}

			$order->history = (object) [
				'history_reason'   => (string) $this->hkCleanValue('history', 'history_reason', (string) $this->hkFilterText((string) ($arguments['reason'] ?? ('Charges changed by MCP for HikaShop (' . $actor->username . ')')))),
				'history_notified' => 0,
				'history_type'     => 'modification',
			];

			$ok = $this->hkClass('order')->save($order);

			if (!$ok) {
				return ['ok' => false, 'error' => 'HikaShop refused the change (a locked order status, or see hikashop_messages). Nothing was saved.'];
			}

			$after = $this->hkOrderRow($id);
			$diff  = [];

			foreach (array_unique(array_merge($given, ['order_full_price'])) as $c) {
				$diff[$c] = ['before' => $before[$c] ?? null, 'after' => $after[$c] ?? null];
			}

			return ['ok' => true, 'order_id' => $id, 'changed' => $diff];
		});
	}
}
