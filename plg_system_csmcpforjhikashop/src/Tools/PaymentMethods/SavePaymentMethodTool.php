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

/** Create or change one record of HikaShop payment methods (an instance of a hikashoppayment plugin with its settings; HikaShop → System → Payment methods). */
final class SavePaymentMethodTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_payment_method'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop payment methods (an instance of a hikashoppayment plugin with its settings; HikaShop → System → Payment methods). Runs through HikaShop\'s own save, so its checks and plugins run. Secret settings are masked, and a masked value can\'t be written back. Needs core.admin on HikaShop (Configure ACL & Options): a changed method decides where the shop\'s money goes. Only the columns you give change. A new method needs payment_type = the plugin element (e.g. "paypal", "banktransfer"), payment_name, payment_published.';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('payment', 'A new method needs payment_type = the plugin element (e.g. "paypal", "banktransfer"), payment_name, payment_published.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('payment', $arguments, $actor);
	}
}
