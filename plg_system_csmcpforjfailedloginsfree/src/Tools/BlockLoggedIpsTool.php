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

final class BlockLoggedIpsTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.block'];

	private const MAX = 50;

	public function getName(): string { return 'block_failedlogins_logged_ips'; }

	public function getDescription(): string
	{
		return 'Block the IP addresses of chosen log entries, like "Block selected IPs" on the log screen of Failed Login Attempts. For good, unless you give an end. Addresses that are blocked already are skipped. If one of them is this AI app\'s own or the server\'s, nothing is blocked. Private addresses, addresses with successful sign-ins, and any address on a site behind a proxy need confirm: true.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema(['log_ids' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'minItems' => 1, 'maxItems' => self::MAX, 'description' => 'Ids from list_failedlogins_log.']]
			+ $this->flBlockSchema('This is what happens when you leave the end out.')
			+ ['confirm' => ['type' => 'boolean', 'description' => 'true after the answer said what else would be hit.']], ['log_ids']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$ids     = $this->flIds($arguments, 'log_ids', self::MAX);
		$expires = $this->flExpiry($arguments) ?? $this->db->getNullDate();
		$reason  = $this->flReason($arguments) ?? self::MANUAL;
		$rows    = $this->db->setQuery($this->flQuery()->select($this->db->quoteName(['id', 'ip_address']))->from($this->db->quoteName(self::LOG))
			->where($this->db->quoteName('id') . ' IN (' . implode(',', $ids) . ')'))->loadAssocList('id', 'ip_address') ?: [];
		$gone    = array_values(array_diff($ids, array_keys($rows)));
		if ($gone !== []) {
			throw $this->flBad('There is no log entry with id ' . implode(', ', array_slice($gone, 0, 10)) . '.');
		}
		$new = $skipped = $ask = [];
		foreach (array_unique($rows) as $address) {
			if (str_contains((string) $address, '*') || filter_var($address, FILTER_VALIDATE_IP) === false) {
				throw $this->flBad('Log entry ' . array_search($address, $rows, true) . ' has no IP address to block.');
			}
			$address = $this->flParseAddress((string) $address);
			if ($this->flBlocksOn($address) !== []) {
				$skipped[] = $address;
				continue;
			}
			$ask   = array_merge($ask, $this->flReviewAddress($address));
			$new[] = $address;
		}
		$new = array_values(array_unique($new));
		if ($new !== [] && $this->flProxy() === 'known') {
			$ask[] = $this->flProxyText('known');
		}
		$this->flNeedConfirm($arguments, $ask);
		$done = $this->flAtomic(fn () => array_map(fn ($address) => $this->flBlockView($this->flAddBlock(self::IPS, ['ip_address' => $address, 'reason' => $reason, 'expires' => $expires]), true), $new));

		return ToolResult::json(['ok' => true, 'blocked' => $done, 'blocked_already' => $skipped] + $this->flPluginWarning() + ['note' => 'Times are UTC.']);
	}
}
