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

final class ListBlockedIpsTool extends FailedloginsToolBase
{
	public function getName(): string { return 'list_failedlogins_blocked_ips'; }

	public function getDescription(): string
	{
		return 'The blocked IP addresses of Failed Login Attempts: reason, start, end, and how often they tried again. The addresses only with include_personal_data: true.';
	}

	public function getInputSchema(): array { return $this->flSchema($this->flBlockListSchema()); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return ToolResult::json($this->flBlockList(self::IPS, $arguments));
	}
}
