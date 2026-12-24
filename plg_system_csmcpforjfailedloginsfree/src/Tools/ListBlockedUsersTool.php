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

final class ListBlockedUsersTool extends FailedloginsToolBase
{
	public function getName(): string { return 'list_failedlogins_blocked_users'; }

	public function getDescription(): string
	{
		return 'The user accounts locked in Failed Login Attempts: account id, reason, start and end. User names only with include_personal_data: true. Says when these locks do not keep an account out. Accounts blocked in Joomla\'s own user manager are not in this list.';
	}

	public function getInputSchema(): array { return $this->flSchema($this->flBlockListSchema()); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$note = $this->flLockNote();

		return ToolResult::json($this->flBlockList(self::USERS, $arguments) + ($note !== null ? ['effect' => $note] : []));
	}
}
