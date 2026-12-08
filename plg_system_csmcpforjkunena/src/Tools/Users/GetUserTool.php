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

final class GetUserTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'get_kunena_user'; }

	public function getDescription(): string
	{
		return 'Read one member\'s Kunena profile in full: profile fields, signature, post count, karma, thank-yous, rank, the '
			. 'categories they moderate or administer, ban history, subscriptions, last posts and IPs used. Read-only.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'description' => 'Joomla user id.']], 'required' => ['id'], 'additionalProperties' => false];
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

		$id   = $this->requirePositiveInt($arguments, 'id');
		$db   = $this->db;
		$user = $db->setQuery('SELECT id, name, username, email, block, registerDate, lastvisitDate FROM ' . $db->quoteName('#__users') . ' WHERE id = ' . $id)->loadAssoc();

		if (!$user) {
			return ToolResult::json(['ok' => false, 'error' => 'No Joomla user with id ' . $id . '.'], true);
		}

		$profile = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__kunena_users') . ' WHERE userid = ' . $id)->loadAssoc();
		$roles   = $db->setQuery(
			'SELECT uc.category_id, uc.role, c.name FROM ' . $db->quoteName('#__kunena_user_categories') . ' uc LEFT JOIN ' . $db->quoteName('#__kunena_categories') . ' c ON c.id = uc.category_id'
			. ' WHERE uc.user_id = ' . $id . ' AND uc.role > 0'
		)->loadAssocList() ?: [];
		$bans    = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__kunena_users_banned') . ' WHERE userid = ' . $id . ' ORDER BY id DESC')->loadAssocList() ?: [];
		$posts   = $db->setQuery(
			'SELECT m.*, t.message FROM ' . $db->quoteName('#__kunena_messages') . ' m LEFT JOIN ' . $db->quoteName('#__kunena_messages_text') . ' t ON t.mesid = m.id WHERE m.userid = ' . $id . ' ORDER BY m.time DESC',
			0,
			10
		)->loadAssocList() ?: [];
		$ips     = $db->setQuery('SELECT ip, COUNT(*) AS posts FROM ' . $db->quoteName('#__kunena_messages') . ' WHERE userid = ' . $id . " AND ip <> '' AND ip IS NOT NULL GROUP BY ip ORDER BY posts DESC", 0, 20)->loadAssocList() ?: [];

		if ($profile) {
			unset($profile['socials']);
		}

		// Email and IP addresses: the same gate as list_kunena_users (Users: Manage), or your own.
		$private = $this->kuMaySeeContact($actor, $id);

		if (!$private) {
			unset($user['email']);

			if ($profile) {
				unset($profile['ip']);
			}

			$ips = null;
		}

		return ToolResult::json([
			'ok'      => true,
			'account' => $user,
			'kunena_profile' => $profile ?: null,
			'roles'   => array_map(static fn (array $r): array => ['category_id' => (int) $r['category_id'], 'category' => $r['category_id'] ? (string) $r['name'] : 'all categories (global)', 'role' => (int) $r['role'] === 1 ? 'moderator' : 'administrator'], $roles),
			'bans'    => array_map(static fn (array $b): array => [
				'id' => (int) $b['id'], 'type' => (int) $b['blocked'] ? 'block (cannot log in)' : 'ban (read-only)', 'created' => (string) $b['created_time'],
				'expiration' => (string) $b['expiration'], 'active' => $b['expiration'] === null || $b['expiration'] > gmdate('Y-m-d H:i:s'),
				'reason_public' => (string) $b['reason_public'], 'reason_private' => (string) $b['reason_private'],
			], $bans),
			'subscriptions' => [
				'categories' => $this->kuCount('kunena_user_categories', 'user_id = ' . $id . ' AND subscribed = 1'),
				'topics'     => $this->kuCount('kunena_user_topics', 'user_id = ' . $id . ' AND subscribed > 0'),
			],
			'recent_posts' => array_map(fn (array $p): array => $this->kuFormatMessageRow($p), $posts),
			'ips'          => $ips,
			'note'         => $private ? null : 'Email and IP addresses are left out: they need core.manage on com_users (Users: Manage).',
		]);
	}
}
