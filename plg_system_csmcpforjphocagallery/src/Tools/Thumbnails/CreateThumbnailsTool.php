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

/**
 * Phoca Gallery's thumbnail jobs: the image list's "Recreate thumbnails"
 * (phocagalleryimg.recreate: delete, then make again) and the automatic
 * creation that runs when the gallery is viewed, with $frontUpload = 1 so it
 * returns instead of rendering its progress page. Paged, so a big gallery is
 * done over several calls.
 */
final class CreateThumbnailsTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'create_phocagallery_thumbnails'; }

	public function getDescription(): string
	{
		return 'Make Phoca Gallery\'s small, medium and large thumbnails with its Options (sizes, crop, watermark, quality): for '
			. 'image ids, a category, or every image. recreate: true deletes and remakes them (Phoca Gallery\'s "Recreate '
			. 'thumbnails", e.g. after changing sizes); otherwise only missing ones are made. Up to 40 images per call; the '
			. 'result says where to continue (offset).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'         => ['type' => 'array', 'items' => ['type' => 'integer']],
				'category_id' => ['type' => 'integer'],
				'all'         => ['type' => 'boolean', 'description' => 'Every image (with offset to page through).'],
				'recreate'    => ['type' => 'boolean'],
				'limit'       => ['type' => 'integer', 'description' => 'Images per call, default 20, max 40.'],
				'offset'      => ['type' => 'integer'],
			],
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

		$this->pgRequire($actor, 'core.edit');

		$db = $this->db;

		if (!empty($arguments['ids'])) {
			$where = 'id IN (' . implode(',', $this->pgIds($arguments)) . ')';
		} elseif (!empty($arguments['category_id'])) {
			$where = 'catid = ' . (int) $arguments['category_id'];
		} elseif (!empty($arguments['all'])) {
			$where = '1 = 1';
		} else {
			throw new \InvalidArgumentException('Send ids, category_id or all: true.');
		}

		$where   .= " AND (extid = '' OR extid = '0')";
		$total    = $this->pgCount('phocagallery', $where);
		$limit    = $this->pgLimit($arguments, 20, 40);
		$offset   = $this->pgOffset($arguments);
		$rows     = $db->setQuery('SELECT id, title, filename FROM ' . $db->quoteName('#__phocagallery') . ' WHERE ' . $where . ' ORDER BY id', $offset, $limit)->loadAssocList() ?: [];
		$recreate = !empty($arguments['recreate']);

		$results = $this->pgRun($actor, function () use ($rows, $recreate): array {
			$done  = [];
			$files = [];

			foreach ($rows as $row) {
				$file = (string) $row['filename'];

				// The same file in several images: once is enough.
				if (isset($files[$file])) {
					$done[] = ['id' => (int) $row['id'], 'status' => $files[$file]];
					continue;
				}

				if (!$recreate && $this->pgThumbsCompleteForFile($file)) {
					$files[$file] = 'ok (they already existed)';
				} else {
					$files[$file] = $this->pgCreateThumbnails($file, $recreate)['status'];
				}

				$done[] = ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'status' => $files[$file]];
			}

			return $done;
		});

		$failed = array_values(array_filter($results, static fn (array $r): bool => !str_starts_with((string) $r['status'], 'ok')));
		$next   = $offset + \count($rows);

		return ToolResult::json([
			'ok'          => $failed === [],
			'total'       => $total,
			'processed'   => \count($rows),
			'results'     => $results,
			'failed'      => $failed,
			'next_offset' => $next < $total ? $next : null,
			'note'        => $failed && !(int) $this->pgParams()->get('enable_thumb_creation', 1)
				? 'Phoca Gallery switched thumbnail creation off in its Options (it does this after an error). Turn enable_thumb_creation back on with set_phocagallery_settings once the cause is fixed.'
				: null,
		], $failed !== []);
	}

	private function pgThumbsCompleteForFile(string $file): bool
	{
		$t = $this->pgFileInfo($file)['thumbnails'];

		return $t['small']['exists'] && $t['medium']['exists'] && $t['large']['exists'];
	}
}
