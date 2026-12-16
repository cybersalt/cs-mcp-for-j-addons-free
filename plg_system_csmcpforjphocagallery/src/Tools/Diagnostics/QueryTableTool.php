<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/**
 * Read rows from any Phoca Gallery table with equality filters, for questions
 * the other tools do not answer. Read-only, Super Users only. Facebook tokens
 * and secrets and Imgur / external credentials are masked.
 */
final class QueryTableTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	private const MASK = [
		'phocagallery_fb_users'   => ['appsid', 'secret', 'session_key', 'access_token', 'sig'],
		'phocagallery_categories' => ['imgurclient', 'extauth'],
		'phocagallery'            => ['extauth'],
	];

	public function getName(): string { return 'query_phocagallery_table'; }

	public function getDescription(): string
	{
		return 'Read rows from a Phoca Gallery table (#__phocagallery*) with optional column = value filters, chosen columns, '
			. 'order and paging; with no table, lists the Phoca Gallery tables and their row counts. Read-only; Super Users only. '
			. 'Credentials are masked.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'table'   => ['type' => 'string', 'description' => 'Without prefix, e.g. "phocagallery", "phocagallery_categories".'],
				'filters' => ['type' => 'object', 'description' => '{column: value} equality filters, ANDed.'],
				'columns' => ['type' => 'array', 'items' => ['type' => 'string']],
				'order'   => ['type' => 'string', 'description' => 'Column to order by; prefix "-" for descending.'],
				'limit'   => ['type' => 'integer', 'description' => 'Default 50, max 500.'],
				'offset'  => ['type' => 'integer'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		if (!$actor->authorise('core.admin')) {
			throw new \RuntimeException('query_phocagallery_table is for Super Users only.');
		}

		$db     = $this->db;
		$prefix = $db->getPrefix();
		$tables = [];

		foreach ($db->getTableList() as $t) {
			if ($t === $prefix . 'phocagallery' || str_starts_with($t, $prefix . 'phocagallery_')) {
				$tables[] = substr($t, \strlen($prefix));
			}
		}

		if (empty($arguments['table'])) {
			$out = [];

			foreach ($tables as $t) {
				$out[$t] = $this->pgCount($t);
			}

			return ToolResult::json(['tables' => $out]);
		}

		$table = (string) $arguments['table'];

		if (!\in_array($table, $tables, true)) {
			throw new \InvalidArgumentException('"' . $table . '" is not a Phoca Gallery table here. Call without table to list them.');
		}

		$cols  = array_keys($db->getTableColumns('#__' . $table));
		$where = [];

		foreach ((array) ($arguments['filters'] ?? []) as $col => $value) {
			if (!\in_array($col, $cols, true)) {
				throw new \InvalidArgumentException('Unknown column "' . $col . '". Columns: ' . implode(', ', $cols) . '.');
			}

			if (\in_array($col, self::MASK[$table] ?? [], true)) {
				throw new \InvalidArgumentException('"' . $col . '" holds a credential and cannot be filtered on.');
			}

			$where[] = $db->quoteName($col) . ($value === null ? ' IS NULL' : ' = ' . $db->quote((string) $value));
		}

		$select = ['*'];

		if (!empty($arguments['columns'])) {
			$select = [];

			foreach ((array) $arguments['columns'] as $col) {
				if (!\in_array($col, $cols, true)) {
					throw new \InvalidArgumentException('Unknown column "' . $col . '".');
				}

				$select[] = $db->quoteName($col);
			}
		}

		$order = '';

		if (!empty($arguments['order'])) {
			$o    = (string) $arguments['order'];
			$desc = str_starts_with($o, '-');
			$o    = ltrim($o, '-');

			if (!\in_array($o, $cols, true)) {
				throw new \InvalidArgumentException('Unknown order column "' . $o . '".');
			}

			// Sorting on a hidden column would reveal its values bit by bit.
			if (\in_array($o, self::MASK[$table] ?? [], true)) {
				throw new \InvalidArgumentException('"' . $o . '" is hidden, so it cannot be used to sort.');
			}

			$order = ' ORDER BY ' . $db->quoteName($o) . ($desc ? ' DESC' : ' ASC');
		}

		$sql  = ' FROM ' . $db->quoteName('#__' . $table) . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
		$rows = $db->setQuery('SELECT ' . implode(', ', $select) . $sql . $order, $this->pgOffset($arguments), $this->pgLimit($arguments))->loadAssocList() ?: [];

		foreach ($rows as &$row) {
			foreach (self::MASK[$table] ?? [] as $col) {
				if (isset($row[$col]) && $row[$col] !== '') {
					$row[$col] = '[masked]';
				}
			}
		}

		unset($row);

		return ToolResult::json(['table' => $table, 'total' => (int) $db->setQuery('SELECT COUNT(*)' . $sql)->loadResult(), 'columns' => $cols, 'rows' => $rows]);
	}
}
