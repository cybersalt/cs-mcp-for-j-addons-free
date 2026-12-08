<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/**
 * Read rows from any Kunena table (and #__kunenadiscuss) with equality
 * filters, for questions the other tools do not answer. Read-only, Super
 * Users only (some tables hold IPs and emails). Recipient lists in the mail
 * queue and the forum's sessions table are masked.
 */
final class QueryTableTool extends AbstractTool
{
	use KunenaBootTrait;

	private const MASK = [
		'kunena_notifications_mailsqueue' => ['emailListJson', 'sentusers'],
		'kunena_sessions'                 => ['allowed', 'readtopics'],
	];

	public function getName(): string { return 'query_kunena_table'; }

	public function getDescription(): string
	{
		return 'Read rows from a Kunena table (#__kunena_* or #__kunenadiscuss) with optional column = value filters, chosen '
			. 'columns, order and paging; with no table, lists the Kunena tables and their row counts. Read-only; Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'table'   => ['type' => 'string', 'description' => 'Without prefix, e.g. "kunena_topics", "kunenadiscuss".'],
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

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		if (!$actor->authorise('core.admin')) {
			throw new \RuntimeException('query_kunena_table is for Super Users only.');
		}

		$db     = $this->db;
		$prefix = $db->getPrefix();
		$tables = [];

		foreach ($db->getTableList() as $t) {
			// Kunena's own tables (kunena_*) and Kunena Discuss's (kunenadiscuss), not other extensions' that merely start with "kunena".
			if (str_starts_with($t, $prefix . 'kunena_') || $t === $prefix . 'kunenadiscuss') {
				$tables[] = substr($t, \strlen($prefix));
			}
		}

		if (empty($arguments['table'])) {
			$out = [];

			foreach ($tables as $t) {
				$out[$t] = $this->kuCount($t);
			}

			return ToolResult::json(['tables' => $out]);
		}

		$table = (string) $arguments['table'];

		if (!\in_array($table, $tables, true)) {
			throw new \InvalidArgumentException('"' . $table . '" is not a Kunena table here. Call without table to list them.');
		}

		$cols  = array_keys($db->getTableColumns('#__' . $table));
		$where = [];

		foreach ((array) ($arguments['filters'] ?? []) as $col => $value) {
			if (!\in_array($col, $cols, true)) {
				throw new \InvalidArgumentException('Unknown column "' . $col . '". Columns: ' . implode(', ', $cols) . '.');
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

			$order = ' ORDER BY ' . $db->quoteName($o) . ($desc ? ' DESC' : ' ASC');
		}

		$sql  = ' FROM ' . $db->quoteName('#__' . $table) . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
		$rows = $db->setQuery('SELECT ' . implode(', ', $select) . $sql . $order, $this->kuOffset($arguments), max(1, min(500, (int) ($arguments['limit'] ?? 50))))->loadAssocList() ?: [];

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
