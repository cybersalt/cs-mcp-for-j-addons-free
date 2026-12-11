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

/** Create or change one record of HikaShop discounts and coupons (discount_type "discount" or "coupon"; HikaShop → Marketing → Discounts / Coupons) through HikaShop's own save, so its checks and plugins run. */
final class SaveDiscountTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_discount'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop discounts and coupons (discount_type "discount" or "coupon"; HikaShop → Marketing → Discounts / Coupons) through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. discount_flat_amount or discount_percent_amount, discount_code (coupons), discount_start / discount_end (unix), discount_quota, discount_product_id / discount_category_id (comma lists), discount_minimum_order, discount_published.';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('discount', 'discount_flat_amount or discount_percent_amount, discount_code (coupons), discount_start / discount_end (unix), discount_quota, discount_product_id / discount_category_id (comma lists), discount_minimum_order, discount_published.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('discount', $arguments, $actor);
	}
}
