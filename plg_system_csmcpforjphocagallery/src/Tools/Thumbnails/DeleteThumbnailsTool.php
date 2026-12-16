<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Thumbnails;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** The image model's deletethumbs() (PhocaGalleryFileThumbnail::deleteFileThumbnail for every size, extra sizes included). */
final class DeleteThumbnailsTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'delete_phocagallery_thumbnails'; }

	public function getDescription(): string
	{
		return 'Delete the thumbnails (small, medium, large and Phoca Gallery\'s extra sizes) of Phoca Gallery images, as its '
			. '"delete thumbnails" does. The images and their original files stay; Phoca Gallery makes the thumbnails again when '
			. 'the gallery is next viewed, or create_phocagallery_thumbnails makes them now.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer']]],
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

		$this->pgRequire($actor, 'core.edit');

		$ids  = $this->pgIds($arguments);
		$rows = $this->db->setQuery('SELECT id, title, filename, extid FROM ' . $this->db->quoteName('#__phocagallery') . ' WHERE id IN (' . implode(',', $ids) . ')')->loadAssocList() ?: [];

		if (\count($rows) !== \count($ids)) {
			$missing = array_values(array_diff($ids, array_map('intval', array_column($rows, 'id'))));
			throw new \InvalidArgumentException('No Phoca Gallery image with id ' . implode(', ', $missing) . '.');
		}

		$out = $this->pgRun($actor, function () use ($rows): array {
			$model = $this->pgModel('PhocaGalleryImg');
			$out   = [];

			foreach ($rows as $row) {
				if ($this->pgIsExternal($row)) {
					$out[] = ['id' => (int) $row['id'], 'status' => 'hosted elsewhere, no thumbnails here'];
					continue;
				}

				$ok    = $model->deletethumbs((int) $row['id']);
				$t     = $this->pgFileInfo((string) $row['filename'])['thumbnails'];
				$out[] = ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'status' => $ok && !$t['small']['exists'] && !$t['medium']['exists'] && !$t['large']['exists'] ? 'deleted' : 'not all deleted'];
			}

			return $out;
		});

		return ToolResult::json(['ok' => !\in_array('not all deleted', array_column($out, 'status'), true), 'results' => $out]);
	}
}
