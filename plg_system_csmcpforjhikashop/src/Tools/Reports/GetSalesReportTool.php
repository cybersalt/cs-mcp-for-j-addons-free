<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Reports;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * Sales figures like HikaShop's dashboard: orders counted only in the
 * statuses HikaShop itself treats as sales (Configuration → invoice order
 * statuses, "confirmed,shipped" by default), money always per currency.
 */
final class GetSalesReportTool extends AbstractTool
{
	use HikashopBootTrait;

	private const GROUPS = ['day', 'week', 'month', 'year', 'status', 'product', 'customer', 'payment', 'shipping', 'coupon', 'country'];

	public function getName(): string { return 'get_hikashop_sales_report'; }

	public function getDescription(): string
	{
		return 'HikaShop sales report for a date range, grouped by day, week, month, year, status, product, customer, payment method, '
			. 'shipping method, coupon or billing country: orders, items, revenue (order totals) per currency. By default only orders in the '
			. 'statuses HikaShop counts as sales (its "invoice order statuses", usually confirmed and shipped); pass statuses to change that. '
			. 'Product grouping sums the order lines (price × quantity, tax separately).';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'from'     => ['type' => 'string', 'description' => 'YYYY-MM-DD (UTC). Default 30 days ago.'],
				'to'       => ['type' => 'string', 'description' => 'YYYY-MM-DD, included. Default today.'],
				'group_by' => ['type' => 'string', 'enum' => self::GROUPS],
				'statuses' => ['type' => 'array', 'items' => ['type' => 'string']],
				'limit'    => ['type' => 'integer', 'description' => 'Rows (default 50, at most 500).'],
			],
			'required' => ['group_by'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'order', 'view', function () use ($arguments): array {
			$db    = $this->db;
			$group = (string) $arguments['group_by'];

			if (!\in_array($group, self::GROUPS, true)) {
				return ['ok' => false, 'error' => 'group_by must be one of ' . implode(', ', self::GROUPS) . '.'];
			}

			$from = $this->hkTime($arguments['from'] ?? gmdate('Y-m-d', time() - 30 * 86400), 'from');
			$to   = $this->hkTime($arguments['to'] ?? gmdate('Y-m-d'), 'to') + 86399;

			$statuses = !empty($arguments['statuses'])
				? array_map('strval', (array) $arguments['statuses'])
				: array_filter(array_map('trim', explode(',', (string) hikashop_config()->get('invoice_order_statuses', 'confirmed,shipped'))));

			if ($statuses === []) {
				$statuses = ['confirmed', 'shipped'];
			}

			$where = "o.order_type = 'sale' AND o.order_created BETWEEN " . (int) $from . ' AND ' . (int) $to
				. ' AND o.order_status IN (' . implode(',', array_map([$db, 'quote'], $statuses)) . ')';
			$limit = max(1, min(500, (int) ($arguments['limit'] ?? 50)));

			$key = match ($group) {
				'day'      => "FROM_UNIXTIME(o.order_created, '%Y-%m-%d')",
				'week'     => "FROM_UNIXTIME(o.order_created, '%x-W%v')",
				'month'    => "FROM_UNIXTIME(o.order_created, '%Y-%m')",
				'year'     => "FROM_UNIXTIME(o.order_created, '%Y')",
				'status'   => 'o.order_status',
				'customer' => 'o.order_user_id',
				'payment'  => 'o.order_payment_method',
				'shipping' => 'o.order_shipping_method',
				'coupon'   => 'o.order_discount_code',
				'country'  => 'ba.address_country',
				default    => null,
			};

			if ($group === 'product') {
				$rows = $db->setQuery(
					'SELECT op.product_id, MAX(op.order_product_name) AS name, MAX(op.order_product_code) AS code, c.currency_code,
					        COUNT(DISTINCT o.order_id) AS orders, SUM(op.order_product_quantity) AS quantity,
					        ROUND(SUM(op.order_product_price * op.order_product_quantity), 2) AS revenue_without_tax,
					        ROUND(SUM(op.order_product_tax * op.order_product_quantity), 2) AS tax
					 FROM #__hikashop_order_product op JOIN #__hikashop_order o ON o.order_id = op.order_id
					 LEFT JOIN #__hikashop_currency c ON c.currency_id = o.order_currency_id
					 WHERE ' . $where . ' AND op.order_product_option_parent_id = 0
					 GROUP BY op.product_id, c.currency_code ORDER BY quantity DESC',
					0,
					$limit
				)->loadAssocList() ?: [];
			} else {
				$join = $group === 'country' ? ' LEFT JOIN #__hikashop_address ba ON ba.address_id = o.order_billing_address_id' : '';
				$rows = $db->setQuery(
					'SELECT ' . $key . ' AS grp, c.currency_code, COUNT(*) AS orders, ROUND(SUM(o.order_full_price), 2) AS revenue,
					        ROUND(AVG(o.order_full_price), 2) AS average_order,
					        ROUND(SUM(o.order_shipping_price), 2) AS shipping, ROUND(SUM(o.order_discount_price), 2) AS discounts
					 FROM #__hikashop_order o LEFT JOIN #__hikashop_currency c ON c.currency_id = o.order_currency_id' . $join . '
					 WHERE ' . $where . '
					 GROUP BY grp, c.currency_code ORDER BY ' . (\in_array($group, ['day', 'week', 'month', 'year'], true) ? 'grp' : 'revenue DESC'),
					0,
					$limit
				)->loadAssocList() ?: [];

				if ($group === 'customer' && $rows) {
					$ids    = array_map(static fn ($r) => (int) $r['grp'], $rows);
					$emails = $db->setQuery('SELECT user_id, user_email FROM #__hikashop_user WHERE user_id IN (' . implode(',', $ids) . ')')->loadAssocList('user_id', 'user_email') ?: [];

					foreach ($rows as &$r) {
						$r['email'] = $emails[(int) $r['grp']] ?? null;
					}

					unset($r);
				}
			}

			$totals = $db->setQuery(
				'SELECT c.currency_code, COUNT(*) AS orders, ROUND(SUM(o.order_full_price), 2) AS revenue FROM #__hikashop_order o
				 LEFT JOIN #__hikashop_currency c ON c.currency_id = o.order_currency_id WHERE ' . $where . ' GROUP BY c.currency_code'
			)->loadAssocList() ?: [];

			return [
				'from'     => gmdate('Y-m-d', (int) $from),
				'to'       => gmdate('Y-m-d', (int) $to),
				'statuses' => array_values($statuses),
				'group_by' => $group,
				'totals_per_currency' => $totals,
				'rows'     => $rows,
				'note'     => 'Money is never added across currencies. Order totals include tax and shipping as HikaShop stored them.',
			];
		});
	}
}
