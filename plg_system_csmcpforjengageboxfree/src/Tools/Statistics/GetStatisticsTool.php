<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Statistics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;

final class GetStatisticsTool extends EngageboxToolBase
{
	public function getName(): string { return 'get_engagebox_statistics'; }

	public function getDescription(): string
	{
		return 'Counts how often EngageBox popups opened: in all, and in the last days, with the number of different visitors. For one popup also per day. Numbers only, nothing about who the visitors were.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'id'   => ['type' => 'integer', 'description' => 'One popup, with opens per day. Leave out for all popups.'],
			'days' => ['type' => 'integer', 'description' => 'The period to look at, today included: 1 to 365, default 30.'],
		]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$days  = $this->ebInt($arguments['days'] ?? 30, 'days', 1, 365);
		$rows  = isset($arguments['id']) ? [$this->ebRow($this->ebInt($arguments['id'], 'id', 1))] : array_values($this->ebRows());
		$zone  = new \DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC') ?: 'UTC');
		$today = new \DateTimeImmutable('today', $zone);
		$start = $today->modify('-' . ($days - 1) . ' days');
		$from  = $start->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
		$ids   = array_map(static fn ($r) => (int) $r['id'], $rows) ?: [0];

		$db    = $this->db;
		$q     = $db->getQuery(true)
			->select([$db->quoteName('box'), 'COUNT(*) AS opens', 'COUNT(DISTINCT ' . $db->quoteName('visitorid') . ') AS visitors'])
			->from($db->quoteName('#__rstbox_logs'))
			->where($db->quoteName('event') . ' = 1')
			->where($db->quoteName('date') . ' >= :from')
			->whereIn($db->quoteName('box'), $ids)
			->group($db->quoteName('box'))
			->bind(':from', $from);
		$recent  = $db->setQuery($q)->loadAssocList('box') ?: [];
		$total   = $this->ebOpens($ids);
		$popups  = [];
		foreach ($rows as $row) {
			$id = (int) $row['id'];
			if (!isset($arguments['id']) && !isset($total[$id]) && (int) $row['published'] !== 1) {
				continue;
			}
			$popups[] = [
				'id'              => $id,
				'name'            => $this->ebTyped($row['name']),
				'opens_kept'      => $total[$id] ?? 0,
				'opens_in_period' => (int) ($recent[$id]['opens'] ?? 0),
				'visitors_in_period' => (int) ($recent[$id]['visitors'] ?? 0),
			];
		}
		usort($popups, static fn ($a, $b) => $b['opens_in_period'] <=> $a['opens_in_period'] ?: $a['id'] <=> $b['id']);
		$options = $this->ebOptions();
		$out     = [
			'period'   => ['days' => $days, 'from' => $start->format('Y-m-d'), 'to' => $today->format('Y-m-d'), 'time_zone' => $zone->getName()],
			'counting' => (string) ($options['stats'] ?? '1') === '1' ? 'on' : 'off in the Options (a popup can have its own setting)',
			'kept_for_days' => (int) ($options['statsdays'] ?? 90),
			'popups'   => $popups,
		];

		if (isset($arguments['id'])) {
			// Per quarter of an hour, so any time zone and its clock changes come out right.
			$slot  = 'CONCAT(DATE_FORMAT(' . $db->quoteName('date') . ", '%Y-%m-%d %H:'), LPAD(15 * FLOOR(MINUTE(" . $db->quoteName('date') . ") / 15), 2, '0'))";
			$q     = $db->getQuery(true)->select(["$slot AS slot", 'COUNT(*) AS opens'])->from($db->quoteName('#__rstbox_logs'))
				->where($db->quoteName('event') . ' = 1')->where($db->quoteName('date') . ' >= :from')->where($db->quoteName('box') . ' = ' . $ids[0])
				->group('slot')->bind(':from', $from);
			$perDay = [];
			foreach ($db->setQuery($q)->loadAssocList() ?: [] as $r) {
				$day          = (new \DateTimeImmutable($r['slot'] . ':00', new \DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
				$perDay[$day] = ($perDay[$day] ?? 0) + (int) $r['opens'];
			}
			ksort($perDay);
			$out['opens_per_day'] = $perDay ?: new \stdClass();
			$out['note']          = 'Days without opens are left out.';
		}

		return ToolResult::json($out);
	}
}
