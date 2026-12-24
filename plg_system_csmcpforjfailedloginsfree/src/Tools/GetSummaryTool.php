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

final class GetSummaryTool extends FailedloginsToolBase
{
	public function getName(): string { return 'get_failedlogins_summary'; }

	public function getDescription(): string
	{
		return 'Totals from the Failed Login Attempts log over the last days: how many sign-ins failed, why, on the site or in the administrator, per day (per month too for more than 31 days), and how many addresses they came from; plus the blocks in force. With include_personal_data also the addresses and user names with the most failures; a name that no account has is withheld, because it can be a password typed in the wrong box.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema([
			'days'                  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365, 'description' => 'Default 30.'],
			'include_personal_data' => ['type' => 'boolean', 'description' => 'true to add the 10 IP addresses and the 10 user names with the most failed attempts.'],
		]);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$db       = $this->db;
		$days     = $this->flInt($arguments, 'days', 1, 365) ?? 30;
		$personal = $this->flBool($arguments, 'include_personal_data') === true;
		$from     = $this->flCutoff($days);
		$recent   = $db->quoteName('datetime') . ' >= ' . $db->quote($from);
		$words    = array_flip(self::STATUS);
		$results  = array_fill_keys(array_keys(self::STATUS), 0);
		$sides    = ['administrator' => 0, 'site' => 0];
		foreach ($db->setQuery($this->flQuery()->select([$db->quoteName('status'), $db->quoteName('where'), 'COUNT(*) AS ' . $db->quoteName('n')])->from($db->quoteName(self::LOG))
			->where($recent)->group($db->quoteName(['status', 'where'])))->loadAssocList() ?: [] as $row) {
			$name           = $words[$row['status']] ?? 'other';
			$results[$name] = ($results[$name] ?? 0) + (int) $row['n'];
			if (!in_array($row['status'], self::NOT_FAILED, true)) {
				$side         = $this->flSide((string) $row['where']);
				$sides[$side] = ($sides[$side] ?? 0) + (int) $row['n'];
			}
		}
		$perDay = $db->setQuery($this->flQuery()->select(['DATE(' . $db->quoteName('datetime') . ') AS ' . $db->quoteName('day'), 'COUNT(*) AS ' . $db->quoteName('failed')])->from($db->quoteName(self::LOG))
			->where([$recent, $this->flFailedSql()])->group($db->quoteName('day'))->order($db->quoteName('day') . ' DESC'), 0, 31)->loadAssocList('day', 'failed') ?: [];
		// Longer than a month: the days would be cut off, so the months are given too.
		$perMonth = $days <= 31 ? [] : ($db->setQuery($this->flQuery()->select(['LEFT(' . $db->quoteName('datetime') . ', 7) AS ' . $db->quoteName('month'), 'COUNT(*) AS ' . $db->quoteName('failed')])->from($db->quoteName(self::LOG))
			->where([$recent, $this->flFailedSql()])->group($db->quoteName('month'))->order($db->quoteName('month') . ' DESC'))->loadAssocList('month', 'failed') ?: []);
		$out = [
			'days'             => $days,
			'since'            => $from,
			'failed'           => array_sum($sides),
			'failed_on'        => $sides,
			'results'          => $results,
			'failed_per_day'   => array_map('intval', $perDay),
			'failed_per_month' => $days > 31 ? array_map('intval', $perMonth) : null,
			'failing_addresses' => (int) $db->setQuery($this->flQuery()->select('COUNT(DISTINCT ' . $db->quoteName('ip_address') . ')')->from($db->quoteName(self::LOG))
				->where([$recent, $this->flFailedSql(), $db->quoteName('ip_address') . " <> ''"]))->loadResult(),
			'log_entries_in_all' => $this->flCount(self::LOG),
			'blocked_now'      => ['addresses' => $this->flCount(self::IPS, [$this->flActiveSql()]), 'accounts' => $this->flCount(self::USERS, [$this->flActiveSql()])],
		];
		if ($days <= 31) {
			unset($out['failed_per_month']);
		} else {
			$out['about_days'] = 'failed_per_day has the last 31 days with a failed attempt at most; failed_per_month covers all ' . $days . ' days.';
		}
		if ($personal) {
			$top = fn (string $column): array => $db->setQuery($this->flQuery()->select([$db->quoteName($column), 'COUNT(*) AS ' . $db->quoteName('failed'), 'COUNT(DISTINCT NULLIF(' . $db->quoteName('ip_address') . ", '')) AS " . $db->quoteName('addresses')])->from($db->quoteName(self::LOG))
				->where([$recent, $this->flFailedSql(), $db->quoteName($column) . " <> ''"])->group($db->quoteName($column))->order($db->quoteName('failed') . ' DESC, ' . $db->quoteName($column)), 0, 10)->loadAssocList() ?: [];
			$out['top_addresses'] = array_map(static fn ($r) => ['ip_address' => $r['ip_address'], 'failed' => (int) $r['failed']], $top('ip_address'));
			$names                = $top('username');
			$show                 = $this->flShowableNames($names);
			$out['top_usernames'] = array_map(static fn ($r) => (isset($show[mb_strtolower((string) $r['username'])]) ? ['username' => $r['username']] : ['username' => null, 'username_withheld' => true]) + ['failed' => (int) $r['failed'], 'from_addresses' => (int) $r['addresses']], $names);
			$out['note']          = self::LOG_NOTE;
			if (($why = $this->flWithheldNote($out['top_usernames'])) !== null) {
				$out['withheld'] = $why;
			}
		} else {
			$out['note'] = 'Times are in the site\'s time zone. include_personal_data: true adds the addresses and user names with the most failures.';
		}

		return ToolResult::json($out);
	}
}
