<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Messages;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/**
 * Posts across the forum. state "unapproved" is Kunena's moderation queue
 * (Kunena's own "Unapproved" list is the same hold = 1 posts); "deleted" is
 * what its Trash view lists.
 */
final class ListMessagesTool extends AbstractTool
{
	use KunenaBootTrait;

	private const STATES = ['published' => '= 0', 'unapproved' => '= 1', 'deleted' => 'IN (2,3)', 'any' => null];

	public function getName(): string { return 'list_kunena_messages'; }

	public function getDescription(): string
	{
		return 'List Kunena posts, newest first. state "unapproved" is the moderation queue, "deleted" the trash. Filter by '
			. 'category, topic, author, IP, text or date. Each post shows its topic, author, time, state and an excerpt. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'state'       => ['type' => 'string', 'enum' => array_keys(self::STATES), 'description' => 'Default published.'],
				'category_id' => ['type' => 'integer'],
				'topic_id'    => ['type' => 'integer'],
				'user_id'     => ['type' => 'integer'],
				'ip'          => ['type' => 'string'],
				'search'      => ['type' => 'string', 'description' => 'Text in the post or its subject.'],
				'since'       => ['type' => 'string', 'description' => 'Posted on or after (UTC).'],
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
		$state = (string) ($arguments['state'] ?? 'published');

		if (!\array_key_exists($state, self::STATES)) {
			throw new \InvalidArgumentException('state must be one of: ' . implode(', ', array_keys(self::STATES)) . '.');
		}

		if (self::STATES[$state] !== null) {
			$where[] = 'm.hold ' . self::STATES[$state];
		}

		foreach (['category_id' => 'm.catid', 'topic_id' => 'm.thread', 'user_id' => 'm.userid'] as $arg => $col) {
			if (!empty($arguments[$arg])) {
				$where[] = $col . ' = ' . (int) $arguments[$arg];
			}
		}

		if (!empty($arguments['ip'])) {
			if (!$this->kuMaySeeContact($actor)) {
				throw new \RuntimeException('Filtering by IP address needs core.manage on com_users (Users: Manage), as reading members\' IP addresses does.');
			}

			$where[] = 'm.ip = ' . $db->quote((string) $arguments['ip']);
		}

		if (!empty($arguments['search'])) {
			$like    = $this->kuLike((string) $arguments['search']);
			$where[] = '(t.message LIKE ' . $like . ' OR m.subject LIKE ' . $like . ')';
		}

		if (!empty($arguments['since'])) {
			$ts = strtotime((string) $arguments['since'] . ' UTC');

			if ($ts === false) {
				throw new \InvalidArgumentException('since is not a date.');
			}

			$where[] = 'm.time >= ' . $ts;
		}

		$from  = ' FROM ' . $db->quoteName('#__kunena_messages') . ' m LEFT JOIN ' . $db->quoteName('#__kunena_messages_text') . ' t ON t.mesid = m.id'
			. ($where ? ' WHERE ' . implode(' AND ', $where) : '');
		$total = (int) $db->setQuery('SELECT COUNT(*)' . $from)->loadResult();
		$rows  = $db->setQuery('SELECT m.*, t.message' . $from . ' ORDER BY m.time DESC, m.id DESC', $this->kuOffset($arguments), $this->kuLimit($arguments))->loadAssocList() ?: [];

		return ToolResult::json([
			'total'    => $total,
			'count'    => \count($rows),
			'messages' => array_map(fn (array $r): array => $this->kuStripContact($this->kuFormatMessageRow($r) + ['ip' => (string) $r['ip']], $actor, (int) $r['userid']), $rows),
		]);
	}
}
