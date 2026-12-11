<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** HikaShop's order list with filters. */
final class ListOrdersTool extends AbstractTool
{
	use HikashopBootTrait;

	private const ORDER = ['order_id', 'order_created', 'order_modified', 'order_full_price', 'order_number', 'order_status'];

	public function getName(): string { return 'list_hikashop_orders'; }

	public function getDescription(): string
	{
		return 'List HikaShop orders (HikaShop → Orders): status(es), customer (HikaShop user_id or e-mail), date range, minimum / maximum total, '
			. 'payment or shipping method, text search in order number / invoice number / customer e-mail / billing name. '
			. 'Returns number, status, total with currency, customer, payment and shipping method, dates.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'statuses'       => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'orderstatus_namekey values (created, confirmed, shipped, cancelled, refunded…).'],
				'user_id'        => ['type' => 'integer', 'description' => 'HikaShop user_id.'],
				'email'          => ['type' => 'string'],
				'search'         => ['type' => 'string'],
				'created_from'   => ['type' => 'string', 'description' => 'YYYY-MM-DD (UTC).'],
				'created_to'     => ['type' => 'string'],
				'min_total'      => ['type' => 'number'],
				'max_total'      => ['type' => 'number'],
				'payment_method' => ['type' => 'string', 'description' => 'Plugin element, e.g. paypal.'],
				'shipping_method' => ['type' => 'string'],
				'type'           => ['type' => 'string', 'enum' => ['sale', 'any'], 'description' => 'Default sale.'],
				'order_by'       => ['type' => 'string', 'enum' => self::ORDER],
				'order_dir'      => ['type' => 'string', 'enum' => ['ASC', 'DESC']],
			] + $this->hkPagingSchema(),
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'order', 'view', function () use ($arguments): array {
			$db = $this->db;
			$q  = $db->getQuery(true)
				->from($db->quoteName('#__hikashop_order', 'o'))
				->join('LEFT', $db->quoteName('#__hikashop_user', 'hu') . ' ON hu.user_id = o.order_user_id')
				->join('LEFT', $db->quoteName('#__hikashop_address', 'ba') . ' ON ba.address_id = o.order_billing_address_id')
				->join('LEFT', $db->quoteName('#__hikashop_currency', 'c') . ' ON c.currency_id = o.order_currency_id');

			if (($arguments['type'] ?? 'sale') !== 'any') {
				$q->where("o.order_type = 'sale'");
			}

			if (!empty($arguments['statuses'])) {
				$q->where('o.order_status IN (' . implode(',', array_map([$db, 'quote'], array_map('strval', (array) $arguments['statuses']))) . ')');
			}

			if (!empty($arguments['user_id'])) {
				$q->where('o.order_user_id = ' . (int) $arguments['user_id']);
			}

			if (!empty($arguments['email'])) {
				$q->where('hu.user_email = ' . $db->quote((string) $arguments['email']));
			}

			if (!empty($arguments['search'])) {
				$like = $db->quote($this->hkLike((string) $arguments['search']));
				$q->where('(o.order_number LIKE ' . $like . ' OR o.order_invoice_number LIKE ' . $like . ' OR hu.user_email LIKE ' . $like
					. ' OR ba.address_lastname LIKE ' . $like . ' OR ba.address_firstname LIKE ' . $like . ' OR ba.address_company LIKE ' . $like . ')');
			}

			if (!empty($arguments['created_from'])) {
				$q->where('o.order_created >= ' . (int) $this->hkTime($arguments['created_from'], 'created_from'));
			}

			if (!empty($arguments['created_to'])) {
				$q->where('o.order_created <= ' . ((int) $this->hkTime($arguments['created_to'], 'created_to') + (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $arguments['created_to']) ? 86399 : 0)));
			}

			if (isset($arguments['min_total'])) {
				$q->where('o.order_full_price >= ' . (float) $arguments['min_total']);
			}

			if (isset($arguments['max_total'])) {
				$q->where('o.order_full_price <= ' . (float) $arguments['max_total']);
			}

			if (!empty($arguments['payment_method'])) {
				$q->where('o.order_payment_method = ' . $db->quote((string) $arguments['payment_method']));
			}

			if (!empty($arguments['shipping_method'])) {
				$q->where('o.order_shipping_method LIKE ' . $db->quote($this->hkLike((string) $arguments['shipping_method'])));
			}

			$total = (int) $db->setQuery((clone $q)->select('COUNT(*)'))->loadResult();
			$order = \in_array($arguments['order_by'] ?? '', self::ORDER, true) ? $arguments['order_by'] : 'order_created';
			$dir   = strtoupper((string) ($arguments['order_dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

			$q->select('o.order_id, o.order_number, o.order_invoice_number, o.order_status, o.order_type, o.order_full_price, c.currency_code,
				o.order_payment_method, o.order_shipping_method, o.order_discount_code, o.order_created, o.order_modified, o.order_user_id,
				hu.user_email, ba.address_firstname, ba.address_lastname, ba.address_company')
				->order('o.' . $order . ' ' . $dir);

			$rows = $db->setQuery($q, $this->hkOffset($arguments), $this->hkLimit($arguments))->loadAssocList() ?: [];

			foreach ($rows as &$r) {
				$r['order_created']  = $this->hkDate($r['order_created']);
				$r['order_modified'] = $this->hkDate($r['order_modified']);
			}

			unset($r);

			return ['total' => $total, 'count' => \count($rows), 'offset' => $this->hkOffset($arguments), 'orders' => $rows];
		});
	}
}
