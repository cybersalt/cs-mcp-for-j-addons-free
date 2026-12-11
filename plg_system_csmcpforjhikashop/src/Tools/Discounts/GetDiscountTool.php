<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Discounts;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** One record of HikaShop discounts and coupons (discount_type "discount" or "coupon"; HikaShop → Marketing → Discounts / Coupons), every column. */
final class GetDiscountTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'get_hikashop_discount'; }

	public function getDescription(): string
	{
		return 'One record of HikaShop discounts and coupons (discount_type "discount" or "coupon"; HikaShop → Marketing → Discounts / Coupons), every column.';
	}

	public function getInputSchema(): array { return $this->hkGetSchema('discount'); }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericGet('discount', $arguments, $actor);
	}
}
