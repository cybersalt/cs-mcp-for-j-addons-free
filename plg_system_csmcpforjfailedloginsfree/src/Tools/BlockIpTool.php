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

final class BlockIpTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.create'];

	public function getName(): string { return 'block_failedlogins_ip'; }

	public function getDescription(): string
	{
		return 'Block an IP address, or an IPv4 pattern such as 203.0.113.*, with Failed Login Attempts: visitors from there get an error page on the whole site. Refused for the address this AI app comes from, the server itself, and any pattern that includes one of them. Patterns, private addresses, addresses with successful sign-ins, and any address on a site where everybody seems to come through one proxy need confirm: true. Say how long: expires_in_minutes, expires_at or permanent.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema(['ip_address' => ['type' => 'string', 'maxLength' => 45, 'description' => 'IPv4 or IPv6 address, or an IPv4 pattern with * for whole parts.']]
			+ $this->flBlockSchema('One of these three is needed.')
			+ ['confirm' => ['type' => 'boolean', 'description' => 'true after the answer said what else would be hit.']], ['ip_address']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->flBlockAllowed();
		$address = $this->flText($arguments, 'ip_address', 45) ?? throw $this->flBad('ip_address is missing.');
		$address = $this->flParseAddress($address);
		$expires = $this->flExpiry($arguments) ?? throw $this->flBad('Say how long to block: expires_in_minutes, expires_at or permanent: true.');
		$reason  = $this->flReason($arguments) ?? self::MANUAL;
		$covered = $this->flBlocksOn($address);
		foreach ($covered as $row) {
			if ($row['ip_address'] === $address) {
				throw $this->flBad($address . ' is blocked already, by entry ' . $row['id'] . '. Use update_failedlogins_blocked_ip to change it.');
			}
		}
		$this->flNeedConfirm($arguments, $this->flReviewAddress($address));
		$row = $this->flAtomic(fn () => $this->flAddBlock(self::IPS, ['ip_address' => $address, 'reason' => $reason, 'expires' => $expires]));

		return ToolResult::json(['ok' => true, 'blocked' => $this->flBlockView($row, true)] + $this->flPluginWarning() + ($covered !== [] ? ['also_blocked_by' => array_map('intval', array_column($covered, 'id'))] : []) + ['note' => 'Times are UTC.']);
	}
}
