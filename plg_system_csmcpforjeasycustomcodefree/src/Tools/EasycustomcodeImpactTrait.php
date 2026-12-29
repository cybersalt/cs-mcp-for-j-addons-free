<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;

/**
 * One place that decides which change needs a yes.
 *
 * It compares what the site prints before and after, whatever the tool: a code that starts
 * or stops, other code, another place, other pages, another order, and stored text that is
 * lost for good. ecApply() is the only way to write.
 */
trait EasycustomcodeImpactTrait
{
	/**
	 * The assets the site prints, in page order: id => [payload, slot, reach].
	 * The free edition prints the first published asset of each type and position.
	 */
	protected function ecRunning(array $rows): array
	{
		$pro  = $this->ecRunsAsPro();
		$seen = [];
		$out  = [];
		foreach ($rows as $row) {
			$slot = $row['type'] . '/' . $row['position'];
			if ($row['published'] !== 1 || (!$pro && isset($seen[$slot]))) {
				continue;
			}
			$seen[$slot] = true;
			if ($this->ecPayload($row) !== '' && in_array($row['position'], self::POSITIONS[$row['type']] ?? [], true)) {
				$out[$row['id']] = ['payload' => $this->ecServed($row), 'slot' => $slot, 'reach' => $this->ecReach($row), 'rules' => $pro ? $this->ecRules($row['rules'] ?? '') : []];
			}
		}

		return $out;
	}

	/**
	 * What this change does to the site and to the stored codes.
	 *
	 * @return array{site: string[], lost: string[], touches: int[]}  texts for the question and the answer, and the ids whose scripts start or change
	 */
	protected function ecImpact(array $before, array $after): array
	{
		$old     = $this->ecRunning($before);
		$new     = $this->ecRunning($after);
		$site    = [];
		$lost    = [];
		$touches = [];
		foreach ($new as $id => $now) {
			$row = $after[$id];
			$was = $old[$id] ?? null;
			if ($was === null) {
				$from      = $this->ecHosts($row);
				$site[]    = 'Starts to run: ' . $this->ecName($row) . ', ' . $this->ecPlace($row) . ' (' . $this->ecSize($now['payload']) . '), ' . $now['reach'] . ', for every visitor.'
					. ($from === [] ? '' : ' It names these other servers: ' . implode(', ', $from) . '.');
				$touches[] = $id;
				continue;
			}
			$parts = [];
			if ($was['payload'] !== $now['payload']) {
				$parts[] = 'other code (' . $this->ecSize($now['payload']) . ' instead of ' . $this->ecSize($was['payload']) . ')';
				$added   = array_diff($this->ecHosts($row), $this->ecHosts($before[$id]));
				if ($added !== []) {
					$parts[] = 'it now also names these other servers: ' . implode(', ', $added);
				}
			}
			if ($was['slot'] !== $now['slot']) {
				$parts[] = $this->ecPlace($row) . ' instead of ' . $this->ecPlace($before[$id]);
			}
			if ($was['rules'] !== $now['rules']) {
				$parts[] = $now['reach'] . ', instead of ' . $was['reach'];
			}
			if ($parts !== []) {
				$site[]    = 'Changes on the site: ' . $this->ecName($row) . ' (' . self::TYPE_WORDS[$row['type']] . '): ' . implode('; ', $parts) . '.';
				$touches[] = $id;
			}
		}
		foreach (array_diff_key($old, $new) as $id => $was) {
			$site[] = 'Stops running: ' . $this->ecName($before[$id]) . ', ' . $this->ecPlace($before[$id]) . ', which now runs ' . $was['reach'] . '.';
		}
		$site = array_merge($site, $this->ecOrderChanges($old, $new, $after), $this->ecNextInLine($before, $after, array_keys(array_diff_key($new, $old))));

		foreach ($before as $id => $row) {
			$next = $after[$id] ?? null;
			if ($row['code'] !== '' && ($next === null || $next['code'] !== $row['code'])) {
				$lost[] = 'The stored code of ' . $this->ecName($row) . ' (' . $this->ecSize($row['code']) . ') is ' . ($next === null ? 'deleted' . $this->ecWithRules($row) : 'replaced') . ' for good; Easy Custom Code keeps no old versions.';
			} elseif ($next === null) {
				$lost[] = ucfirst($this->ecName($row)) . ', which holds no code, is deleted' . $this->ecWithRules($row) . '.';
			}
		}
		if ($lost !== []) {
			$lost[] = 'To keep a copy, read it first with get_easycustomcode_asset.';
		}
		foreach ($touches as $id) {
			if (!isset($after[$id]['fresh']) && $this->ecFile($after[$id]) === 'changed') {
				$site[] = 'Look at ' . $this->ecName($after[$id]) . ' first: ' . $this->ecFileWrong($after[$id]) . '. rebuild_easycustomcode_files writes it again.';
			}
			foreach ($this->ecFindings($after[$id]) as $finding) {
				$site[] = 'Look at ' . $this->ecName($after[$id]) . ' first: ' . $finding;
			}
		}
		if (array_filter($touches, fn ($id) => $this->ecHasScript($after[$id])) !== []) {
			$site[] = 'Scripts run in the browser of everybody who opens those pages, signed-in administrators too, with that person\'s rights. These tools do not test what a script does. ' . self::HIDDEN_SERVERS;
		}
		if ($site !== [] && ($why = $this->ecSilent()) !== null) {
			$site[] = $why . ', so this takes effect once that is put right.';
		}

		return ['site' => $site, 'lost' => $lost, 'touches' => $touches];
	}

