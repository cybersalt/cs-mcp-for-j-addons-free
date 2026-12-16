<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/**
 * Phoca Gallery's own image delete (row, plugin events, thumbnails). Its
 * "another image uses this file" check runs the wrong query, so it always
 * deletes the thumbnails; they are made again here for files another image
 * still uses. The original file stays, as in Phoca Gallery.
 */
final class DeleteImagesTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'delete_phocagallery_images'; }

	public function getDescription(): string
	{
		return 'Delete Phoca Gallery images, as its image list does: the image and its thumbnails go, the original file stays in '
			. 'images/phocagallery (thumbnails are kept while another image uses the same file). Also removes the deleted images\' '
			. 'tag links, comments and ratings, which Phoca Gallery leaves behind (remove_related: false keeps them). '
			. 'Without confirm: true it only reports. There is no trash: a delete is final.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'            => ['type' => 'array', 'items' => ['type' => 'integer']],
				'remove_related' => ['type' => 'boolean', 'description' => 'Default true.'],
				'confirm'        => ['type' => 'boolean'],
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

		$db    = $this->db;
		$ids   = $this->pgIds($arguments);
		$rows  = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__phocagallery') . ' WHERE id IN (' . implode(',', $ids) . ')')->loadAssocList('id') ?: [];
		$found = array_map('intval', array_keys($rows));

		$refused = [];

		foreach ($ids as $id) {
			if (!isset($rows[$id])) {
				$refused[] = ['id' => $id, 'reason' => 'no such image'];
			} elseif ((int) $rows[$id]['checked_out'] > 0 && (int) $rows[$id]['checked_out'] !== (int) $actor->id) {
				$refused[] = ['id' => $id, 'reason' => 'checked out by user ' . (int) $rows[$id]['checked_out']];
				unset($rows[$id]);
			}
		}

		$targets = array_map('intval', array_keys($rows));
		$related = $this->relatedCounts($targets);

		$list = array_map(fn (array $r): array => ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'file' => $this->pgIsExternal($r) ? null : (string) $r['filename']], array_values($rows));

		if (empty($arguments['confirm'])) {
			return ToolResult::json(['dry_run' => true, 'would_delete' => $list, 'related_rows' => $related, 'refused' => $refused, 'note' => 'Call again with confirm: true to delete. Original files are kept.']);
		}

		if (!$targets) {
			return ToolResult::json(['ok' => false, 'deleted' => [], 'refused' => $refused], true);
		}

		$files = array_values(array_unique(array_filter(array_map(fn (array $r): string => $this->pgIsExternal($r) ? '' : (string) $r['filename'], $rows))));

		$restored = $this->pgRun($actor, function () use ($targets, $files): array {
			$model = $this->pgModel('PhocaGalleryImg');
			$pks   = $targets;

			if (!$model->delete($pks)) {
				throw new \RuntimeException('Phoca Gallery did not delete: ' . $this->pgModelError($model, 'unknown error') . '.');
			}

			// Thumbnails of files another image still uses.
			$restored = [];

			foreach ($files as $file) {
				$stillUsed = (int) $this->db->setQuery(
					'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__phocagallery') . ' WHERE filename = ' . $this->db->quote($file)
				)->loadResult();

				if ($stillUsed > 0) {
					$this->pgCreateThumbnails($file, false);
					$restored[] = $file;
				}
			}

			return $restored;
		});

		$left = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__phocagallery') . ' WHERE id IN (' . implode(',', $targets) . ')')->loadColumn() ?: []);
		$gone = array_values(array_diff($targets, $left));

		$removedRelated = null;

		if ($gone && ($arguments['remove_related'] ?? true)) {
			$in             = implode(',', $gone);
			$removedRelated = [];

			foreach (['phocagallery_tags_ref' => 'imgid', 'phocagallery_img_comments' => 'imgid', 'phocagallery_img_votes' => 'imgid', 'phocagallery_img_votes_statistics' => 'imgid'] as $table => $col) {
				if ($this->pgTableExists($table)) {
					$db->setQuery('DELETE FROM ' . $db->quoteName('#__' . $table) . ' WHERE ' . $db->quoteName($col) . ' IN (' . $in . ')')->execute();
					$removedRelated[$table] = $db->getAffectedRows();
				}
			}
		}

		return ToolResult::json([
			'ok'                    => $left === [],
			'deleted'               => array_values(array_filter($list, static fn (array $i): bool => \in_array($i['id'], $gone, true))),
			'not_deleted'           => $left,
			'refused'               => $refused,
			'related_rows_removed'  => $removedRelated,
			'thumbnails_kept_for'   => $restored,
			'original_files'        => 'kept in images/phocagallery, as Phoca Gallery does',
		], $left !== []);
	}

	private function relatedCounts(array $ids): array
	{
		if (!$ids) {
			return [];
		}

		$in  = implode(',', $ids);
		$out = [];

		foreach (['phocagallery_tags_ref' => 'tag links', 'phocagallery_img_comments' => 'comments', 'phocagallery_img_votes' => 'ratings'] as $table => $label) {
			if ($this->pgTableExists($table)) {
				$out[$label] = $this->pgCount($table, 'imgid IN (' . $in . ')');
			}
		}

		return $out;
	}
}
