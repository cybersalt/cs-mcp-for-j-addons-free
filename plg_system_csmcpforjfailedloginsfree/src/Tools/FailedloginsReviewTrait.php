<?php
/**
 * @package     MCP for Failed Login Attempts
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Utilities\IpHelper;

/**
 * The questions before a change that shuts out more people or deletes more of the log.
 *
 * Every tool that writes options goes through flSaveOptions(), so they all ask the same
 * way, with the old and the new values. What only gets milder and deletes nothing is not
 * asked about here.
 */
trait FailedloginsReviewTrait
{
	/**
	 * Ask when needed, write the options, read them back.
	 *
	 * @param   array  $change  stored option => new value
	 * @param   array  $ask     other questions of the tool
	 *
	 * @return  string[]  the options that have another value now
	 */
	protected function flSaveOptions(array $arguments, array $change, array $ask = []): array
	{
		$stored = $this->flStored();
		$this->flNeedConfirm($arguments, array_merge($ask, $this->flReviewOptions($stored, $change)));
		$this->flWriteSettings($change);
		$now   = $this->flStored();
		$value = fn (array $from, string $key): mixed => array_key_exists($key, self::RUNS_AS) ? $this->flValue($from, $key) : (string) ($from[$key] ?? '');

		return array_values(array_filter(array_keys($change), static fn ($key) => $value($stored, $key) !== $value($now, $key)));
	}

	/** @return string[] what these new values would delete, and whom they would shut out */
	protected function flReviewOptions(array $stored, array $change): array
	{
		$after = array_replace($stored, $change);

		return array_merge($this->flDeletesMore($stored, $after), $this->flLocksOutMore($stored, $after));
	}

	/** @return string[] log entries that the daily clean-up removes only because of the change */
	private function flDeletesMore(array $stored, array $after): array
	{
		// 0 days means the clean-up removes nothing.
		$days = fn (array $from): int => $this->flValue($from, 'log_retention_enabled') ? max(0, (int) $this->flValue($from, 'log_retention_days')) : 0;
		$old  = $days($stored);
		$new  = $days($after);
		if ($new === 0 || ($old > 0 && $new >= $old)) {
			return [];
		}
		$more = max(0, $this->flCount(self::LOG, $this->flOlderThan($new)) - ($old > 0 ? $this->flCount(self::LOG, $this->flOlderThan($old)) : 0));

		return ['Log entries would be deleted for good once they are ' . $new . ' days old, instead of ' . ($old > 0 ? $old . ' days' : 'being kept') . '. At the next daily clean-up that is ' . $more . ' entr' . ($more === 1 ? 'y' : 'ies') . ' more than now.'];
	}

