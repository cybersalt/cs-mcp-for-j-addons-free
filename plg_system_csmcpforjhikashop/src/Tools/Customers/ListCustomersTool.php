<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Customers;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** HikaShop's customer list (#__hikashop_user with the Joomla account). */
final class ListCustomersTool extends AbstractTool
{
	use HikashopBootTrait;

	private const ORDER = ['user_id', 'user_created', 'user_order_count', 'user_total_spent', 'user_email'];

	public function getName(): string { return 'list_hikashop_customers'; }

	public function getDescription(): string
	{
		return 'List HikaShop customers (HikaShop → Customers): HikaShop user_id, Joomla account (id, name, username), e-mail, created, '
			. 'order count and total spent. Search in e-mail, name, username; filter guests (no Joomla account) or registered; '
			. 'sort by spend or orders to find the best customers.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'search'     => ['type' => 'string'],
				'registered' => ['type' => 'boolean', 'description' => 'true = with a Joomla account, false = guests only.'],
				'min_orders' => ['type' => 'integer'],
				'order_by'   => ['type' => 'string', 'enum' => self::ORDER],
				'order_dir'  => ['type' => 'string', 'enum' => ['ASC', 'DESC']],
			] + $this->hkPagingSchema(),
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'user', 'view', function () use ($arguments): array {
			$db = $this->db;
			$q  = $db->getQuery(true)->from($db->quoteName('#__hikashop_user', 'hu'))->join('LEFT', $db->quoteName('#__users', 'u') . ' ON u.id = hu.user_cms_id');

			if (!empty($arguments['search'])) {
				$like = $db->quote($this->hkLike((string) $arguments['search']));
				$q->where('(hu.user_email LIKE ' . $like . ' OR u.name LIKE ' . $like . ' OR u.username LIKE ' . $like . ')');
			}

			if (isset($arguments['registered'])) {
				$q->where($arguments['registered'] ? 'hu.user_cms_id > 0' : '(hu.user_cms_id = 0 OR hu.user_cms_id IS NULL)');
			}

			if (!empty($arguments['min_orders'])) {
				$q->where('hu.user_order_count >= ' . (int) $arguments['min_orders']);
			}

			$total = (int) $db->setQuery((clone $q)->select('COUNT(*)'))->loadResult();
			$order = \in_array($arguments['order_by'] ?? '', self::ORDER, true) ? $arguments['order_by'] : 'user_id';
			$dir   = strtoupper((string) ($arguments['order_dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

			$q->select('hu.user_id, hu.user_cms_id, hu.user_email, u.name, u.username, u.block, hu.user_created, hu.user_order_count, hu.user_total_spent, hu.user_currency_id')
				->order('hu.' . $order . ' ' . $dir);

			$rows = $db->setQuery($q, $this->hkOffset($arguments), $this->hkLimit($arguments))->loadAssocList() ?: [];

			foreach ($rows as &$r) {
				$r['user_created'] = $this->hkDate($r['user_created']);
			}

			unset($r);

			return ['total' => $total, 'count' => \count($rows), 'offset' => $this->hkOffset($arguments), 'customers' => $rows];
		});
	}
}
