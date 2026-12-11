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

/** One HikaShop customer with addresses and recent orders. */
final class GetCustomerTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'get_hikashop_customer'; }

	public function getDescription(): string
	{
		return 'One HikaShop customer by HikaShop user_id, Joomla user id or e-mail: the customer record (custom fields included), '
			. 'the Joomla account, every address, order totals and the 20 latest orders.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'id'          => ['type' => 'integer', 'description' => 'HikaShop user_id.'],
				'joomla_id'   => ['type' => 'integer'],
				'email'       => ['type' => 'string'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'user', 'view', function () use ($arguments, $actor): array {
			$db = $this->db;
			$w  = null;

			if (!empty($arguments['id'])) {
				$w = 'user_id = ' . (int) $arguments['id'];
			} elseif (!empty($arguments['joomla_id'])) {
				$w = 'user_cms_id = ' . (int) $arguments['joomla_id'];
			} elseif (!empty($arguments['email'])) {
				$w = 'user_email = ' . $db->quote((string) $arguments['email']);
			}

			if ($w === null) {
				return ['ok' => false, 'error' => 'Give id, joomla_id or email.'];
			}

			$row = $db->setQuery('SELECT * FROM #__hikashop_user WHERE ' . $w, 0, 1)->loadAssoc();

			if (!$row) {
				return ['ok' => false, 'error' => 'No HikaShop customer found.'];
			}

			if (isset($row['user_params'])) {
				$row['user_params'] = $this->hkMaskParams($this->hkDecodeParams($row['user_params']));
			}

			$uid = (int) $row['user_id'];

			return [
				'customer'  => $row,
				'joomla_account' => (int) $row['user_cms_id'] > 0 ? ($db->setQuery('SELECT id, name, username, email, block, registerDate, lastvisitDate FROM #__users WHERE id = ' . (int) $row['user_cms_id'])->loadAssoc() ?: null) : null,
				'addresses' => $db->setQuery('SELECT * FROM #__hikashop_address WHERE address_user_id = ' . $uid . ' ORDER BY address_default DESC, address_id')->loadAssocList() ?: [],
				'orders'    => [
					'count'  => (int) $db->setQuery("SELECT COUNT(*) FROM #__hikashop_order WHERE order_type = 'sale' AND order_user_id = " . $uid)->loadResult(),
					'latest' => $db->setQuery("SELECT o.order_id, o.order_number, o.order_status, o.order_full_price, c.currency_code, o.order_created FROM #__hikashop_order o LEFT JOIN #__hikashop_currency c ON c.currency_id = o.order_currency_id WHERE o.order_type = 'sale' AND o.order_user_id = " . $uid . ' ORDER BY o.order_created DESC', 0, 20)->loadAssocList() ?: [],
				],
			];
		});
	}
}
