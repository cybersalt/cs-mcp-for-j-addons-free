<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Ratings;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** The rating lists' Delete: the ratings models' delete(), which also recounts each item's statistics. */
final class DeleteRatingsTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'delete_phocagallery_ratings'; }

	public function getDescription(): string
	{
		return 'Delete Phoca Gallery category or image ratings (votes) by id, as its rating lists do; Phoca Gallery then recounts '
			. 'each item\'s count and average. Without confirm: true it only lists them.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'kind'    => ['type' => 'string', 'enum' => ['category', 'image']],
				'ids'     => ['type' => 'array', 'items' => ['type' => 'integer']],
				'confirm' => ['type' => 'boolean'],
			],
			'required'   => ['kind', 'ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor, 'core.delete');

		$image = ($arguments['kind'] ?? '') === 'image';

		if (!$image && ($arguments['kind'] ?? '') !== 'category') {
			throw new \InvalidArgumentException('kind must be "category" or "image".');
		}

		[$table, $col, $model] = $image ? ['phocagallery_img_votes', 'imgid', 'PhocaGalleryRaImg'] : ['phocagallery_votes', 'catid', 'PhocaGalleryRa'];

		$db   = $this->db;
		$ids  = $this->pgIds($arguments, 'ids', 500);
		$rows = $db->setQuery('SELECT id, ' . $col . ' AS item_id, userid, rating, date FROM ' . $db->quoteName('#__' . $table) . ' WHERE id IN (' . implode(',', $ids) . ')')->loadAssocList() ?: [];

		if ($missing = array_values(array_diff($ids, array_map('intval', array_column($rows, 'id'))))) {
			throw new \InvalidArgumentException('No ' . ($image ? 'image' : 'category') . ' rating with id ' . implode(', ', $missing) . '.');
		}

		if (empty($arguments['confirm'])) {
			return ToolResult::json(['dry_run' => true, 'would_delete' => $rows, 'note' => 'Call again with confirm: true to delete.']);
		}

		$this->pgRun($actor, function () use ($model, $ids): void {
			$m = $this->pgModel($model);

			if (!$m->delete($ids)) {
				throw new \RuntimeException('Phoca Gallery did not delete: ' . $this->pgModelError($m, 'unknown error') . '.');
			}
		});

		$left = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__' . $table) . ' WHERE id IN (' . implode(',', $ids) . ')')->loadColumn() ?: []);

		return ToolResult::json(['ok' => $left === [], 'deleted' => \count($ids) - \count($left), 'not_deleted' => $left, 'items_recounted' => array_values(array_unique(array_map('intval', array_column($rows, 'item_id'))))], $left !== []);
	}
}
