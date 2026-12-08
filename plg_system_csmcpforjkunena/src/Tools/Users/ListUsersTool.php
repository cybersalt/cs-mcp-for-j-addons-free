<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

final class ListUsersTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'list_kunena_users'; }

	public function getDescription(): string
	{
		return 'List forum members (Joomla accounts with their Kunena profile): name, username, post count, karma, rank, '
			. 'moderator flag, ban, registration and last visit. Filter by text, moderators only, banned only, or with posts; '
			. 'sort by posts, newest or name. Emails only with include_email. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'search'         => ['type' => 'string', 'description' => 'Name, username or email contains.'],
				'moderators'     => ['type' => 'boolean', 'description' => 'Only Kunena moderators.'],
				'banned'         => ['type' => 'boolean', 'description' => 'Only users with an active Kunena ban.'],
				'with_posts'     => ['type' => 'boolean'],
				'order'          => ['type' => 'string', 'enum' => ['posts', 'newest', 'name'], 'description' => 'Default posts.'],
				'include_email'  => ['type' => 'boolean'],
				'limit'          => ['type' => 'integer', 'description' => 'Default 50, max 200.'],
				'offset'         => ['type' => 'integer'],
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

		if (!empty($arguments['include_email']) && !$actor->authorise('core.manage', 'com_users')) {
			throw new \RuntimeException('include_email needs core.manage on com_users (Users: Manage).');
		}

		$db    = $this->db;
		$where = ['1 = 1'];

		if (!empty($arguments['search'])) {
			$like    = $this->kuLike((string) $arguments['search']);
			// Searching by email would reveal addresses to an account that may not read them.
			$where[] = $actor->authorise('core.manage', 'com_users')
				? '(u.name LIKE ' . $like . ' OR u.username LIKE ' . $like . ' OR u.email LIKE ' . $like . ')'
				: '(u.name LIKE ' . $like . ' OR u.username LIKE ' . $like . ')';
		}

		if (!empty($arguments['moderators'])) {
			$where[] = 'ku.moderator = 1';
		}

		if (!empty($arguments['banned'])) {
			$where[] = 'ku.banned > ' . $db->quote(gmdate('Y-m-d H:i:s'));
		}

		if (!empty($arguments['with_posts'])) {
			$where[] = 'ku.posts > 0';
		}

		$order = ['posts' => 'ku.posts DESC, u.id', 'newest' => 'u.registerDate DESC', 'name' => 'u.name'][(string) ($arguments['order'] ?? 'posts')] ?? 'ku.posts DESC, u.id';
		$from  = ' FROM ' . $db->quoteName('#__users') . ' u LEFT JOIN ' . $db->quoteName('#__kunena_users') . ' ku ON ku.userid = u.id WHERE ' . implode(' AND ', $where);
		$total = (int) $db->setQuery('SELECT COUNT(*)' . $from)->loadResult();
		$rows  = $db->setQuery(
			'SELECT u.id, u.name, u.username, u.email, u.block, u.registerDate, u.lastvisitDate, ku.posts, ku.karma, ku.`rank`, ku.moderator, ku.banned, ku.thankyou' . $from . ' ORDER BY ' . $order,
			$this->kuOffset($arguments),
			$this->kuLimit($arguments)
		)->loadAssocList() ?: [];

		$now = gmdate('Y-m-d H:i:s');

		return ToolResult::json([
			'total' => $total,
			'count' => \count($rows),
			'users' => array_map(static fn (array $r): array => [
				'id'            => (int) $r['id'],
				'name'          => (string) $r['name'],
				'username'      => (string) $r['username'],
				'email'         => !empty($arguments['include_email']) ? (string) $r['email'] : null,
				'blocked'       => (bool) $r['block'],
				'posts'         => (int) $r['posts'],
				'karma'         => (int) $r['karma'],
				'thank_yous'    => (int) $r['thankyou'],
				'special_rank'  => (int) $r['rank'] ?: null,
				'moderator'     => (bool) $r['moderator'],
				'banned_until'  => $r['banned'] !== null && $r['banned'] > $now ? (string) $r['banned'] : null,
				'registered'    => (string) $r['registerDate'],
				'last_visit'    => (string) $r['lastvisitDate'],
				'kunena_profile' => $r['posts'] !== null,
			], $rows),
		]);
	}
}
