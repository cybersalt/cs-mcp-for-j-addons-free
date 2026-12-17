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
 * The order history's "remove the data" button (controllers/order.php
 * remove_history_data): empties history_data, where HikaShop keeps what a payment
 * service sent back, through class.history save().
 */
final class ClearOrderHistoryDataTool extends AbstractTool
{
	use HikashopBootTrait;
	use OrdersTrait;

	public function getName(): string { return 'clear_hikashop_order_history_data'; }

	public function getDescription(): string
	{
		return 'Empty the stored data of HikaShop order history entries (history_data: what a payment service sent back, which can hold '
			. 'personal or card-related details), as the order history\'s remove button does. The entries themselves stay. Give history_ids, '
			. 'or an order (id / order_number) to clear every entry of that order. There is no undo: needs confirm: true.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'history_ids'  => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'History entries (get_hikashop_order → history), at most 200.'],
				'id'           => ['type' => 'integer', 'description' => 'Or: every entry of this order_id.'],
				'order_number' => ['type' => 'string'],
				'confirm'      => ['type' => 'boolean', 'description' => 'Needed: the data is gone for good.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (empty($arguments['confirm'])) {
			throw new \InvalidArgumentException('What payment services sent back is the record to look at after a dispute, and clearing it cannot be undone: send confirm: true.');
		}

		return $this->hkExec($actor, 'order', 'manage', function () use ($arguments): array {
			if (!empty($arguments['history_ids'])) {
				$ids = $this->hkIds($arguments, 'history_ids', 200);
			} else {
				$orderId = $this->hkOrderId($arguments);
				$ids     = array_map('intval', $this->db->setQuery('SELECT history_id FROM #__hikashop_history WHERE history_order_id = ' . $orderId)->loadColumn() ?: []);
			}

			if ($ids === []) {
				return ['ok' => false, 'error' => 'That order has no history entries. Nothing was changed.'];
			}

			$found = array_map('intval', $this->db->setQuery("SELECT history_id FROM #__hikashop_history WHERE history_data <> '' AND history_id IN (" . implode(',', $ids) . ')')->loadColumn() ?: []);
			$class = $this->hkClass('history');

			foreach ($found as $hid) {
				$entry = (object) ['history_id' => $hid, 'history_data' => ''];
				$class->save($entry);
			}

			return ['ok' => true, 'cleared' => $found, 'already_empty_or_missing' => array_values(array_diff($ids, $found))];
		});
	}
}
