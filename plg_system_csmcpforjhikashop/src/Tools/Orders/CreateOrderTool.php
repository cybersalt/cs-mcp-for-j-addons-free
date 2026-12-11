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

/** Create an order from the administrator side, like HikaShop's Orders → New (neworder + product_add). */
final class CreateOrderTool extends AbstractTool
{
	use HikashopBootTrait;
	use OrdersTrait;

	public function getName(): string { return 'create_hikashop_order'; }

	public function getDescription(): string
	{
		return 'Create a HikaShop order for a customer, as HikaShop\'s Orders → New does (a phone or manual order): the customer '
			. '(HikaShop user_id), billing / shipping address ids of that customer, currency, and products with quantities, priced by '
			. 'HikaShop for that customer and currency (taxes included as HikaShop computes them). It starts in HikaShop\'s "order created" '
			. 'status and no mail is sent; then use set_hikashop_order_status. Stock moves as HikaShop moves it for order lines.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'user_id'             => ['type' => 'integer', 'description' => 'HikaShop user_id of the customer.'],
				'billing_address_id'  => ['type' => 'integer'],
				'shipping_address_id' => ['type' => 'integer'],
				'currency'            => ['type' => 'string', 'description' => 'Currency code or id; default the main currency.'],
				'products'            => [
					'type'  => 'array',
					'items' => ['type' => 'object', 'properties' => ['product_id' => ['type' => 'integer'], 'quantity' => ['type' => 'integer']], 'required' => ['product_id']],
				],
			],
			'required' => ['user_id', 'products'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'order', 'manage', function () use ($arguments, $actor): array {
			$db  = $this->db;
			$uid = (int) $arguments['user_id'];

			if (!$db->setQuery('SELECT COUNT(*) FROM #__hikashop_user WHERE user_id = ' . $uid)->loadResult()) {
				return ['ok' => false, 'error' => 'user_id ' . $uid . ' is not a HikaShop customer. Nothing was created.'];
			}

			foreach (['billing_address_id', 'shipping_address_id'] as $a) {
				if (!empty($arguments[$a])) {
					$owner = $db->setQuery('SELECT address_user_id FROM #__hikashop_address WHERE address_id = ' . (int) $arguments[$a])->loadResult();

					if ((int) $owner !== $uid) {
						return ['ok' => false, 'error' => $a . ' ' . (int) $arguments[$a] . ' is not an address of this customer. Nothing was created.'];
					}
				}
			}

			$cur = $arguments['currency'] ?? (int) hikashop_config()->get('main_currency', 1);

			if (!is_numeric($cur)) {
				$cur = (int) $db->setQuery('SELECT currency_id FROM #__hikashop_currency WHERE currency_code = ' . $db->quote(strtoupper((string) $cur)))->loadResult();
			}

			if (!(int) $cur || !$db->setQuery('SELECT COUNT(*) FROM #__hikashop_currency WHERE currency_id = ' . (int) $cur)->loadResult()) {
				return ['ok' => false, 'error' => 'Unknown currency. Nothing was created.'];
			}

			// Price the lines before anything is written, so a bad product list writes nothing.
			$lines = $this->hkOrderLines((array) $arguments['products'], 0, (int) $cur, $uid);

			$orderClass = $this->hkClass('order');
			$orderClass->sendEmailAfterOrderCreation = false;

			$order = (object) [
				'order_user_id'             => $uid,
				'order_currency_id'         => (int) $cur,
				'order_billing_address_id'  => (int) ($arguments['billing_address_id'] ?? 0),
				'order_shipping_address_id' => (int) ($arguments['shipping_address_id'] ?? 0),
			];

			$id = (int) $orderClass->save($order);

			if ($id <= 0) {
				return ['ok' => false, 'error' => 'HikaShop refused to create the order. See hikashop_messages.'];
			}

			foreach ($lines as $l) {
				$l->order_id = $id;
			}

			$data          = (object) ['order_id' => $id, 'product' => $lines];
			$data->history = (object) ['history_reason' => 'Order created by MCP for HikaShop (' . $actor->username . ')', 'history_notified' => 0, 'history_type' => 'modification'];
			$orderClass->recalculateFullPrice($data);
			$orderClass->save($data);

			return ['ok' => true, 'created' => true] + ($this->hkOrderFull($id, $actor) ?? ['order_id' => $id]);
		});
	}
}