	/** ", with its page rules (...)" for an asset that goes away */
	private function ecWithRules(array $row): string
	{
		$rules = $this->ecRules($row['rules'] ?? '');
		$parts = array_filter(['only on: ' => $this->ecEntries($rules, 'include'), 'never on: ' => $this->ecEntries($rules, 'exclude')]);

		return $parts === [] ? '' : ' with its page rules (' . implode('; ', array_map(static fn ($word, $list) => $word . implode('; ', $list), array_keys($parts), $parts)) . ')';
	}

	/** The free edition runs one code per place, so the next published one starts when the first one stops. */
	private function ecNextInLine(array $before, array $after, array $started): array
	{
		$stopped = array_keys(array_filter($before, static fn ($row) => $row['published'] === 1 && ($after[$row['id']]['published'] ?? 0) !== 1));
		$next    = array_filter($started, static fn ($id) => ($before[$id] ?? null) === $after[$id]);
		if ($this->ecRunsAsPro() || $stopped === [] || $next === []) {
			return [];
		}
		$slots = array_map(static fn ($id) => $after[$id]['type'] . '/' . $after[$id]['position'], $next);
		$line  = array_keys(array_filter($after, static fn ($row) => $row['published'] === 1 && in_array($row['type'] . '/' . $row['position'], $slots, true)));
		$all   = array_merge(array_values(array_intersect($stopped, array_keys($after))), $line);

		return ['Asset ' . implode(', ', $next) . ' starts because asset ' . implode(', ', $stopped) . ' stops: the free edition runs the first published code of each type and position. To have none of them run, switch them off in one call: set_easycustomcode_state with ids [' . implode(', ', $all) . '] and published: false.'];
	}

	/** Does this change do nothing but switch codes off or delete them? */
	private function ecOnlyStops(array $before, array $after): bool
	{
		if (array_keys($after) !== array_values(array_intersect(array_keys($before), array_keys($after)))) {
			return false;
		}
		foreach ($after as $id => $row) {
			if (!isset($before[$id]) || array_replace($row, ['published' => 0]) !== array_replace($before[$id], ['published' => 0]) || $row['published'] > $before[$id]['published']) {
				return false;
			}
		}

		return true;
	}

	/** Codes in the same place that change order: later ones win or depend on earlier ones. */
	private function ecOrderChanges(array $old, array $new, array $after): array
	{
		$lists = static function (array $runs, array $other): array {
			$slots = [];
			foreach ($runs as $id => $run) {
				if (isset($other[$id]) && $other[$id]['slot'] === $run['slot']) {
					$slots[$run['slot']][] = $id;
				}
			}

			return $slots;
		};
		$out    = [];
		$before = $lists($old, $new);
		foreach ($lists($new, $old) as $slot => $ids) {
			if ($ids !== $before[$slot]) {
				$out[] = 'Changes on the site: the order of ' . $this->ecPlace($after[$ids[0]]) . ' becomes asset ' . implode(', ', $ids) . ' instead of ' . implode(', ', $before[$slot]) . '.';
			}
		}

		return $out;
	}

