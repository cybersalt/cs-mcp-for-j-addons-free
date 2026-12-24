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

final class RunLogCleanupTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.delete', 'core.admin'];

	public function getName(): string { return 'run_failedlogins_log_cleanup'; }

	public function getDescription(): string
	{
		return 'Remove old entries from the Failed Login Attempts log now, by the number of days in its options, instead of waiting for the daily clean-up (which runs when somebody opens the administrator). Without confirm: true it only says how many entries would go. Refuses while the clean-up is off in the options.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema(['confirm' => ['type' => 'boolean', 'description' => 'true to delete them.']]);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$stored = $this->flStored();
		$days   = $this->flValue($stored, 'log_retention_days');
		if (!$this->flValue($stored, 'log_retention_enabled') || $days < 1) {
			throw $this->flBad('Removing old entries is off in the options. Switch it on with set_failedlogins_settings, or delete chosen entries.');
		}
		$old    = $this->flOlderThan($days);
		$count  = $this->flCount(self::LOG, $old);
		$noDate = $this->flCount(self::LOG, [$this->db->quoteName('datetime') . ' = ' . $this->db->quote($this->db->getNullDate())]);
		if ($count === 0) {
			return ToolResult::json(['ok' => true, 'deleted' => 0, 'days' => $days, 'note' => 'No entry is older than ' . $days . ' days.']);
		}
		$this->flNeedConfirm($arguments, ['This deletes ' . $count . ' of ' . $this->flCount(self::LOG) . ' log entries for good: those older than ' . $days . ' days'
			. ($noDate > 0 ? ', and ' . $noDate . ' without a date, which count as old' : '') . '.']);
		$this->db->setQuery($this->flQuery()->delete($this->db->quoteName(self::LOG))->where($old))->execute();

		return ToolResult::json(['ok' => true, 'deleted' => $this->db->getAffectedRows(), 'days' => $days, 'left_in_log' => $this->flCount(self::LOG)]);
	}
}
