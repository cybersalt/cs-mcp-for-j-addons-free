<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\PaymentMethods;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Delete records of HikaShop payment methods (an instance of a hikashoppayment plugin with its settings; HikaShop → System → Payment methods). */
final class DeletePaymentMethodsTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'delete_hikashop_payment_methods'; }

	public function getDescription(): string
	{
		return 'Delete records of HikaShop payment methods (an instance of a hikashoppayment plugin with its settings; HikaShop → System → Payment methods). Deleted through HikaShop\'s own delete. Needs core.admin on HikaShop (Configure ACL & Options). There is no undo.';
	}

	public function getInputSchema(): array { return $this->hkDeleteSchema('payment'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericDelete('payment', $arguments, $actor);
	}
}
