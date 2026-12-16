<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/**
 * Phoca Gallery's own category delete, which refuses (by redirecting) any
 * category that still has subcategories or images. The refusal is worked out
 * here first, so only deletable categories reach it.
 */
final class DeleteCategoriesTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'delete_phocagallery_categories'; }

	public function getDescription(): string
	{
		return 'Delete Phoca Gallery categories, as its category list does. Like Phoca Gallery, a category that still has '
			. 'subcategories or images is not deleted (move or delete those first). Without confirm: true it only reports what '
			. 'would be deleted and what would be refused. Its folder in images/phocagallery is never touched. There is no trash: a delete is final.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'     => ['type' => 'array', 'items' => ['type' => 'integer']],
				'confirm' => ['type' => 'boolean', 'description' => 'true deletes; otherwise a dry run.'],
			],
			'required'   => ['ids'],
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

		$db       = $this->db;
		$ids      = $this->pgIds($arguments);
		$rows     = $db->setQuery(
			'SELECT c.id, c.title, c.checked_out,'
			. ' (SELECT COUNT(*) FROM ' . $db->quoteName('#__phocagallery_categories') . ' s WHERE s.parent_id = c.id) AS subcats,'
			. ' (SELECT COUNT(*) FROM ' . $db->quoteName('#__phocagallery') . ' i WHERE i.catid = c.id) AS images'
			. ' FROM ' . $db->quoteName('#__phocagallery_categories') . ' c WHERE c.id IN (' . implode(',', $ids) . ')'
		)->loadAssocList('id') ?: [];

		$deletable = [];
		$refused   = [];

		foreach ($ids as $id) {
			$row = $rows[$id] ?? null;

			if (!$row) {
				$refused[] = ['id' => $id, 'reason' => 'no such category'];
			} elseif ((int) $row['subcats'] > 0) {
				$refused[] = ['id' => $id, 'title' => (string) $row['title'], 'reason' => 'it has ' . (int) $row['subcats'] . ' subcategor(y/ies)'];
			} elseif ((int) $row['images'] > 0) {
				$refused[] = ['id' => $id, 'title' => (string) $row['title'], 'reason' => 'it has ' . (int) $row['images'] . ' image(s)'];
			} elseif ((int) $row['checked_out'] > 0 && (int) $row['checked_out'] !== (int) $actor->id) {
				$refused[] = ['id' => $id, 'title' => (string) $row['title'], 'reason' => 'checked out by user ' . (int) $row['checked_out']];
			} else {
				$deletable[] = ['id' => $id, 'title' => (string) $row['title']];
			}
		}

		if (empty($arguments['confirm'])) {
			return ToolResult::json(['dry_run' => true, 'would_delete' => $deletable, 'refused' => $refused, 'note' => 'Call again with confirm: true to delete.']);
		}

		if ($deletable) {
			$pks = array_column($deletable, 'id');

			$this->pgRun($actor, function () use ($pks): void {
				$model = $this->pgModel('PhocaGalleryC');

				if (!$model->delete($pks)) {
					throw new \RuntimeException('Phoca Gallery did not delete: ' . $this->pgModelError($model, 'unknown error') . '.');
				}
			});
		}

		$left = $deletable
			? array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__phocagallery_categories') . ' WHERE id IN (' . implode(',', array_column($deletable, 'id')) . ')')->loadColumn() ?: [])
			: [];

		return ToolResult::json([
			'ok'      => $left === [] && $refused === [],
			'deleted' => array_values(array_filter($deletable, static fn (array $d): bool => !\in_array($d['id'], $left, true))),
			'refused' => $refused,
			'still_there' => $left,
		], $left !== []);
	}
}
