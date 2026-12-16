<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Tags;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** The tag list's Delete (the tag model's delete()); the images' links to the deleted tags, which Phoca Gallery leaves, are removed too. */
final class DeleteTagsTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'delete_phocagallery_tags'; }

	public function getDescription(): string
	{
		return 'Delete Phoca Gallery tags, as its tag list does, and take them off the images that carry them. Without confirm: '
			. 'true it only reports the tags and how many images carry each.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'     => ['type' => 'array', 'items' => ['type' => 'integer']],
				'confirm' => ['type' => 'boolean'],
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

		$db   = $this->db;
		$ids  = $this->pgIds($arguments);
		$in   = implode(',', $ids);
		$rows = $db->setQuery(
			'SELECT t.id, t.title, (SELECT COUNT(*) FROM ' . $db->quoteName('#__phocagallery_tags_ref') . ' r WHERE r.tagid = t.id) AS images FROM '
			. $db->quoteName('#__phocagallery_tags') . ' t WHERE t.id IN (' . $in . ')'
		)->loadAssocList() ?: [];

		if ($missing = array_values(array_diff($ids, array_map('intval', array_column($rows, 'id'))))) {
			throw new \InvalidArgumentException('No Phoca Gallery tag with id ' . implode(', ', $missing) . '.');
		}

		if (empty($arguments['confirm'])) {
			return ToolResult::json(['dry_run' => true, 'would_delete' => $rows, 'note' => 'Call again with confirm: true to delete.']);
		}

		$this->pgRun($actor, function () use ($ids): void {
			$model = $this->pgModel('PhocaGalleryTag');
			$pks   = $ids;

			if (!$model->delete($pks)) {
				throw new \RuntimeException('Phoca Gallery did not delete: ' . $this->pgModelError($model, 'unknown error') . '.');
			}
		});

		$left = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__phocagallery_tags') . ' WHERE id IN (' . $in . ')')->loadColumn() ?: []);
		$gone = array_values(array_diff($ids, $left));
		$refs = 0;

		if ($gone) {
			$db->setQuery('DELETE FROM ' . $db->quoteName('#__phocagallery_tags_ref') . ' WHERE tagid IN (' . implode(',', $gone) . ')')->execute();
			$refs = $db->getAffectedRows();
		}

		return ToolResult::json(['ok' => $left === [], 'deleted' => $gone, 'not_deleted' => $left, 'image_links_removed' => $refs], $left !== []);
	}
}
