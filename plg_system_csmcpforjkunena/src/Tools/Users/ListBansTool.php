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

final class ListBansTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'list_kunena_bans'; }

	public function getDescription(): string
	{
		return 'List Kunena bans and blocks (Kunena\'s Ban Manager): user, IP, ban or block, created by and when, expiry, active, '
			. 'public and private reasons, comments. Active only by default. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['include_expired' => ['type' => 'boolean'], 'user_id' => ['type' => 'integer'], 'limit' => ['type' => 'integer']],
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
		$now   = gmdate('Y-m-d H:i:s');
		$where = [];

		if (empty($arguments['include_expired'])) {
			$where[] = '(b.expiration IS NULL OR b.expiration > ' . $db->quote($now) . ')';
		}

		if (!empty($arguments['user_id'])) {
			$where[] = 'b.userid = ' . (int) $arguments['user_id'];
		}

		$rows = $db->setQuery(
			'SELECT b.*, u.name, u.username FROM ' . $db->quoteName('#__kunena_users_banned') . ' b LEFT JOIN ' . $db->quoteName('#__users') . ' u ON u.id = b.userid'
			. ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY b.id DESC',
			0,
			max(1, min(500, (int) ($arguments['limit'] ?? 100)))
		)->loadAssocList() ?: [];

		return ToolResult::json([
			'count' => \count($rows),
			'bans'  => array_map(fn (array $b): array => $this->kuStripContact([
				'id' => (int) $b['id'], 'user_id' => (int) $b['userid'], 'name' => $b['name'], 'username' => $b['username'], 'ip' => (string) $b['ip'],
				'type' => (int) $b['blocked'] ? 'block' : 'ban', 'created_by' => (int) $b['created_by'], 'created' => (string) $b['created_time'],
				'expiration' => $b['expiration'], 'active' => $b['expiration'] === null || $b['expiration'] > $now,
				'reason_public' => (string) $b['reason_public'], 'reason_private' => (string) $b['reason_private'],
				'comments' => json_decode((string) $b['comments'], true),
			], $actor, (int) $b['userid']), $rows),
		]);
	}
}
