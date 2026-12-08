<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Logs;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

final class ListLogsTool extends AbstractTool
{
	use KunenaBootTrait;

	private const TYPES = [0 => 'administration', 1 => 'moderation', 2 => 'action', 3 => 'error', 4 => 'report'];

	public function getName(): string { return 'list_kunena_logs'; }

	public function getDescription(): string
	{
		return 'Read Kunena\'s activity log (Kunena\'s admin Logs; written only while its logModeration setting is on): who did '
			. 'what (topic created, post edited, topic moved, user banned...), to which topic or user, when, from which IP. '
			. 'Filter by type, user, topic, category, operation or date. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'type'        => ['type' => 'string', 'enum' => array_values(self::TYPES)],
				'user_id'     => ['type' => 'integer'],
				'target_user' => ['type' => 'integer'],
				'topic_id'    => ['type' => 'integer'],
				'category_id' => ['type' => 'integer'],
				'operation'   => ['type' => 'string', 'description' => 'e.g. LOG_TOPIC_CREATE, LOG_USER_BAN.'],
				'since'       => ['type' => 'string'],
				'limit'       => ['type' => 'integer', 'description' => 'Default 50, max 200.'],
				'offset'      => ['type' => 'integer'],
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

		$this->kuRequireManage($actor);

		$db    = $this->db;
		$where = [];

		if (isset($arguments['type'])) {
			$where[] = 'type = ' . (int) array_search((string) $arguments['type'], self::TYPES, true);
		}

		foreach (['user_id' => 'user_id', 'target_user' => 'target_user', 'topic_id' => 'topic_id', 'category_id' => 'category_id'] as $arg => $col) {
			if (!empty($arguments[$arg])) {
				$where[] = $col . ' = ' . (int) $arguments[$arg];
			}
		}

		if (!empty($arguments['operation'])) {
			$where[] = 'operation = ' . $db->quote((string) $arguments['operation']);
		}

		if (!empty($arguments['since']) && ($ts = strtotime((string) $arguments['since'] . ' UTC')) !== false) {
			$where[] = 'time >= ' . $ts;
		}

		$sql   = ' FROM ' . $db->quoteName('#__kunena_logs') . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
		$total = (int) $db->setQuery('SELECT COUNT(*)' . $sql)->loadResult();
		$rows  = $db->setQuery('SELECT *' . $sql . ' ORDER BY id DESC', $this->kuOffset($arguments), $this->kuLimit($arguments))->loadAssocList() ?: [];

		return ToolResult::json([
			'logging_on' => (bool) $this->kuParams()->get('logModeration', 0),
			'total'      => $total,
			'entries'    => array_map(fn (array $r): array => $this->kuStripContact([
				'id' => (int) $r['id'], 'type' => self::TYPES[(int) $r['type']] ?? (int) $r['type'], 'operation' => (string) $r['operation'],
				'user_id' => (int) $r['user_id'], 'target_user' => (int) $r['target_user'], 'category_id' => (int) $r['category_id'], 'topic_id' => (int) $r['topic_id'],
				'ip' => (string) $r['ip'], 'time' => $this->kuDate((int) $r['time']), 'data' => json_decode((string) $r['data'], true) ?? (string) $r['data'],
			], $actor, (int) $r['user_id']), $rows),
		]);
	}
}
