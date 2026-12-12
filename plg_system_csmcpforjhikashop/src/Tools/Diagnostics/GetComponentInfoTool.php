<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** HikaShop's version, edition, main currency, counts and which HikaShop permissions this account has. */
final class GetComponentInfoTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'get_hikashop_component_info'; }

	public function getDescription(): string
	{
		return 'HikaShop at a glance: version, edition (Starter / Essential / Business), main currency, counts of products, '
			. 'categories, orders, customers, and which HikaShop areas this account may view, change and delete '
			. '(HikaShop\'s own access levels on the Business edition). A good first call.';
	}

	public function getInputSchema(): array { return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false]; }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->hkRefuseArguments($arguments);

		return $this->hkExec($actor, '', 'view', function () use ($actor): array {
			$ed  = $this->hkEdition();
			$cur = null;

			if ($ed['main_currency_id']) {
				$cur = $this->db->setQuery(
					'SELECT currency_id, currency_code, currency_symbol FROM ' . $this->db->quoteName('#__hikashop_currency')
					. ' WHERE currency_id = ' . (int) $ed['main_currency_id']
				)->loadAssoc();
			}

			$areas = ['product', 'category', 'order', 'user', 'discount', 'zone', 'currency', 'taxation', 'plugins', 'warehouse',
				'badge', 'characteristic', 'orderstatus', 'vote', 'field', 'config', 'massaction', 'log', 'withdrawal', 'dashboard',
				'affiliates', 'banner', 'cart', 'wishlist', 'waitlist', 'entry', 'limit', 'filter', 'report', 'email', 'view'];
			$acl   = [];

			foreach ($areas as $area) {
				$acl[$area] = [
					'view'   => $this->hkAllowed($actor, $area, 'view'),
					'manage' => $this->hkAllowed($actor, $area, 'manage'),
					'delete' => $this->hkAllowed($actor, $area, 'delete'),
				];
			}

			return [
				'hikashop'      => $ed,
				'edition_note'  => $ed['level'] >= 2
					? 'Business edition: HikaShop\'s own access levels (Configuration → Access level) apply on top of Joomla\'s permissions.'
					: 'Starter / Essential: HikaShop applies its access levels only on Business, so Joomla\'s permissions on com_hikashop decide.',
				'main_currency' => $cur,
				// Only for the areas this account may view (HikaShop's access levels on Business).
				'counts'        => array_filter([
					'products'   => $acl['product']['view'] ? $this->hkCount('product', "product_type = 'main'") : null,
					'variants'   => $acl['product']['view'] ? $this->hkCount('product', "product_type = 'variant'") : null,
					'trashed'    => $acl['product']['view'] ? $this->hkCount('product', "product_type = 'trash'") : null,
					'categories' => $acl['category']['view'] ? $this->hkCount('category', "category_type = 'product'") : null,
					'orders'     => $acl['order']['view'] ? $this->hkCount('order', "order_type = 'sale'") : null,
					'customers'  => $acl['user']['view'] ? $this->hkCount('user') : null,
					'coupons'    => $acl['discount']['view'] ? $this->hkCount('discount', "discount_type = 'coupon'") : null,
					'discounts'  => $acl['discount']['view'] ? $this->hkCount('discount', "discount_type = 'discount'") : null,
				], static fn ($v) => $v !== null),
				'this_account' => [
					'core_manage' => $actor->authorise('core.manage', 'com_hikashop'),
					'core_admin'  => $actor->authorise('core.admin', 'com_hikashop'),
					'hikashop_access_levels' => $acl,
				],
			];
		});
	}
}
