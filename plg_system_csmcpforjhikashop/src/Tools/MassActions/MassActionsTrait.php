<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\MassActions;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;

/**
 * What the mass action tools share. HikaShop keeps a mass action's triggers,
 * filters and actions serialized, each a list of {name, data}; class.massaction
 * get() unserializes them and save() serializes them again.
 *
 * HikaShop's rule for the PHP code, SQL query and HTTP request actions
 * (class.massaction getSpecialActions() / canUseSpecialActions()): only an account
 * with core.admin on the whole site (a Super User) may save them, and HikaShop
 * strips them when a non-Super-User runs a mass action from a listing button.
 */
trait MassActionsTrait
{
	/** A mass action's triggers / filters / actions for output, secrets masked (inside hkRun()). */
	protected function hkMassActionOut(object $m): array
	{
		$out = [];

		foreach (['triggers', 'filters', 'actions'] as $part) {
			$list = $m->{'massaction_' . $part} ?? [];
			$out[$part] = [];

			foreach (\is_array($list) ? $list : [] as $item) {
				$item = (object) $item;
				$out[$part][] = ['name' => (string) ($item->name ?? ''), 'data' => $this->hkMaskParams(json_decode((string) json_encode($item->data ?? []), true))];
			}
		}

		return $out;
	}

	/**
	 * A list of {name, data} from the arguments, as HikaShop's form builds it
	 * (class.massaction _retreiveData(): objects with a name and a data array).
	 *
	 * @return array<int, \stdClass>
	 */
	protected function hkMassActionList(mixed $val, string $part): array
	{
		if (!\is_array($val)) {
			throw new \InvalidArgumentException($part . ' must be a list of {"name": ..., "data": {...}}.');
		}

		if (\count($val) > 30) {
			throw new \InvalidArgumentException($part . ': at most 30 entries.');
		}

		$out = [];

		foreach (array_values($val) as $i => $item) {
			$item = (array) $item;
			$name = (string) ($item['name'] ?? '');

			if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,59}$/', $name)) {
				throw new \InvalidArgumentException($part . '[' . $i . '].name must be the name of a HikaShop mass action ' . rtrim($part, 's') . ' (letters, digits, _).');
			}

			$data = $item['data'] ?? [];

			if (!\is_array($data) && !\is_object($data)) {
				throw new \InvalidArgumentException($part . '[' . $i . '].data must be an object.');
			}

			$data = json_decode((string) json_encode($data), true);
			$this->hkMassActionDepth($data, $part . '[' . $i . '].data');

			foreach ($this->hkMassActionStrings($data) as $s) {
				if ($this->hkIsMasked($s)) {
					throw new \InvalidArgumentException($part . '[' . $i . '].data holds a masked value ("••••"); send the real value.');
				}
			}

			$out[$i] = (object) ['name' => $name, 'data' => $data];
		}

		return $out;
	}

	private function hkMassActionDepth(mixed $v, string $where, int $depth = 0): void
	{
		if ($depth > 6) {
			throw new \InvalidArgumentException($where . ' is nested too deeply.');
		}

		if (\is_array($v)) {
			foreach ($v as $k => $x) {
				if (!\is_int($k) && !preg_match('/^[A-Za-z0-9_\-. ]{1,100}$/', (string) $k)) {
					throw new \InvalidArgumentException($where . ': "' . $k . '" is not a setting name.');
				}

				$this->hkMassActionDepth($x, $where, $depth + 1);
			}
		} elseif (\is_string($v) && \strlen($v) > 65535) {
			throw new \InvalidArgumentException($where . ': a value is longer than 64 KB.');
		}
	}

	private function hkMassActionStrings(mixed $v): array
	{
		if (\is_string($v)) {
			return [$v];
		}

		$out = [];

		foreach (\is_array($v) ? $v : [] as $x) {
			array_push($out, ...$this->hkMassActionStrings($x));
		}

		return $out;
	}

	/**
	 * Saving, running and copying mass actions: Super Users only.
	 *
	 * HikaShop keeps its PHP code, SQL query and HTTP request actions to Super Users, but other
	 * actions reach as far: "changeGroup" adds users to any Joomla group (Super Users included),
	 * and "updateValues" in its "operation" mode puts the value into its SQL as written. Its
	 * filters build SQL from their data too. So the whole mass action engine, which a Super User
	 * can use to change any table, stays with Super Users here. Reading, deleting and clearing
	 * the history follow HikaShop's own rule (core.admin on HikaShop).
	 */
	protected function hkMassActionSuperUserGuard(User $actor, string $doing): ?string
	{
		if (!$actor->authorise('core.admin')) {
			return 'Only a Super User may ' . $doing . ' HikaShop mass actions: their actions can change any table, add users to any '
				. 'Joomla group and run SQL, so MCP for HikaShop keeps the engine with Super Users. Reading and deleting them needs '
				. 'core.admin on HikaShop.';
		}

		return null;
	}

	/** HikaShop's internal mass action tables (#__users and the link tables) are never offered by its own form. */
	protected function hkMassActionTableIsInternal(string $table): bool
	{
		$t = hikashop_get('helper.massaction-relation')->table($table);

		return $t === null || !empty($t->internal);
	}
}
