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

final class UnblockIpsTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.delete', 'core.admin'];

	public function getName(): string { return 'unblock_failedlogins_ips'; }

	public function getDescription(): string
	{
		return 'Remove blocked IP addresses from Failed Login Attempts, so that visitors from there can use the site again. Needs confirm: true. In the Pro edition with automatic lockout on, the newest failed attempts from those addresses leave the log too, as on its own screen; otherwise the next slip would block them again.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'minItems' => 1, 'maxItems' => 200, 'description' => 'Ids from list_failedlogins_blocked_ips.'],
			'confirm' => ['type' => 'boolean', 'description' => 'true to unblock them.'],
		], ['ids']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$ids  = $this->flIds($arguments, 'ids', 200);
		$rows = $this->flBlockRows(self::IPS, $ids);
		$live = array_filter($rows, fn ($row) => $this->flIsActive($row));
		$this->flNeedConfirm($arguments, ['This removes ' . count($rows) . ' blocks, ' . count($live) . ' of them in force: ' . implode(', ', array_slice(array_column($rows, 'ip_address'), 0, 20)) . (count($rows) > 20 ? ' and ' . (count($rows) - 20) . ' more' : '') . '. Visitors from there can use the site and try to sign in again.' . $this->flLeavesText(self::IPS, $rows)]);
		$done  = $this->flUnblock(self::IPS, $ids);
		$still = [];
		foreach ($done['rows'] as $row) {
			foreach (str_contains((string) $row['ip_address'], '*') ? [] : $this->flBlocksOn((string) $row['ip_address']) as $other) {
				$still[] = $row['ip_address'] . ' is still blocked by entry ' . $other['id'] . ' (' . $other['ip_address'] . ').';
			}
		}

		return ToolResult::json(['ok' => true, 'unblocked' => array_values(array_map(fn ($row) => $this->flBlockView($row, true), $done['rows'])), 'log_entries_removed' => $done['log_entries_removed']] + ($still !== [] ? ['warnings' => $still] : []));
	}
}
