<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Withdrawals;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** The withdrawal screen's "Return to stock" button (controllers/withdrawal.php returnstock → class.withdrawal returnStock()). */
final class ReturnWithdrawalStockTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'return_hikashop_withdrawal_stock'; }

	public function getDescription(): string
	{
		return 'Put the products of a HikaShop withdrawal request back in stock (the withdrawal screen\'s "Return to stock" button): the '
			. 'quantities the customer sent back are added to each product\'s stock, once (HikaShop marks the request so it cannot happen twice).';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'description' => 'The withdrawal_id.']], 'required' => ['id'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$id = (int) ($arguments['id'] ?? 0);

		return $this->hkExec($actor, 'withdrawal', 'manage', function () use ($id): array {
			$class = $this->hkClass('withdrawal');
			$w     = $id > 0 ? $class->get($id) : null;

			if (!$w) {
				return ['ok' => false, 'error' => 'No withdrawal request ' . $id . '.'];
			}

			if (!empty($w->withdrawal_stock_returned)) {
				return ['ok' => false, 'error' => 'The stock of withdrawal ' . $id . ' was already returned. Nothing was changed.'];
			}

			if (!$class->returnStock($w)) {
				return ['ok' => false, 'error' => 'HikaShop did not return any stock (the order or its lines are gone, or the request names no quantities).'];
			}

			return ['ok' => true, 'withdrawal_id' => $id, 'stock_returned' => true];
		});
	}
}