	/** @return string[] how automatic lockout gets stricter */
	private function flLocksOutMore(array $stored, array $after): array
	{
		$rules = function (array $from): array {
			$on     = $this->flIsPro() && $this->flValue($from, 'enable_firewall');
			$method = $this->flValue($from, 'lockout_method');
			$length = (int) $this->flValue($from, 'lockout_duration_minutes');

			return [
				'address'  => $on && in_array($method, ['ip', 'both'], true),
				'account'  => $on && in_array($method, ['user', 'both'], true),
				'attempts' => max(1, (int) $this->flValue($from, 'lockout_threshold')),
				'window'   => max(0, (int) $this->flValue($from, 'tracking_window_minutes')),
				'length'   => $length <= 0 ? PHP_INT_MAX : $length,
			];
		};
		$old = $rules($stored);
		$new = $rules($after);
		if (!$new['address'] && !$new['account']) {
			return [];
		}
		$parts = [];
		if (!$old['address'] && !$old['account']) {
			$parts[] = $this->flValue($stored, 'enable_firewall') ? 'it starts to block; with the stored method it blocks nobody' : 'it is on instead of off';
		} else {
			if ($new['address'] && !$old['address']) {
				$parts[] = 'it blocks addresses too, not only accounts';
			}
			if ($new['account'] && !$old['account']) {
				$parts[] = 'it locks accounts too, not only addresses';
			}
			if ($new['attempts'] < $old['attempts']) {
				$parts[] = 'it takes ' . $new['attempts'] . ' failed attempt' . ($new['attempts'] === 1 ? '' : 's') . ' instead of ' . $old['attempts'];
			}
			if ($new['window'] > $old['window']) {
				$parts[] = 'the attempts of the last ' . $this->flSpan($new['window']) . ' count instead of the last ' . $this->flSpan($old['window']);
			}
			if ($new['length'] > $old['length']) {
				$parts[] = 'people stay locked out ' . ($new['length'] === PHP_INT_MAX ? 'for good' : 'for ' . $this->flSpan($new['length'])) . ' instead of ' . $this->flSpan($old['length']);
			}
			// Logging more can make it count what it could not see before.
			$same   = ['lockout_method' => $this->flValue($after, 'lockout_method')];
			$closed = array_diff($this->flLockoutGaps(array_replace($stored, $same)), $this->flLockoutGaps($after));
			if ($closed !== []) {
				$parts[] = 'it counts attempts that it misses now (' . implode(', ', $closed) . ')';
			}
		}
		if ($parts === []) {
			return [];
		}
		$ask = ['Automatic lockout gets stricter: ' . implode('; ', $parts) . '. Whoever fails ' . $new['attempts'] . ' time' . ($new['attempts'] === 1 ? '' : 's') . ' within ' . $this->flSpan($new['window'])
			. ' is then locked out ' . ($new['length'] === PHP_INT_MAX ? 'until somebody removes the block' : 'for ' . $this->flSpan($new['length'])) . ', also people who mistype, and you.'];
		if ($new['address']) {
			$ask[] = 'One address can stand for many visitors, such as an office or a mobile network; they are all shut out together.';
			$proxy = $this->flProxy();
			if ($proxy !== null) {
				$ask[] = $this->flProxyText($proxy) . ($proxy === 'known' ? ' So automatic lockout blocks the proxy\'s address and not the visitor who failed.' : '');
			}
		}
		if ($new['account'] && !$old['account']) {
			$note  = $this->flLockNote();
			$ask[] = 'Anybody who knows a user name can get that account locked by typing wrong passwords, also a Super User\'s.' . ($note !== null ? ' ' . $note : '');
		}

		return $ask;
	}

	/** The question when a block or lock lasts longer, or is in force again. */
	protected function flReviewLonger(string $what, array $row, string $expires): array
	{
		$until = fn (?string $date): string => ($end = $this->flDate($date)) === null ? 'for good' : 'until ' . $end;
		if (!$this->flIsActive($row)) {
			return [$what . ' ended ' . $this->flDate($row['expires']) . ' and would be in force again ' . $until($expires) . ' (UTC).'];
		}

		return $this->flEndsSooner($expires, $row['expires']) ? [$what . ' would last ' . $until($expires) . ' instead of ' . $until($row['expires']) . ' (UTC).'] : [];
	}

	/** Minutes in words. */
	protected function flSpan(int $minutes): string
	{
		$days = (int) round($minutes / 1440);

		return $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ($minutes >= 1440 ? ' (about ' . $days . ' day' . ($days === 1 ? '' : 's') . ')' : '');
	}

	/**
	 * Is there a proxy between the visitors and this site? "known": Joomla reads the visitor's
	 * address from it. "hidden": Joomla only sees the proxy. Null: no sign of one.
	 */
	protected function flProxy(): ?string
	{
		$server  = Factory::getApplication()->getInput()->server;
		$direct  = (string) $server->getString('REMOTE_ADDR', '');
		$visitor = (string) IpHelper::getIp();
		if ($direct !== '' && $visitor !== '' && $visitor !== $direct) {
			return 'known';
		}
		foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_CLIENT_IP', 'HTTP_FORWARDED'] as $header) {
			if ((string) $server->getString($header, '') !== '') {
				return 'hidden';
			}
		}

		return null;
	}

	protected function flProxyText(string $proxy): string
	{
		if ($proxy === 'known') {
			return 'This site is behind a proxy. The log holds the proxy\'s address, not the visitor\'s, while blocks are compared with the visitor\'s.';
		}

		return 'Visitors seem to come through a proxy, and Joomla sees only the proxy\'s address'
			. ((int) Factory::getApplication()->get('behind_loadbalancer', 0) === 1 ? '' : ' ("Behind Load Balancer" in Joomla\'s Global Configuration is off)')
			. '. Then many visitors, or all of them, have the same address: one block shuts out all of them.';
	}
}