	/**
	 * Ask when needed, write, read back. New assets have an id below 0 in $after, in the
	 * order in which $write makes them; $write returns the ids of the new assets.
	 *
	 * @param   string[]  $ask      other questions of the tool
	 * @param   string[]  $remarks  said with the question, but no reason to ask
	 *
	 * @return  array{site: string[], lost: string[], rows: array, ids: int[], running: array}
	 */
	protected function ecApply(array $arguments, array $before, array $after, callable $write, array $ask = [], array $remarks = []): array
	{
		$impact = $this->ecImpact($before, $after);
		$stops  = $this->ecOnlyStops($before, $after);
		foreach ($after as $id => $row) {
			// Storing a script, starting one and changing a running one need the same right.
			// Switching off is always allowed, also when the next code in line then starts.
			if (!$stops && (in_array($id, $impact['touches'], true) || !isset($before[$id]) || $before[$id]['code'] !== $row['code'] || $before[$id]['type'] !== $row['type'])) {
				$this->ecRequireRaw($row);
			}
		}
		$ask = array_merge($impact['site'], $impact['lost'], $ask);
		$this->ecNeedConfirm($arguments, $ask === [] ? [] : array_merge($ask, $remarks));
		if ($this->ecRows() !== $before) {
			throw $this->ecBad('Somebody else changed Easy Custom Code at the same moment. Read it again and repeat.');
		}
		// From here to the end of the call nobody can say "nothing was changed" any more.
		$this->ecWatch('saving', null, true);
		try {
			$ids = array_values($write() ?? []);
			$this->ecWatch('checking what was saved', null, true);
			$now = $this->ecRows();
			// A preview of an asset that is changed now shows an old state, and its file is not needed any more.
			$this->ecTidyPreviews(array_keys(array_filter($before, static fn ($row) => ($after[$row['id']] ?? null) !== $row)));
		} catch (McpException $e) {
			throw $e;
		} catch (\Throwable $e) {
			throw new \RuntimeException('there was an error while saving: ' . rtrim(mb_substr(trim(explode("\n", $e->getMessage())[0]), 0, 300), '. ') . '. ' . static::AFTER_STOP, 0, $e);
		}
		$want = [];
		foreach ($after as $id => $row) {
			if ($id < 0) {
				$id = (int) array_shift($ids);
			}
			$want[$id] = $row;
		}
		$new = array_values(array_diff(array_keys($want), array_keys($before)));
		if (array_keys($want) !== array_keys($now)) {
			throw new \RuntimeException('the assets are not stored in the way that was asked. Look at them with list_easycustomcode_assets.');
		}
		foreach ($want as $id => $row) {
			foreach (['title', 'type', 'position', 'code', 'compiled', 'rules', 'published'] as $key) {
				if ($now[$id][$key] !== $row[$key]) {
					throw new \RuntimeException('asset ' . $id . ' was saved, but its ' . $key . ' is not stored as sent. Look at it with get_easycustomcode_asset.');
				}
			}
		}

		// A file that could not be written again still goes out as it was.
		foreach ($want as $id => $row) {
			if (isset($row['fresh'], $before[$id]) && $this->ecFile($now[$id]) === 'changed') {
				$impact['site']   = array_values(array_filter($impact['site'], fn ($text) => !str_starts_with($text, 'Changes on the site: ' . $this->ecName($row) . ' (')));
				$impact['site'][] = ucfirst($this->ecName($row)) . ' was saved, but ' . $this->ecFileWrong($now[$id]) . ', because that file could not be written.';
			}
		}

		return ['site' => $impact['site'], 'lost' => array_values(array_filter($impact['lost'], static fn ($text) => !str_starts_with($text, 'To keep a copy'))), 'rows' => $now, 'ids' => $new, 'running' => $this->ecRunning($now)];
	}

	/** The part of an answer that says what changed on the site. */
	protected function ecOutcome(array $done): array
	{
		$out = ['on_the_site' => $done['site'] === [] ? 'Nothing changes for visitors.' : $done['site']];
		if ($done['lost'] !== []) {
			$out['gone'] = $done['lost'];
		}
		if (($notes = $this->ecAfterwards($done['site'] !== [])) !== []) {
			$out['notes'] = $notes;
		}

		return $out;
	}
}
