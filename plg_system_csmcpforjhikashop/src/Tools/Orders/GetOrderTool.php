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

/** Everything about one HikaShop order. */
final class GetOrderTool extends AbstractTool
{
	use HikashopBootTrait;
	use OrdersTrait;

	public function getName(): string { return 'get_hikashop_order'; }

	public function getDescription(): string
	{
		return 'Everything about one HikaShop order, by id or order_number: totals, taxes, discount, payment and shipping, every product line '
			. '(price, tax, options), billing and shipping addresses, the customer, the full status history, and its custom fields. '
			. 'Payment / shipping settings and the order token are masked.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'order_number' => ['type' => 'string']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'order', 'view', function () use ($arguments, $actor): array {
			return $this->hkOrderFull($this->hkOrderId($arguments), $actor) ?? ['ok' => false, 'error' => 'Order not found.'];
		});
	}
}
