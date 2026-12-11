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

/** One record of HikaShop shipping methods (an instance of a hikashopshipping plugin with its price and settings; HikaShop → System → Shipping methods). */
final class GetShippingMethodTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'get_hikashop_shipping_method'; }

	public function getDescription(): string
	{
		return 'One record of HikaShop shipping methods (an instance of a hikashopshipping plugin with its price and settings; HikaShop → System → Shipping methods). Secret settings are masked, every column.';
	}

	public function getInputSchema(): array { return $this->hkGetSchema('shipping'); }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericGet('shipping', $arguments, $actor);
	}
}
