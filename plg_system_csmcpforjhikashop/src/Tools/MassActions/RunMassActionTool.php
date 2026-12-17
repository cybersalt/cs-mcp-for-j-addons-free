<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\MassActions;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * The mass action screen's "Process" button (controllers/massaction.php process()
 * → class.massaction process()), and a dry run that only applies the filters, the
 * way the screen's "count results" link does.
 */
final class RunMassActionTool extends AbstractTool
{
	use HikashopBootTrait;
	use MassActionsTrait;

	public function getName(): string { return 'run_hikashop_mass_action'; }

	public function getDescription(): string
	{
		return 'Run a saved HikaShop mass action now, as its "Process" button: its filters pick the records (or give ids to run it on '
			. 'those records only), then its actions run on them (change values, statuses, categories, send e-mails, export…). '
			. 'dry_run: true only applies the filters and returns how many records (and the first ids) the actions would touch; its actions '
			. 'do not run (filters added by other HikaShop plugins run their own code). A real run needs confirm: true and cannot be undone. '
			. 'Super Users only (dry runs too): a mass action can change any table, add users to any Joomla group and run SQL.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'      => ['type' => 'integer', 'description' => 'The massaction_id.'],
				'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Run on these records of its table only (at most 500); leave out to let its filters choose.'],
				'dry_run' => ['type' => 'boolean', 'description' => 'Count what the filters pick; change nothing.'],
				'confirm' => ['type' => 'boolean', 'description' => 'Needed for a real run.'],
			],
			'required'             => ['id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => true]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$id  = (int) ($arguments['id'] ?? 0);
		$ids = !empty($arguments['ids']) ? $this->hkIds($arguments, 'ids', 500) : [];
		$dry = !empty($arguments['dry_run']);

		if (!$dry && empty($arguments['confirm'])) {
			throw new \InvalidArgumentException('A real run changes records and cannot be undone: send confirm: true (or dry_run: true to see what it would touch).');
		}

		return $this->hkExec($actor, 'massaction', 'manage', function () use ($id, $ids, $dry, $actor): array {
			// The filters build SQL from their saved data, so a dry run is held to the same rule.
			if ($err = $this->hkMassActionSuperUserGuard($actor, 'run (or dry-run)')) {
				return ['ok' => false, 'error' => $err . ' Nothing was run.'];
			}

			$class = $this->hkClass('massaction');
			$m     = $id > 0 ? $class->get($id) : null;

			if (!$m) {
				return ['ok' => false, 'error' => 'No mass action ' . $id . '.'];
			}

			if ($this->hkMassActionTableIsInternal((string) $m->massaction_table)) {
				return ['ok' => false, 'error' => 'Mass action ' . $id . ' works on an internal HikaShop table (' . $m->massaction_table . '), which HikaShop\'s own form never offers. Nothing was run.'];
			}

			if ($dry) {
				return $this->dryRun($m, $ids);
			}

			$elements = $ids;
			$class->report = [];

			ob_start();

			try {
				$class->process($m, $elements);
			} finally {
				$html = (string) ob_get_clean();
			}

			$text = trim(preg_replace('/\s+/', ' ', strip_tags(str_replace(['<br', '</tr>', '</p>'], ["\n<br", "\n</tr>", "\n</p>"], $html))));

			return [
				'ok'        => true,
				'id'        => $id,
				'table'     => $m->massaction_table,
				'report'    => array_values(array_filter(array_map(static fn ($r) => \is_scalar($r) ? trim(strip_tags((string) $r)) : null, (array) $class->report))),
				'output'    => mb_substr($text, 0, 20000),
				'truncated' => mb_strlen($text) > 20000,
			];
		}, true);
	}

	/** The filter half of class.massaction process(): no actions, no "done" list written. Inside hkRun(). */
	private function dryRun(object $m, array $ids): array
	{
		\Joomla\CMS\Plugin\PluginHelper::importPlugin('hikashop');
		$app      = \Joomla\CMS\Factory::getApplication();
		$relation = hikashop_get('helper.massaction-relation');
		$table    = strtolower((string) $m->massaction_table);
		$desc     = $relation->table($m->massaction_table);
		$alias    = $desc !== null ? $relation->alias($m->massaction_table) : 'hk_' . $table;
		$from     = $desc !== null ? $relation->sqlTable($m->massaction_table) : '#__hikashop_' . $table;
		$idCol    = $desc !== null ? $desc->id : $table . '_id';
		$eventKey = $desc !== null ? $relation->eventKey($m->massaction_table) : ucfirst($table);

		$query         = new \HikaShopQuery();
		$query->select = $alias . '.*';
		$query->from   = $from . ' as ' . $alias;
		$elements      = [];
		$notes         = [];

		foreach ((array) $m->massaction_filters as $filter) {
			if (\is_object($filter) && !empty($filter->name)) {
				$query->filters[] = $filter->name;
			}
		}

		$types = hikashop_get('helper.massaction-type');

		ob_start();

		try {
			foreach ((array) $m->massaction_filters as $k => $filter) {
				if (!\is_object($filter) || empty($filter->name)) {
					continue;
				}

				if ($types->handles($m->massaction_table, $filter->name)) {
					$said = $types->apply($m->massaction_table, $filter->name, $elements, $query, $filter->data, $k);

					if ($said !== null) {
						$notes[] = $said;
					}

					continue;
				}

				$notes = array_merge($notes, $app->triggerEvent('onProcess' . $eventKey . 'MassFilter' . $filter->name, [&$elements, &$query, &$filter->data, $k]));
			}
		} finally {
			ob_end_clean();
		}

		$already = 0;

		if (!empty($m->massaction_once)) {
			$already = $this->db->setQuery('SELECT COUNT(*) FROM #__hikashop_massaction_processed WHERE massaction_id = ' . (int) $m->massaction_id)->loadResult();
			$query->leftjoin['massaction_processed'] = '#__hikashop_massaction_processed AS hk_done ON hk_done.element_id = ' . $alias . '.' . $idCol
				. ' AND hk_done.element_type = ' . $this->db->quote($table) . ' AND hk_done.massaction_id = ' . (int) $m->massaction_id;
			$query->where[] = 'hk_done.massaction_id IS NULL';
		}

		if ($ids !== []) {
			$query->where[] = $alias . '.' . $idCol . ' IN (' . implode(',', $ids) . ')';
		}

		if (\is_array($elements) && $elements !== []) {
			// A filter picked the records itself (CSV list and the like).
			$count = \count($elements);
			$first = array_slice(array_map(static fn ($e) => \is_object($e) ? ($e->$idCol ?? null) : $e, $elements), 0, 20);
		} else {
			$count = (int) $query->count($alias . '.' . $idCol);
			$query->select = [$alias . '.' . $idCol];
			$query->start  = 0;
			$query->value  = 20;
			$first         = array_map(static fn ($r) => (int) $r->$idCol, $query->execute() ?: []);
		}

		return [
			'ok'                  => true,
			'dry_run'             => true,
			'id'                  => (int) $m->massaction_id,
			'table'               => $m->massaction_table,
			'would_touch'         => $count,
			'first_ids'           => $first,
			'actions'             => array_map(static fn ($a) => \is_object($a) ? ($a->name ?? '') : '', array_values((array) $m->massaction_actions)),
			'already_handled'     => (int) $already,
			'filter_notes'        => array_values(array_filter(array_map(static fn ($r) => \is_scalar($r) ? trim(strip_tags((string) $r)) : null, $notes))),
		];
	}
}
