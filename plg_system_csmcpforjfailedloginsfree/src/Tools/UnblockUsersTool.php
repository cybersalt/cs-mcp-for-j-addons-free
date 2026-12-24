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

final class UnblockUsersTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.delete', 'core.admin'];

	public function getName(): string { return 'unblock_failedlogins_users'; }

	public function getDescription(): string
	{
		return 'Remove locks on user accounts from Failed Login Attempts. Needs confirm: true. In the Pro edition with automatic lockout on, the newest failed attempts with those user names leave the log too, as on its own screen. An account blocked in Joomla\'s own user manager stays blocked there.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'minItems' => 1, 'maxItems' => 200, 'description' => 'Ids of the locks, from list_failedlogins_blocked_users (not user ids).'],
			'confirm' => ['type' => 'boolean', 'description' => 'true to unlock them.'],
		], ['ids']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$ids  = $this->flIds($arguments, 'ids', 200);
		$rows = $this->flBlockRows(self::USERS, $ids);
		$live = array_filter($rows, fn ($row) => $this->flIsActive($row));
		$this->flNeedConfirm($arguments, ['This removes ' . count($rows) . ' locks, ' . count($live) . ' of them in force: ' . implode(', ', array_map(fn ($row) => $this->flShow((string) $row['username']), array_slice($rows, 0, 20))) . (count($rows) > 20 ? ' and ' . (count($rows) - 20) . ' more' : '') . '.' . $this->flLeavesText(self::USERS, $rows)]);
		$done = $this->flUnblock(self::USERS, $ids);

		return ToolResult::json(['ok' => true, 'unlocked' => array_values(array_map(fn ($row) => $this->flBlockView($row, true), $done['rows'])), 'log_entries_removed' => $done['log_entries_removed']]);
	}
}
