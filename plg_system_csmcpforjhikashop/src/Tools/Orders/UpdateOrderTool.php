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

/** Change an order's addresses, customer or custom fields through class.order save(). */
final class UpdateOrderTool extends AbstractTool
{
	use HikashopBootTrait;
	use OrdersTrait;

	private const ALLOWED = ['order_billing_address_id', 'order_shipping_address_id', 'order_user_id'];

	public function getName(): string { return 'update_hikashop_order'; }

	public function getDescription(): string
	{
		return 'Change a HikaShop order through HikaShop\'s own order save: its billing or shipping address (an address_id), the customer '
			. '(order_user_id, a HikaShop user_id), or its custom fields (tracking number and the like; see get_hikashop_order → custom_fields). '
			. 'Totals, prices, payment and status are not changed here (status: set_hikashop_order_status). HikaShop refuses changes to '
			. 'orders in a locked status. A history entry is written.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'id'           => ['type' => 'integer'],
				'order_number' => ['type' => 'string'],
				'data'         => ['type' => 'object', 'additionalProperties' => true],
				'reason'       => ['type' => 'string'],
			],
			'required' => ['data'],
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
			$data   = (array) ($arguments['data'] ?? []);
			$cols   = $this->hkColumns('order');

			if ($data === []) {
				return ['ok' => false, 'error' => 'data is empty. Nothing was saved.'];
			}

			$order = (object) ['order_id' => $id];

			foreach ($data as $col => $val) {
				if (!isset($cols[$col])) {
					return ['ok' => false, 'error' => '"' . $col . '" is not a column of #__hikashop_order. Nothing was saved.'];
				}

				if (\in_array($col, self::$hkOrderCore, true) && !\in_array($col, self::ALLOWED, true)) {
					return ['ok' => false, 'error' => $col . ' is not changed by this tool (totals, payment and status follow HikaShop\'s own flows). Nothing was saved.'];
				}

				try {
					$order->$col = \is_array($val) || \is_object($val) ? $this->hkCleanList('order', (string) $col, (array) $val) : $this->hkCleanValue('order', (string) $col, $val);
				} catch (\InvalidArgumentException $ex) {
					return ['ok' => false, 'error' => $ex->getMessage() . ' Nothing was saved.'];
				}
			}

			$userId = (int) ($order->order_user_id ?? $before['order_user_id']);

			if (isset($order->order_user_id) && !$this->db->setQuery('SELECT COUNT(*) FROM #__hikashop_user WHERE user_id = ' . $userId)->loadResult()) {
				return ['ok' => false, 'error' => 'order_user_id ' . $userId . ' is not a HikaShop customer. Nothing was saved.'];
			}

			foreach (['order_billing_address_id', 'order_shipping_address_id'] as $a) {
				if (isset($order->$a) && (int) $order->$a > 0) {
					$owner = $this->db->setQuery('SELECT address_user_id FROM #__hikashop_address WHERE address_id = ' . (int) $order->$a)->loadResult();

					if ($owner === null) {
						return ['ok' => false, 'error' => $a . ': no address ' . (int) $order->$a . '. Nothing was saved.'];
					}

					if ((int) $owner !== $userId) {
						return ['ok' => false, 'error' => $a . ': address ' . (int) $order->$a . ' belongs to another customer. Nothing was saved.'];
					}
				}
			}

			$order->history = (object) [
				'history_reason'   => (string) $this->hkCleanValue('history', 'history_reason', (string) $this->hkFilterText((string) ($arguments['reason'] ?? ('Order changed by MCP for HikaShop (' . $actor->username . ')')))),
				'history_notified' => 0,
				'history_type'     => 'modification',
			];

			$ok    = $this->hkClass('order')->save($order);
			$after = $this->hkOrderRow($id);
			$diff  = [];

			foreach (array_keys($data) as $c) {
				$diff[$c] = ['before' => $before[$c] ?? null, 'after' => $after[$c] ?? null];
			}

			return ['ok' => (bool) $ok, 'order_id' => $id, 'changed' => $diff];
		});
	}
}
