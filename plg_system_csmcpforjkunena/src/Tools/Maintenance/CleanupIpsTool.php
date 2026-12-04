<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Maintenance;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/** Kunena's Tools → Clean up IP addresses (ToolsController::cleanupIP()), the same SQL. */
final class CleanupIpsTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'cleanup_kunena_ips'; }

	public function getDescription(): string
	{
		return 'Erase stored IP addresses from Kunena posts older than a number of days (0 = all posts), and optionally from the '
			. 'member profiles, like Kunena\'s Tools → Clean up IP addresses (privacy). dry_run counts first. Not reversible.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'older_than_days' => ['type' => 'integer', 'minimum' => 0],
				'users_too'       => ['type' => 'boolean', 'description' => 'Also erase the last IP stored on each member profile.'],
				'dry_run'         => ['type' => 'boolean'],
			],
			'required'             => ['older_than_days'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.admin');

		$days  = max(0, (int) ($arguments['older_than_days'] ?? 365));
		$where = "ip IS NOT NULL AND ip <> ''" . ($days > 0 ? ' AND time < ' . (time() - $days * 86400) : '');
		$count = $this->kuCount('kunena_messages', $where);

		if (!empty($arguments['dry_run'])) {
			return ToolResult::json(['ok' => true, 'dry_run' => true, 'posts_with_ip' => $count, 'profiles_with_ip' => $this->kuCount('kunena_users', "ip IS NOT NULL AND ip <> ''")]);
		}

		$this->db->setQuery('UPDATE ' . $this->db->quoteName('#__kunena_messages') . ' SET ip = NULL WHERE ' . $where)->execute();
		$posts = $this->db->getAffectedRows();
		$users = null;

		if (!empty($arguments['users_too'])) {
			$this->db->setQuery('UPDATE ' . $this->db->quoteName('#__kunena_users') . ' SET ip = NULL')->execute();
			$users = $this->db->getAffectedRows();
		}

		return ToolResult::json(['ok' => true, 'posts_cleared' => $posts, 'profiles_cleared' => $users]);
	}
}
