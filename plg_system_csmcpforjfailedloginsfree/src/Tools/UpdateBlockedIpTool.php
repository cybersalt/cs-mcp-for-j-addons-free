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

final class UpdateBlockedIpTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.edit'];

	public function getName(): string { return 'update_failedlogins_blocked_ip'; }

	public function getDescription(): string
	{
		return 'Change a blocked IP address of Failed Login Attempts: its end, its reason, or the address itself. What you leave out stays. Another address, or an earlier end, frees somebody: that needs confirm: true and the component\'s Delete and Configure permissions. A later end, and a block that had ended and is in force again, need confirm: true. A wider or new address is checked like a new block. One address never gets two blocks in force. To end a block now use unblock_failedlogins_ips.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema(['id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id from list_failedlogins_blocked_ips.'],
			'ip_address' => ['type' => 'string', 'maxLength' => 45, 'description' => 'Another address or IPv4 pattern.']]
			+ $this->flBlockSchema('')
			+ ['confirm' => ['type' => 'boolean', 'description' => 'true after the answer said what would change for whom.']], ['id']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$id      = $this->flInt($arguments, 'id', 1, 4294967295) ?? throw $this->flBad('id is missing.');
		$row     = $this->flBlockRows(self::IPS, [$id])[$id];
		$old     = (string) $row['ip_address'];
		$address = $this->flText($arguments, 'ip_address', 45);
		$address = $address === null ? $old : $this->flParseAddress($address);
		$expires = $this->flExpiry($arguments);
		$reason  = $this->flReason($arguments);
		$active  = $this->flIsActive($row);
		$longer  = $expires !== null && $this->flEndsSooner($expires, $row['expires']);
		$ask     = [];
		$change  = [];
		if ($address !== $old) {
			$change['ip_address'] = $address;
			if ($active) {
				$this->flLiftAllowed();
				$ask[] = $old . ' would no longer be blocked by this entry.';
			}
		}
		if ($expires !== null) {
			$change['expires'] = $expires;
			if ($active && $this->flEndsSooner($row['expires'], $expires)) {
				$this->flLiftAllowed();
				$ask[] = 'The block on ' . $old . ' would end earlier: ' . $expires . ' instead of ' . ($this->flDate($row['expires']) ?? 'never') . ' (UTC).';
			}
		}
		if ($reason !== null) {
			$change['reason'] = $reason;
		}
		if ($change === []) {
			throw $this->flBad('Give something to change: ip_address, reason, or an end.');
		}
		$ends = $change['expires'] ?? $row['expires'];
		$more = $this->flIsActive(['expires' => $ends]) && ($address !== $old || !$active || $longer);
		if ($more) {
			$this->flBlockAllowed();
			$twin = $this->flTwin(self::IPS, $address, $id);
			if ($twin !== null) {
				throw $this->flBad($address . ' is blocked already, by entry ' . $twin . '. Change that entry instead, or unblock it first.');
			}
			$ask = array_merge($ask, $expires !== null ? $this->flReviewLonger('The block on ' . $address, $row, $expires) : [], $this->flReviewAddress($address));
		}
		$this->flNeedConfirm($arguments, $ask);
		$now = $this->flAtomic(function () use ($more, $address, $id, $change): array {
			if ($more) {
				$this->flRefuseTwin(self::IPS, $address, $id);
			}

			return $this->flChangeBlock(self::IPS, $id, $change);
		});

		return ToolResult::json(['ok' => true, 'changed' => $this->flDifferent($row, $change), 'block' => $this->flBlockView($now, true), 'note' => 'Times are UTC.']);
	}
}
