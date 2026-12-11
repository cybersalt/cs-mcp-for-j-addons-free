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

/** List HikaShop shipping methods (an instance of a hikashopshipping plugin with its price and settings; HikaShop → System → Shipping methods). */
final class ListShippingMethodsTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'list_hikashop_shipping_methods'; }

	public function getDescription(): string
	{
		return 'List HikaShop shipping methods (an instance of a hikashopshipping plugin with its price and settings; HikaShop → System → Shipping methods). Secret settings are masked. Filters, text search, paging.';
	}

	public function getInputSchema(): array { return $this->hkListSchema('shipping'); }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericList('shipping', $arguments, $actor);
	}
}
