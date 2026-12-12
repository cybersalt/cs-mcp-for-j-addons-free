<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\ShippingMethods;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Create or change one record of HikaShop shipping methods (an instance of a hikashopshipping plugin with its price and settings; HikaShop → System → Shipping methods). */
final class SaveShippingMethodTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_shipping_method'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop shipping methods (an instance of a hikashopshipping plugin with its price and settings; HikaShop → System → Shipping methods). Runs through HikaShop\'s own save, so its checks and plugins run. Secret settings are masked, and a masked value can\'t be written back. Needs core.admin on HikaShop (Configure ACL & Options): a changed method decides where the shop\'s money and parcels go. Only the columns you give change. A new method needs shipping_type = the plugin element (e.g. "manual"), shipping_name, shipping_price, shipping_currency_id, shipping_published.';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('shipping', 'A new method needs shipping_type = the plugin element (e.g. "manual"), shipping_name, shipping_price, shipping_currency_id, shipping_published.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('shipping', $arguments, $actor);
	}
}
