<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * Lists one Proclaim record type through Proclaim's own admin list model, so
 * its campus/access filter (CwmlocationHelper::applySecurityFilter) and its
 * ordering whitelist (CwmdbHelper::orderByWhitelisted) apply. Without
 * Access Administration Interface only published and archived rows are
 * listed, as Proclaim's REST API does.
 */
abstract class ListRecordsBase extends AbstractTool
{
	use ProclaimBootTrait;
	use RecordToolTrait;

	public function getDescription(): string
	{
		$t = $this->t();

		return 'List Proclaim ' . $t['label'] . ' records, newest or Proclaim\'s default order first, with paging (limit, offset). '
			. 'Filters: ' . implode(', ', array_keys($t['filters'])) . ', state (published, unpublished, archived, trashed, all). '
			. 'Returns ids and the main fields; call get_proclaim_' . $this->itemNoun() . ' for one record in full. '
			. 'Only records your account may see in Proclaim (campus and access level) are listed.' . $this->extraDescription();
	}

	/** Singular noun used in the matching get_ tool's name. */
	protected function itemNoun(): string
	{
		return str_replace(' ', '_', $this->t()['label']);
	}

	protected function extraDescription(): string
	{
		return '';
	}

	/** Extra schema properties a type adds (handled in applyExtraFilters()). */
	protected function extraProperties(): array
	{
		return [];
	}

	protected function applyExtraFilters(object $model, array $arguments, User $actor): void
	{
	}

	public function getInputSchema(): array
	{
		$props = [];

		foreach ($this->t()['filters'] as $name => $kind) {
			$props[$name] = $kind === 'int'
				? ['type' => 'integer', 'description' => 'Filter by ' . $name . ' id.']
				: ['type' => 'string', 'description' => $name === 'search' ? 'Text search (Proclaim\'s own search: title, and "id:5").' : 'Filter by ' . $name . '.'];
		}

		if ($props !== [] && isset($props['year'])) {
			$props['year']['description'] = 'Filter by year (e.g. 2026).';
		}

		$props['state']     = ['type' => 'string', 'enum' => ['published', 'unpublished', 'archived', 'trashed', 'all'], 'description' => 'Default: published and unpublished. Without Access Administration Interface only published and archived are listed.'];
		$props['ordering']  = ['type' => 'string', 'description' => 'A column Proclaim\'s list screen sorts by (e.g. ' . $this->t()['alias'] . '.id). Unknown columns fall back to Proclaim\'s default.'];
		$props['direction'] = ['type' => 'string', 'enum' => ['asc', 'desc']];
		$props['limit']     = ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20];
		$props['offset']    = ['type' => 'integer', 'minimum' => 0, 'default' => 0];

		return ['type' => 'object', 'properties' => $props + $this->extraProperties(), 'additionalProperties' => false];
	}

	/** Opens with Access Web Services alone only where Proclaim's REST API offers the same (ProclaimTypes 'rest'). */
	protected function pcHasRestEquivalent(): bool
	{
		return $this->t()['rest'] !== '';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);
		$this->requireTypeAccess($actor, false);

		$t     = $this->t();
		$model = $this->pcModel($t['list']);

		// Proclaim whitelists ordering in populateState(), which ignore_request skips,
		// and CwmmediafilesModel puts list.ordering into ORDER BY unquoted. So only a
		// column in the model's own filter_fields gets through.
		if (!empty($arguments['ordering'])) {
			$allowed = (array) \Closure::bind(static fn (object $m): array => (array) ($m->filter_fields ?? []), null, \Joomla\CMS\MVC\Model\ListModel::class)($model);
			$allowed = array_values(array_filter($allowed, static fn ($c): bool => \is_string($c) && preg_match('/^[a-z_]+(\.[a-z_]+)?$/i', $c) === 1));

			if (!\in_array((string) $arguments['ordering'], $allowed, true)) {
				throw new \InvalidArgumentException('ordering must be one of the columns Proclaim\'s list screen sorts by: '
					. ($allowed !== [] ? implode(', ', \array_slice($allowed, 0, 40)) : '(none for this list)') . '.');
			}
		}

		foreach ($t['filters'] as $name => $kind) {
			if (!\array_key_exists($name, $arguments) || $arguments[$name] === '' || $arguments[$name] === null) {
				continue;
			}

			$value = match ($kind) {
				'int'   => (int) $arguments[$name],
				'cmd'   => preg_replace('/[^A-Za-z0-9_*\-]/', '', (string) $arguments[$name]),
				default => trim((string) $arguments[$name]),
			};

			$model->setState('filter.' . $name, $value);
		}

		$state = (string) ($arguments['state'] ?? '');

		if (!$this->pcSeesAllStates($actor)) {
			$published = match ($state) {
				'published' => [1],
				'archived'  => [2],
				default     => [1, 2],
			};

			// Several list models test is_numeric() and ignore an array, which would
			// list unpublished and trashed rows. Those get one state: published,
			// or archived when asked for.
			if (empty($t['stateArray'])) {
				$published = $state === 'archived' ? '2' : '1';
			}

			$model->setState('filter.published', $published);
		} else {
			// '' is the list screens' "not trashed" default; with ignore_request
			// nothing is set, and an unset filter lists the trash too.
			$model->setState('filter.published', match ($state) {
				'published'   => '1',
				'unpublished' => '0',
				'archived'    => '2',
				'trashed'     => '-2',
				'all'         => '*',
				default       => '',
			});
		}

		$this->applyExtraFilters($model, $arguments, $actor);

		if (!empty($arguments['ordering'])) {
			$model->setState('list.ordering', (string) $arguments['ordering']);
		}

		if (!empty($arguments['direction'])) {
			$model->setState('list.direction', strtolower((string) $arguments['direction']) === 'desc' ? 'DESC' : 'ASC');
		}

		$limit  = $this->pcLimit($arguments);
		$offset = $this->pcOffset($arguments);
		$model->setState('list.limit', $limit);
		$model->setState('list.start', $offset);

		$items = $model->getItems();

		if ($items === false) {
			throw new \RuntimeException('Proclaim\'s list model failed: ' . $this->pcModelErrors($model));
		}

		$rows = [];

		foreach ((array) $items as $item) {
			$rows[] = $this->shapeItem((array) $item, $actor, false);
		}

		$total = (int) $model->getTotal();

		return ToolResult::json([
			'total'    => $total,
			'offset'   => $offset,
			'limit'    => $limit,
			'has_more' => $offset + \count($rows) < $total,
			'items'    => $rows,
		]);
	}
}
