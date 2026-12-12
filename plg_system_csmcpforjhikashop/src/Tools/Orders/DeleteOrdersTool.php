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

/** Delete orders through class.order delete(). */
final class DeleteOrdersTool extends AbstractTool
{
	use HikashopBootTrait;
	use OrdersTrait;

	public function getName(): string { return 'delete_hikashop_orders'; }

	public function getDescription(): string
	{
		return 'Permanently delete HikaShop orders through HikaShop\'s own delete (its plugins run; the lines and history go too). '
			. 'There is no undo, and accounting usually needs orders kept: cancelling with set_hikashop_order_status is the normal way. '
			. 'Needs confirm: true and Joomla\'s Delete permission (core.delete) on HikaShop.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'At most 50.'], 'confirm' => ['type' => 'boolean']],
			'required' => ['ids', 'confirm'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'order', 'delete', function () use ($arguments, $actor): array {
			// Orders are accounting records: on top of HikaShop's checks, Joomla's Delete permission.
			if (!$actor->authorise('core.delete', 'com_hikashop')) {
				return ['ok' => false, 'error' => 'Deleting orders needs Joomla\'s Delete permission (core.delete) on HikaShop. Nothing was deleted.'];
			}

			if (empty($arguments['confirm'])) {
				return ['ok' => false, 'error' => 'Deleting orders cannot be undone. Pass confirm: true. Nothing was deleted.'];
			}

			$ids   = $this->hkIds($arguments, 'ids', 50);
			$found = array_map('intval', $this->db->setQuery('SELECT order_id FROM #__hikashop_order WHERE order_id IN (' . implode(',', $ids) . ')')->loadColumn() ?: []);

			if ($found === []) {
				return ['ok' => false, 'error' => 'None of those orders exist. Nothing was deleted.'];
			}

			$copy = $found;
			$this->hkClass('order')->delete($copy);
			$left = array_map('intval', $this->db->setQuery('SELECT order_id FROM #__hikashop_order WHERE order_id IN (' . implode(',', $found) . ')')->loadColumn() ?: []);

			return ['ok' => $left === [], 'deleted' => array_values(array_diff($found, $left)), 'not_deleted' => $left, 'missing' => array_values(array_diff($ids, $found))];
		});
	}
}
