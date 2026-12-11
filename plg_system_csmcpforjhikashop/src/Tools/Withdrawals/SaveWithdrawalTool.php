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

/** Create or change one record of HikaShop withdrawal requests (customers using their right of withdrawal on an order; HikaShop → Orders → Withdrawals) through HikaShop's own save, so its checks and plugins run. */
final class SaveWithdrawalTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_withdrawal'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop withdrawal requests (customers using their right of withdrawal on an order; HikaShop → Orders → Withdrawals) through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. To decide a request set withdrawal_status and withdrawal_decision_reason; withdrawal_note is an internal note.';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('withdrawal', 'To decide a request set withdrawal_status and withdrawal_decision_reason; withdrawal_note is an internal note.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('withdrawal', $arguments, $actor);
	}
}
