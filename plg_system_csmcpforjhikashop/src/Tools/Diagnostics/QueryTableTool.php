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

/**
 * Read-only, structured reads of one HikaShop table. No raw SQL, no joins:
 * the table must be a #__hikashop_* table, every column is checked against the
 * live schema, and WHERE is a list of {column, op, value} from a fixed
 * operator list. Each table needs HikaShop's own "view" access for the area it
 * belongs to; config, payment tokens, mass actions and custom fields need
 * core.admin like their HikaShop screens. Secret columns and settings are masked.
 */
final class QueryTableTool extends AbstractTool
{
	use HikashopBootTrait;

	private const OPERATORS = ['=', '!=', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE', 'IN', 'IS NULL', 'IS NOT NULL'];

	/** table => [HikaShop access-level area, core.admin screen] */
	private const AREAS = [
		'product' => ['product', false], 'price' => ['product', false], 'variant' => ['product', false],
		'product_category' => ['product', false], 'product_related' => ['product', false], 'file' => ['product', false],
		'category' => ['category', false],
		'order' => ['order', false], 'order_product' => ['order', false], 'history' => ['order', false],
		'download' => ['order', false], 'entry' => ['entry', false],
		'user' => ['user', false], 'address' => ['user', false], 'geolocation' => ['user', false],
		'discount' => ['discount', false], 'zone' => ['zone', false], 'zone_link' => ['zone', false],
		'currency' => ['currency', false], 'tax' => ['tax', false], 'taxation' => ['taxation', false],
		'payment' => ['plugins', false], 'shipping' => ['plugins', false], 'shipping_price' => ['plugins', false],
		'plugin' => ['plugins', false], 'warehouse' => ['warehouse', false], 'badge' => ['badge', false],
		'characteristic' => ['characteristic', false], 'orderstatus' => ['orderstatus', false],
		'vote' => ['vote', false], 'vote_user' => ['vote', false], 'log' => ['log', false],
		'withdrawal' => ['withdrawal', false], 'cart' => ['cart', false], 'cart_product' => ['cart', false],
		'waitlist' => ['waitlist', false], 'limit' => ['limit', false], 'filter' => ['filter', false],
		'banner' => ['banner', false], 'click' => ['affiliates', false], 'widget' => ['report', false],
		'config' => ['config', true], 'field' => ['field', true], 'massaction' => ['massaction', true],
		'massaction_processed' => ['massaction', true], 'payment_token' => ['plugins', true],
	];

	/** Columns holding serialized settings or gateway data: decoded and masked like the method and log tools do. */
	private const PARAMS = ['payment_params', 'shipping_params', 'plugin_params', 'order_payment_params', 'order_shipping_params', 'user_params', 'cart_params', 'token_params', 'log_data', 'history_data'];

	/** table => columns shown only to accounts that may manage users (as the review tools do). */
	private const PERSONAL = ['vote' => ['vote_email', 'vote_ip']];

	/** table => columns never read, compared or sorted on: the cart's session_id is the shopper's session cookie (HikaShop's administrator never shows it). */
	private const HIDDEN = ['cart' => ['session_id']];

	public function getName(): string { return 'query_hikashop_table'; }

	public function getDescription(): string
	{
		return 'Read rows from one HikaShop table (#__hikashop_<table>; see list_hikashop_tables), read-only. '
			. 'where is a list of {column, op, value} with op one of ' . implode(', ', self::OPERATORS) . '; '
			. 'columns are checked against the live table. No raw SQL. Each table needs HikaShop\'s access for its area '
			. '(orders for order tables, customers for user/address…); config, payment_token, field and massaction need core.admin. '
			. 'Keys, tokens, passwords and secret settings are masked (reveal: true with core.admin shows them).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'table'   => ['type' => 'string', 'description' => 'Table name without "#__hikashop_", e.g. "order".'],
				'columns' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Columns to return (default all).'],
				'where'   => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'column' => ['type' => 'string'],
							'op'     => ['type' => 'string', 'enum' => self::OPERATORS],
							'value'  => ['description' => 'A string or number; for IN an array; ignored for IS NULL / IS NOT NULL.'],
						],
						'required' => ['column', 'op'],
					],
					'description' => 'Conditions, all must match (AND). At most 12.',
				],
				'order_by'  => ['type' => 'string'],
				'order_dir' => ['type' => 'string', 'enum' => ['ASC', 'DESC']],
				'reveal'    => ['type' => 'boolean', 'description' => 'Show secrets in full (needs core.admin on HikaShop).'],
			] + $this->hkPagingSchema(),
			'required'             => ['table'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$table = strtolower(trim((string) ($arguments['table'] ?? '')));
		$table = preg_replace('/^(#__)?hikashop_/', '', $table) ?? $table;

		if (!preg_match('/^[a-z_]+$/', $table) || !isset(self::AREAS[$table])) {
			return ToolResult::error('"' . $table . '" is not a HikaShop table this tool reads. Tables: ' . implode(', ', array_keys(self::AREAS)) . '.');
		}

		[$area, $adminOnly] = self::AREAS[$table];
		$isCart             = \in_array($table, ['cart', 'cart_product'], true);

		// Carts and wish lists share the cart tables: HikaShop checks acl_cart_* or acl_wishlist_* by the cart's type.
		return $this->hkExec($actor, $isCart ? '' : $area, 'view', function () use ($table, $arguments, $actor, $isCart): array {
			if (!$this->hkTableExists($table)) {
				return ['ok' => false, 'error' => '#__hikashop_' . $table . ' does not exist in this database (an older HikaShop or another edition).'];
			}

			$reveal   = $this->hkMayReveal($arguments, $actor);
			$schema   = array_diff_key($this->hkColumns($table), array_flip(self::HIDDEN[$table] ?? []));
			$db       = $this->db;
			$cols     = $arguments['columns'] ?? [];
			$personal = $actor->authorise('core.manage', 'com_users') ? [] : (self::PERSONAL[$table] ?? []);

			// A masked column may not be compared or sorted on: each answer would
			// tell part of its value (LIKE 'sk_live_a%', then the next character).
			$masked = fn (string $c): bool => !$reveal
				&& ($this->hkIsSecretKey($c) || \in_array($c, self::PARAMS, true) || $c === 'order_token' || ($table === 'config' && $c === 'config_value'));

			foreach ((array) $cols as $c) {
				if (!isset($schema[$c])) {
					return ['ok' => false, 'error' => 'columns: "' . $c . '" is not a column of #__hikashop_' . $table . '.', 'columns' => array_keys($schema)];
				}

				if (\in_array($c, $personal, true)) {
					return ['ok' => false, 'error' => 'columns: ' . $c . ' is personal data, shown only to accounts that may manage users.'];
				}
			}

			$q     = $db->getQuery(true)->from($db->quoteName('#__hikashop_' . $table));
			$where = (array) ($arguments['where'] ?? []);

			if ($isCart) {
				$cartOk = $this->hkAllowed($actor, 'cart', 'view');
				$wishOk = $this->hkAllowed($actor, 'wishlist', 'view');

				if (!$cartOk && !$wishOk) {
					$this->hkRequireHikaAcl($actor, 'cart', 'view');
				}

				$cond = !$wishOk ? 'cart_type <> ' . $db->quote('wishlist') : (!$cartOk ? 'cart_type = ' . $db->quote('wishlist') : null);

				if ($cond !== null) {
					$q->where($table === 'cart' ? $cond : 'cart_id IN (SELECT cart_id FROM #__hikashop_cart WHERE ' . $cond . ')');
				}
			}

			if (\count($where) > 12) {
				return ['ok' => false, 'error' => 'where: at most 12 conditions.'];
			}

			foreach ($where as $i => $w) {
				$col = (string) ($w['column'] ?? '');
				$op  = strtoupper((string) ($w['op'] ?? ''));

				if (!isset($schema[$col])) {
					return ['ok' => false, 'error' => 'where[' . $i . ']: "' . $col . '" is not a column of #__hikashop_' . $table . '.'];
				}

				if (!\in_array($op, self::OPERATORS, true)) {
					return ['ok' => false, 'error' => 'where[' . $i . ']: operator "' . $op . '" is not allowed.'];
				}

				if ($masked($col) && !\in_array($op, ['IS NULL', 'IS NOT NULL'], true)) {
					return ['ok' => false, 'error' => 'where[' . $i . ']: ' . $col . ' holds secrets or settings and can only be tested with IS NULL / IS NOT NULL (or reveal: true with core.admin).'];
				}

				if (\in_array($col, $personal, true)) {
					return ['ok' => false, 'error' => 'where[' . $i . ']: ' . $col . ' is personal data, shown only to accounts that may manage users.'];
				}

				$qc = $db->quoteName($col);

				if ($op === 'IS NULL' || $op === 'IS NOT NULL') {
					$q->where($qc . ' ' . $op);
				} elseif ($op === 'IN') {
					$vals = (array) ($w['value'] ?? []);

					if ($vals === [] || \count($vals) > 200) {
						return ['ok' => false, 'error' => 'where[' . $i . ']: IN needs 1 to 200 values.'];
					}

					$q->where($qc . ' IN (' . implode(',', array_map(static fn ($v) => $db->quote((string) $v), $vals)) . ')');
				} else {
					$q->where($qc . ' ' . $op . ' ' . $db->quote((string) ($w['value'] ?? '')));
				}
			}

			$total = (int) $db->setQuery((clone $q)->select('COUNT(*)'))->loadResult();

			if (!empty($arguments['order_by'])) {
				if (!isset($schema[$arguments['order_by']])) {
					return ['ok' => false, 'error' => 'order_by: not a column.'];
				}

				if ($masked((string) $arguments['order_by']) || \in_array($arguments['order_by'], $personal, true)) {
					return ['ok' => false, 'error' => 'order_by: ' . $arguments['order_by'] . ' holds secrets, settings or personal data, so it is not sortable here.'];
				}

				$q->order($db->quoteName($arguments['order_by']) . ' ' . (strtoupper((string) ($arguments['order_dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC'));
			}

			// The plugin type tells which settings it labels as secret (hkPluginSecretKeys).
			if ($cols && \in_array($table, ['payment', 'shipping'], true) && \in_array($table . '_params', $cols, true) && !\in_array($table . '_type', $cols, true)) {
				$cols[] = $table . '_type';
			}

			$q->select(array_map([$db, 'quoteName'], $cols ?: array_keys($schema)));
			$rows = $db->setQuery($q, $this->hkOffset($arguments), $this->hkLimit($arguments))->loadAssocList() ?: [];

			foreach ($rows as &$row) {
				foreach ($personal as $p) {
					unset($row[$p]);
				}

				foreach ($row as $k => $v) {
					if (\in_array($k, self::PARAMS, true)) {
						$extra   = \in_array($table, ['payment', 'shipping'], true) ? $this->hkPluginSecretKeys($table, (string) ($row[$table . '_type'] ?? '')) : [];
						$row[$k] = $this->hkMaskParams($this->hkDecodeParams($v), $reveal, $extra);
					} elseif (($this->hkIsSecretKey($k) || $k === 'order_token' || ($table === 'config' && $k === 'config_value' && $this->hkIsSecretKey((string) ($row['config_namekey'] ?? ''))))
						&& !$reveal && $v !== '' && $v !== null) {
						$row[$k] = $this->hkMask($v);
					}
				}
			}

			unset($row);

			return ['table' => '#__hikashop_' . $table, 'total' => $total, 'count' => \count($rows), 'offset' => $this->hkOffset($arguments), 'rows' => $rows];
		}, $adminOnly);
	}
}
