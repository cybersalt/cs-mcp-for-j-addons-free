<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Customers;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Delete HikaShop customer records with class.user delete() (Customers → Delete). */
final class DeleteCustomersTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'delete_hikashop_customers'; }

	public function getDescription(): string
	{
		return 'Delete HikaShop customer records through HikaShop\'s own delete (Customers → Delete; their addresses go too, HikaShop\'s plugins run). '
			. 'The Joomla accounts are NOT deleted. A customer who has orders is refused unless allow_with_orders: true (the orders then point at a '
			. 'missing customer). There is no undo. Needs confirm: true and Joomla\'s Delete permission (core.delete) on HikaShop.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'ids'               => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'HikaShop user_id values (at most 50).'],
				'allow_with_orders' => ['type' => 'boolean'],
				'confirm'           => ['type' => 'boolean'],
			],
			'required' => ['ids', 'confirm'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'user', 'delete', function () use ($arguments, $actor): array {
			if (!$actor->authorise('core.delete', 'com_hikashop')) {
				return ['ok' => false, 'error' => 'Deleting customers needs Joomla\'s Delete permission (core.delete) on HikaShop. Nothing was deleted.'];
			}

			if (empty($arguments['confirm'])) {
				return ['ok' => false, 'error' => 'Deleting customers cannot be undone. Pass confirm: true. Nothing was deleted.'];
			}

			$db    = $this->db;
			$ids   = $this->hkIds($arguments, 'ids', 50);
			$found = array_map('intval', $db->setQuery('SELECT user_id FROM #__hikashop_user WHERE user_id IN (' . implode(',', $ids) . ')')->loadColumn() ?: []);

			if ($found === []) {
				return ['ok' => false, 'error' => 'None of those customers exist. Nothing was deleted.'];
			}

			$withOrders = array_map('intval', $db->setQuery('SELECT DISTINCT order_user_id FROM #__hikashop_order WHERE order_user_id IN (' . implode(',', $found) . ')')->loadColumn() ?: []);

			if ($withOrders !== [] && empty($arguments['allow_with_orders'])) {
				return ['ok' => false, 'error' => 'Customers ' . implode(', ', $withOrders) . ' have orders. Pass allow_with_orders: true to delete them anyway. Nothing was deleted.'];
			}

			// class.user delete() deletes every published address of the customer one by
			// one, passing the default on to the next each time, and the last one inserts
			// an empty row (see hkAddressDropLastDefault()). All of them go, so clear the flag.
			$db->setQuery('UPDATE #__hikashop_address SET address_default = 0 WHERE address_user_id IN (' . implode(',', $found) . ') AND address_published = 1')->execute();

			$copy = $found;
			$this->hkClass('user')->delete($copy);
			$left = array_map('intval', $db->setQuery('SELECT user_id FROM #__hikashop_user WHERE user_id IN (' . implode(',', $found) . ')')->loadColumn() ?: []);

			return ['ok' => $left === [], 'deleted' => array_values(array_diff($found, $left)), 'not_deleted' => $left, 'missing' => array_values(array_diff($ids, $found))];
		});
	}
}
