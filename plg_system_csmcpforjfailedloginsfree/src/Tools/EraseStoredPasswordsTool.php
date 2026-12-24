<?php
/**
 * @package     MCP for Failed Login Attempts
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class EraseStoredPasswordsTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.delete', 'core.admin'];

	public function getName(): string { return 'erase_failedlogins_stored_passwords'; }

	public function getDescription(): string
	{
		return 'Empty the password field of every entry in the Failed Login Attempts log. The entries themselves stay. Needs confirm: true. The field is filled while the extension\'s option to log passwords is on; switch that off first with set_failedlogins_settings (record_typed_passwords: false). Passwords typed in the user name box stay in the log: delete those entries with delete_failedlogins_log_entries. Passwords in notices that were emailed, and in backups, stay there.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema(['confirm' => ['type' => 'boolean', 'description' => 'true to erase them.']]);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$db     = $this->db;
		$filled = [$db->quoteName('password') . " <> ''"];
		$count  = $this->flCount(self::LOG, $filled);
		$typed  = $this->flCount(self::LOG, $this->flPasswordSql());
		$still  = $this->flValue($this->flStored(), 'password') ? 'Logging passwords is still on, so new ones will be stored. Switch it off with set_failedlogins_settings (record_typed_passwords: false).' : null;
		$stays  = 'Passwords typed in the user name box stay in the log; delete those entries with delete_failedlogins_log_entries.';
		$more   = ['stays' => $stays] + ($still !== null ? ['warning' => $still] : []);
		if ($count === 0) {
			return ToolResult::json(['ok' => true, 'erased' => 0, 'note' => 'No entry has anything in its password field.'] + $more);
		}
		$this->flNeedConfirm($arguments, ['This empties the password field of ' . $count . ' log entries for good; ' . $typed . ' of them hold a password somebody typed. ' . $stays . ($still !== null ? ' ' . $still : '')]);
		$db->setQuery($this->flQuery()->update($db->quoteName(self::LOG))->set($db->quoteName('password') . " = ''")->where($filled))->execute();

		return ToolResult::json(['ok' => true, 'erased' => $db->getAffectedRows(), 'left_with_a_password' => $this->flCount(self::LOG, $filled)] + $more);
	}
}
