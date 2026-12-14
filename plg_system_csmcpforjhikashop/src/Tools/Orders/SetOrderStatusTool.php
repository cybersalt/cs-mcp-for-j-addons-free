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

/** Change an order's status through class.order save() (history, stock, mails, plugins as in HikaShop). */
final class SetOrderStatusTool extends AbstractTool
{
	use HikashopBootTrait;
	use OrdersTrait;

	public function getName(): string { return 'set_hikashop_order_status'; }

	public function getDescription(): string
	{
		return 'Change a HikaShop order\'s status (e.g. confirmed, shipped, cancelled, refunded) through HikaShop\'s own order save, as the '
			. 'order screen does: a history entry is written, HikaShop and its plugins react (stock, invoice number, download access, '
			. 'affiliate, payment capture plugins…). notify: true sends HikaShop\'s order status mail to the customer (default false). '
			. 'reason is shown in the history; comment goes in the history and, when notifying, into the mail. '
			. 'HikaShop refuses changes it locks (Configuration → locked statuses).';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'id'           => ['type' => 'integer'],
				'order_number' => ['type' => 'string'],
				'status'       => ['type' => 'string', 'description' => 'orderstatus_namekey (see list_hikashop_order_statuses).'],
				'notify'       => ['type' => 'boolean', 'description' => 'E-mail the customer. Default false.'],
				'reason'       => ['type' => 'string'],
				'comment'      => ['type' => 'string'],
			],
			'required' => ['status'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'order', 'manage', function () use ($arguments, $actor): array {
			$id     = $this->hkOrderId($arguments);
			$status = (string) $arguments['status'];
			$before = $this->hkOrderRow($id);

			if (!$this->hkStatusExists($status)) {
				return ['ok' => false, 'error' => '"' . $status . '" is not a HikaShop order status. See list_hikashop_order_statuses. Nothing was changed.'];
			}

			if ($before['order_status'] === $status) {
				return ['ok' => true, 'unchanged' => true, 'order_id' => $id, 'status' => $status];
			}

			$order               = new \stdClass();
			$order->order_id     = $id;
			$order->order_status = $status;
			$order->history      = new \stdClass();
			$order->history->history_reason   = (string) $this->hkCleanValue('history', 'history_reason', (string) $this->hkFilterText((string) ($arguments['reason'] ?? ('Status changed by MCP for HikaShop (' . $actor->username . ')'))));
			$order->history->history_notified = !empty($arguments['notify']) ? 1 : 0;
			$order->history->history_type     = 'modification';

			if (!empty($arguments['comment'])) {
				// Shown in the order history and put in the customer's e-mail.
				$comment = (string) $this->hkCleanValue('history', 'history_data', (string) $this->hkFilterText((string) $arguments['comment']));
				$order->history->history_data = $comment;
				$order->order_status_notification_comment = $comment;
			}

			$class = $this->hkClass('order');
			$ok    = $class->save($order);
			$after = $this->hkOrderRow($id);

			return [
				'ok'        => (bool) $ok && $after['order_status'] === $status,
				'order_id'  => $id,
				'order_number' => $after['order_number'],
				'before'    => $before['order_status'],
				'after'     => $after['order_status'],
				'notified'  => !empty($arguments['notify']),
				'mail_sent' => !empty($arguments['notify']) && isset($class->mail_success) ? (bool) $class->mail_success : null,
				'invoice_number' => $after['order_invoice_number'],
			];
		});
	}
}
