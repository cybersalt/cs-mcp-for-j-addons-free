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

/**
 * Kunena's Tools → Synchronise Users (ToolsController::syncUsers()), the same
 * SQL: add missing Kunena profiles, delete profiles of deleted Joomla users,
 * re-copy names into posts and topics.
 *
 * Deliberately left out: Kunena's fourth option, "delete banned users", which
 * deletes EVERY blocked Joomla account on the site (its query is
 * "DELETE FROM #__users WHERE block = 1"), not only forum-banned ones. Core
 * MCP for J's delete_user removes accounts one by one when that is wanted.
 */
final class SyncUsersTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'sync_kunena_users'; }

	public function getDescription(): string
	{
		return 'Synchronise Kunena with Joomla\'s users like Kunena\'s Tools → Synchronise Users: add_missing creates Kunena '
			. 'profiles for accounts without one, remove_orphans deletes Kunena profiles of deleted accounts, rename copies '
			. 'current names into posts and topics. (Kunena\'s "delete banned users" is not offered: it deletes every blocked '
			. 'Joomla account.) dry_run counts first.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'add_missing'    => ['type' => 'boolean'],
				'remove_orphans' => ['type' => 'boolean'],
				'rename'         => ['type' => 'boolean'],
				'dry_run'        => ['type' => 'boolean'],
			],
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

		$db      = $this->db;
		$users   = $db->quoteName('#__users');
		$kunena  = $db->quoteName('#__kunena_users');
		$missing = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $users . ' ju LEFT JOIN ' . $kunena . ' ku ON ku.userid = ju.id WHERE ku.userid IS NULL')->loadResult();
		$orphans = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $kunena . ' a LEFT JOIN ' . $users . ' b ON a.userid = b.id WHERE b.id IS NULL')->loadResult();

		if (!empty($arguments['dry_run']) || (empty($arguments['add_missing']) && empty($arguments['remove_orphans']) && empty($arguments['rename']))) {
			return ToolResult::json(['ok' => true, 'dry_run' => true, 'accounts_without_kunena_profile' => $missing, 'kunena_profiles_without_account' => $orphans]);
		}

		$done = [];

		if (!empty($arguments['add_missing'])) {
			$db->setQuery('INSERT INTO ' . $kunena . ' (userid, showOnline) SELECT ju.id, 1 FROM ' . $users . ' ju LEFT JOIN ' . $kunena . ' ku ON ku.userid = ju.id WHERE ku.userid IS NULL')->execute();
			$done['profiles_added'] = $db->getAffectedRows();
		}

		if (!empty($arguments['remove_orphans'])) {
			$db->setQuery('DELETE a FROM ' . $kunena . ' a LEFT JOIN ' . $users . ' b ON a.userid = b.id WHERE b.id IS NULL')->execute();
			$done['orphans_removed'] = $db->getAffectedRows();
		}

		if (!empty($arguments['rename'])) {
			$col = $this->kuParams()->get('username', 0) ? 'username' : 'name';
			$db->setQuery('UPDATE ' . $db->quoteName('#__kunena_messages') . ' m INNER JOIN ' . $users . ' u ON m.userid = u.id SET m.name = u.' . $col)->execute();
			$n = $db->getAffectedRows();
			$db->setQuery('UPDATE ' . $db->quoteName('#__kunena_topics') . ' t INNER JOIN ' . $users . ' u ON t.first_post_userid = u.id SET t.first_post_guest_name = u.' . $col)->execute();
			$n += $db->getAffectedRows();
			$db->setQuery('UPDATE ' . $db->quoteName('#__kunena_topics') . ' t INNER JOIN ' . $users . ' u ON t.last_post_userid = u.id SET t.last_post_guest_name = u.' . $col)->execute();
			$done['names_updated'] = $n + $db->getAffectedRows();
		}

		return ToolResult::json(['ok' => true] + $done);
	}
}
