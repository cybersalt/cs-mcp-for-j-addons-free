<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Subscriptions;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

final class ListSubscriptionsTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'list_kunena_subscriptions'; }

	public function getDescription(): string
	{
		return 'List who is subscribed to what in Kunena (the people who would get mail when something is posted): category '
			. 'subscriptions and topic subscriptions, and optionally favourites. Filter by user, category or topic. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'type'        => ['type' => 'string', 'enum' => ['category', 'topic', 'favorite', 'all'], 'description' => 'Default all (category + topic).'],
				'user_id'     => ['type' => 'integer'],
				'category_id' => ['type' => 'integer'],
				'topic_id'    => ['type' => 'integer'],
				'limit'       => ['type' => 'integer', 'description' => 'Default 100, max 500.'],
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
		$type  = (string) ($arguments['type'] ?? 'all');
		$limit = max(1, min(500, (int) ($arguments['limit'] ?? 100)));
		$user  = !empty($arguments['user_id']) ? ' AND x.user_id = ' . (int) $arguments['user_id'] : '';
		$out   = [];

		if (\in_array($type, ['category', 'all'], true) && empty($arguments['topic_id'])) {
			$rows = $db->setQuery(
				'SELECT x.user_id, u.name, u.username, x.category_id, c.name AS category FROM ' . $db->quoteName('#__kunena_user_categories') . ' x'
				. ' LEFT JOIN ' . $db->quoteName('#__users') . ' u ON u.id = x.user_id LEFT JOIN ' . $db->quoteName('#__kunena_categories') . ' c ON c.id = x.category_id'
				. ' WHERE x.subscribed = 1' . $user . (!empty($arguments['category_id']) ? ' AND x.category_id = ' . (int) $arguments['category_id'] : '')
				. ' ORDER BY x.category_id, x.user_id',
				0,
				$limit
			)->loadAssocList() ?: [];
			$out['category_subscriptions'] = array_map(static fn (array $r): array => ['user_id' => (int) $r['user_id'], 'name' => (string) $r['name'], 'username' => (string) $r['username'], 'category_id' => (int) $r['category_id'], 'category' => (string) $r['category']], $rows);
		}

		foreach (['topic' => 'x.subscribed > 0', 'favorite' => 'x.favorite = 1'] as $kind => $cond) {
			if ($type !== $kind && !($kind === 'topic' && $type === 'all')) {
				continue;
			}

			$rows = $db->setQuery(
				'SELECT x.user_id, u.name, u.username, x.topic_id, x.subscribed, t.subject, t.category_id FROM ' . $db->quoteName('#__kunena_user_topics') . ' x'
				. ' LEFT JOIN ' . $db->quoteName('#__users') . ' u ON u.id = x.user_id LEFT JOIN ' . $db->quoteName('#__kunena_topics') . ' t ON t.id = x.topic_id'
				. ' WHERE ' . $cond . $user
				. (!empty($arguments['topic_id']) ? ' AND x.topic_id = ' . (int) $arguments['topic_id'] : '')
				. (!empty($arguments['category_id']) ? ' AND x.category_id = ' . (int) $arguments['category_id'] : '')
				. ' ORDER BY x.topic_id, x.user_id',
				0,
				$limit
			)->loadAssocList() ?: [];
			$out[$kind === 'topic' ? 'topic_subscriptions' : 'favorites'] = array_map(static fn (array $r): array => [
				'user_id' => (int) $r['user_id'], 'name' => (string) $r['name'], 'username' => (string) $r['username'], 'topic_id' => (int) $r['topic_id'],
				'subject' => (string) $r['subject'], 'category_id' => (int) $r['category_id'],
				'note' => (int) $r['subscribed'] === 2 ? 'already mailed once; waits for the next visit (Kunena "first new post only")' : null,
			], $rows);
		}

		return ToolResult::json($out + ['limit' => $limit]);
	}
}
