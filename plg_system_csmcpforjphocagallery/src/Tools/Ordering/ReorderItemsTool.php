<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Ordering;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** The lists' drag-and-drop ordering (saveOrderAjax → the model's saveorder()), for each kind Phoca Gallery orders. */
final class ReorderItemsTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	/** kind => [model, table, group column or '' ] */
	private const KINDS = [
		'categories' => ['PhocaGalleryC', 'phocagallery_categories', 'parent_id'],
		'images'     => ['PhocaGalleryImg', 'phocagallery', 'catid'],
		'tags'       => ['PhocaGalleryTag', 'phocagallery_tags', ''],
		'styles'     => ['PhocaGalleryEf', 'phocagallery_styles', 'type'],
	];

	public function getName(): string { return 'reorder_phocagallery_items'; }

	public function getDescription(): string
	{
		return 'Set the order of Phoca Gallery categories (within one parent), images (within one category), tags or styles '
			. '(within main / custom): list the ids in the order wanted, as dragging them in its lists does. Items left out keep '
			. 'their places after the ones listed.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'kind' => ['type' => 'string', 'enum' => array_keys(self::KINDS)],
				'ids'  => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'In the order wanted; all from the same parent / category / style type.'],
			],
			'required'   => ['kind', 'ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor, 'core.edit.state');

		$kind = (string) ($arguments['kind'] ?? '');

		if (!isset(self::KINDS[$kind])) {
			throw new \InvalidArgumentException('kind must be one of: ' . implode(', ', array_keys(self::KINDS)) . '.');
		}

		[$modelName, $table, $group] = self::KINDS[$kind];

		$db   = $this->db;
		$ids  = $this->pgIds($arguments, 'ids', 1000);
		$rows = $db->setQuery(
			'SELECT id, ordering' . ($group !== '' ? ', ' . $db->quoteName($group) . ' AS grp' : ', 0 AS grp') . ' FROM ' . $db->quoteName('#__' . $table) . ' WHERE id IN (' . implode(',', $ids) . ')'
		)->loadAssocList('id') ?: [];

		$missing = array_values(array_diff($ids, array_map('intval', array_keys($rows))));

		if ($missing) {
			throw new \InvalidArgumentException('Not found: ' . implode(', ', $missing) . '.');
		}

		if (\count(array_unique(array_column($rows, 'grp'))) > 1) {
			throw new \InvalidArgumentException('All ids must share the same ' . ($group ?: 'group') . ' (ordering is kept per ' . ($group ?: 'list') . ').');
		}

		// The rest of the group keeps its relative order after the listed ones.
		$rest = $db->setQuery(
			'SELECT id FROM ' . $db->quoteName('#__' . $table)
			. ($group !== '' ? ' WHERE ' . $db->quoteName($group) . ' = ' . $db->quote((string) reset($rows)['grp']) : '')
			. ' ORDER BY ordering, id'
		)->loadColumn() ?: [];
		$all  = array_merge($ids, array_values(array_diff(array_map('intval', $rest), $ids)));

		$this->pgRun($actor, function () use ($modelName, $all): void {
			$model = $this->pgModel($modelName);
			$pks   = $all;
			$order = range(1, \count($all));

			if (!$model->saveorder($pks, $order)) {
				throw new \RuntimeException('Phoca Gallery did not save the order: ' . $this->pgModelError($model, 'unknown error') . '.');
			}
		});

		$after = $db->setQuery(
			'SELECT id, ordering FROM ' . $db->quoteName('#__' . $table) . ' WHERE id IN (' . implode(',', $all) . ') ORDER BY ordering, id'
		)->loadAssocList() ?: [];

		return ToolResult::json([
			'ok'    => array_map('intval', array_column($after, 'id')) === $all,
			'order' => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'ordering' => (int) $r['ordering']], $after),
		]);
	}
}
