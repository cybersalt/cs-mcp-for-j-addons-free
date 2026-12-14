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

/** Change a HikaShop customer record through class.user save(). */
final class UpdateCustomerTool extends AbstractTool
{
	use HikashopBootTrait;

	private const READONLY = ['user_id', 'user_cms_id', 'user_created', 'user_created_ip', 'user_order_count', 'user_total_spent', 'user_total_spent_without_tax', 'user_unpaid_amount', 'user_partner_paid'];

	public function getName(): string { return 'update_hikashop_customer'; }

	public function getDescription(): string
	{
		return 'Change a HikaShop customer record (#__hikashop_user) through HikaShop\'s own save: user_email (for guests; a registered '
			. 'customer\'s e-mail follows the Joomla account), user_currency_id, and custom-field columns. Order counts and spend are '
			. 'kept by HikaShop. The affiliate columns (user_partner_*) belong to the Business edition\'s affiliate program.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => ['id' => ['type' => 'integer', 'description' => 'HikaShop user_id.'], 'data' => ['type' => 'object', 'additionalProperties' => true]],
			'required' => ['id', 'data'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'user', 'manage', function () use ($arguments): array {
			$db     = $this->db;
			$id     = (int) $arguments['id'];
			$before = $db->setQuery('SELECT * FROM #__hikashop_user WHERE user_id = ' . $id)->loadAssoc();
			$cols   = $this->hkColumns('user');

			if (!$before) {
				return ['ok' => false, 'error' => 'No HikaShop customer ' . $id . '. Nothing was saved.'];
			}

			$obj = (object) ['user_id' => $id];

			foreach ((array) $arguments['data'] as $col => $val) {
				if (!isset($cols[$col])) {
					return ['ok' => false, 'error' => '"' . $col . '" is not a column of #__hikashop_user. Nothing was saved.'];
				}

				if (\in_array($col, self::READONLY, true)) {
					return ['ok' => false, 'error' => $col . ' is kept by HikaShop itself. Nothing was saved.'];
				}

				if ($col === 'user_params') {
					return ['ok' => false, 'error' => 'user_params is not changed here. Nothing was saved.'];
				}

				if (str_starts_with((string) $col, 'user_partner_')) {
					return ['ok' => false, 'error' => $col . ' belongs to HikaShop Business\'s affiliate program: use MCP for HikaShop Pro (set_hikashop_affiliate). Nothing was saved.'];
				}

				if ($col === 'user_email') {
					if (!filter_var((string) $val, FILTER_VALIDATE_EMAIL)) {
						return ['ok' => false, 'error' => 'user_email is not a valid e-mail address. Nothing was saved.'];
					}

					if ((int) $before['user_cms_id'] > 0) {
						return ['ok' => false, 'error' => 'This customer has a Joomla account: change the e-mail on the Joomla user (core MCP for J update_user); HikaShop follows it. Nothing was saved.'];
					}
				}

				try {
					$obj->$col = \is_array($val) || \is_object($val) ? $this->hkCleanList('user', (string) $col, (array) $val) : $this->hkCleanValue('user', (string) $col, $val);
				} catch (\InvalidArgumentException $ex) {
					return ['ok' => false, 'error' => $ex->getMessage() . ' Nothing was saved.'];
				}
			}

			if (!$this->hkClass('user')->save($obj)) {
				return ['ok' => false, 'error' => 'HikaShop refused to save the customer. See hikashop_messages.'];
			}

			$after = $db->setQuery('SELECT * FROM #__hikashop_user WHERE user_id = ' . $id)->loadAssoc();
			$diff  = [];

			foreach (array_keys((array) $arguments['data']) as $c) {
				$diff[$c] = ['before' => $before[$c] ?? null, 'after' => $after[$c] ?? null];
			}

			return ['ok' => true, 'user_id' => $id, 'changed' => $diff];
		});
	}
}
