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

final class ClearLogTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.delete', 'core.admin'];

	public function getName(): string { return 'clear_failedlogins_log'; }

	public function getDescription(): string
	{
		return 'Empty the whole Failed Login Attempts log, for good. Needs confirm: true. The record of all sign-in attempts goes, and automatic lockout (Pro) starts counting from zero. Blocks stay. To remove only old entries use run_failedlogins_log_cleanup.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema(['confirm' => ['type' => 'boolean', 'description' => 'true to delete every log entry.']]);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->flNeedConfirm($arguments, ['This deletes all ' . $this->flCount(self::LOG) . ' entries of the log for good, ' . $this->flCount(self::LOG, [$this->flFailedSql()]) . ' of them failed attempts.']);
		$this->db->setQuery($this->flQuery()->delete($this->db->quoteName(self::LOG)))->execute();

		return ToolResult::json(['ok' => true, 'deleted' => $this->db->getAffectedRows(), 'left_in_log' => $this->flCount(self::LOG)]);
	}
}
