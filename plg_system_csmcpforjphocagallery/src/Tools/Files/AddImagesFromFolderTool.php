<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Files;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/**
 * Phoca Gallery's "Multiple Add" (PhocaGalleryCpModelPhocaGalleryM::save),
 * whose save reads the posted form and redirects. Folders go through the
 * model's own _createCategoriesRecursive() (each folder becomes a category,
 * subfolders subcategories, images inside become images, files already there
 * skipped), run as the model; single files are added as its "cid" loop adds
 * them. Thumbnails are then made for what was added.
 */
final class AddImagesFromFolderTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	/** Thumbnails made in one call; the rest with create_phocagallery_thumbnails. */
	private const THUMB_CAP = 60;

	public function getName(): string { return 'add_phocagallery_images_from_folder'; }

	public function getDescription(): string
	{
		return 'Phoca Gallery\'s Multiple Add: add whole folders from images/phocagallery (each folder becomes a category under '
			. 'category_id, subfolders become subcategories, every image inside becomes a gallery image; files already in that '
			. 'category are skipped) and/or single files into category_id. Optional title pattern ({#}, {##}, {###} = running '
			. 'number). Makes thumbnails for up to ' . self::THUMB_CAP . ' new images; create_phocagallery_thumbnails does the rest.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'category_id' => ['type' => 'integer', 'description' => 'Parent for the folders\' categories (0 = top level); the category for single files.'],
				'folders'     => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Folders relative to images/phocagallery.'],
				'files'       => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Image files relative to images/phocagallery.'],
				'title'       => ['type' => 'string', 'description' => 'Title for every image, e.g. "Holiday {##}"; empty = from the file name.'],
				'published'   => ['type' => 'boolean', 'description' => 'Default true.'],
				'approved'    => ['type' => 'boolean', 'description' => 'Default true.'],
				'language'    => ['type' => 'string'],
				'thumbnails'  => ['type' => 'boolean', 'description' => 'Default true.'],
			],
			'required'   => ['category_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor, 'core.create', ...(\array_key_exists('published', $arguments) || \array_key_exists('approved', $arguments) ? ['core.edit.state'] : []));

		$db      = $this->db;
		$catid   = (int) ($arguments['category_id'] ?? 0);
		$folders = array_values(array_unique(array_filter(array_map(fn ($f): string => $this->pgSafeRelPath((string) $f), (array) ($arguments['folders'] ?? [])))));
		$files   = array_values(array_unique(array_filter(array_map(fn ($f): string => $this->pgSafeRelPath((string) $f), (array) ($arguments['files'] ?? [])))));

		if (!$folders && !$files) {
			throw new \InvalidArgumentException('Send folders and/or files.');
		}

		if ($catid > 0 && !$this->pgCategoryRow($catid)) {
			throw new \InvalidArgumentException('No Phoca Gallery category with id ' . $catid . '.');
		}

		if ($files && $catid <= 0) {
			throw new \InvalidArgumentException('Single files need a category_id.');
		}

		foreach ($folders as $f) {
			if (!is_dir($this->pgImagesRoot() . '/' . $f) || strtolower(basename($f)) === 'thumbs') {
				throw new \InvalidArgumentException('images/phocagallery/' . $f . ' is not a folder that can be added.');
			}
		}

		foreach ($files as $f) {
			if (!is_file($this->pgImagesRoot() . '/' . $f) || !\in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true) || str_contains('/' . strtolower($f), '/thumbs/')) {
				throw new \InvalidArgumentException('images/phocagallery/' . $f . ' is not an image file that can be added.');
			}
		}

		$data = [
			'published' => (int) (bool) ($arguments['published'] ?? true),
			'approved'  => (int) (bool) ($arguments['approved'] ?? true),
			'language'  => \array_key_exists('language', $arguments) ? $this->pgLanguage((string) $arguments['language']) : '*',
			'title'     => trim((string) ($arguments['title'] ?? '')),
			'alias'     => '',
			'catid'     => $catid,
		];

		$beforeImg = (int) $db->setQuery('SELECT MAX(id) FROM ' . $db->quoteName('#__phocagallery'))->loadResult();
		$beforeCat = (int) $db->setQuery('SELECT MAX(id) FROM ' . $db->quoteName('#__phocagallery_categories'))->loadResult();

		$this->pgRun($actor, function () use ($folders, $files, $data, $catid): void {
			$model = $this->pgModel('PhocaGalleryM');
			$root  = str_replace('\\', '/', $this->pgImagesRoot() . '/');

			$existingCategories = $this->db->setQuery('SELECT id, title, parent_id FROM ' . $this->db->quoteName('#__phocagallery_categories'))->loadObjectList() ?: [];
			$existingImages     = $this->db->setQuery('SELECT catid, filename FROM ' . $this->db->quoteName('#__phocagallery'))->loadObjectList() ?: [];

			// Run the model's own protected folder walk as the model.
			$walk = '_createCategoriesRecursive';

			foreach ($folders as $folder) {
				$full = $this->pgImagesRoot() . '/' . $folder;

				(function () use ($walk, $root, $full, &$existingCategories, &$existingImages, $catid, $data) {
					return $this->{$walk}($root, $full, $existingCategories, $existingImages, $catid, $data);
				})->call($model);
			}

			// Single files: the "cid" loop of the model's save().
			$i = 1;

			foreach ($files as $filename) {
				$row   = $this->pgTable('PhocaGallery');
				$title = $data['title'] !== ''
					? str_replace(['{###}', '{##}', '{#}'], [str_pad((string) $i, 3, '0', STR_PAD_LEFT), str_pad((string) $i, 2, '0', STR_PAD_LEFT), (string) $i], $data['title'])
					: \PhocaGalleryFile::getTitleFromFile($filename);
				$coords = \PhocaGalleryGeo::getGeoCoords($filename);
				$datam  = [
					'published'   => $data['published'],
					'approved'    => $data['approved'],
					'language'    => $data['language'],
					'catid'       => $catid,
					'filename'    => $filename,
					'title'       => $title,
					'alias'       => $title,
					'imgorigsize' => \PhocaGalleryFile::getFileSize($filename, 0),
					'format'      => \PhocaGalleryFile::getFileFormat($filename),
					'longitude'   => $coords['longitude'],
					'latitude'    => $coords['latitude'],
				];

				if ($datam['latitude'] !== '' && $datam['longitude'] !== '') {
					$datam['zoom'] = \PhocaGallerySettings::getAdvancedSettings('geozoom');
				}

				if (!$row->bind($datam)) {
					throw new \RuntimeException('Phoca Gallery could not add ' . $filename . ': ' . $row->getError());
				}

				$row->date     = gmdate('Y-m-d H:i:s');
				$row->ordering = $row->getNextOrder('catid = ' . (int) $catid);

				if (!$row->check() || !$row->store()) {
					throw new \RuntimeException('Phoca Gallery could not add ' . $filename . ': ' . $row->getError());
				}

				$i++;
			}
		});

		$newCats = $db->setQuery('SELECT id, title, parent_id, userfolder FROM ' . $db->quoteName('#__phocagallery_categories') . ' WHERE id > ' . $beforeCat . ' ORDER BY id')->loadAssocList() ?: [];
		$newImgs = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__phocagallery') . ' WHERE id > ' . $beforeImg . ' ORDER BY id')->loadAssocList() ?: [];

		$thumbs  = ['made_for' => 0, 'left' => 0, 'failed' => []];

		if ($arguments['thumbnails'] ?? true) {
			$todo = array_values(array_unique(array_column($newImgs, 'filename')));

			$this->pgRun($actor, function () use ($todo, &$thumbs): void {
				foreach ($todo as $n => $file) {
					if ($n >= self::THUMB_CAP) {
						$thumbs['left'] = \count($todo) - self::THUMB_CAP;
						break;
					}

					$r = $this->pgCreateThumbnails((string) $file, false);

					if (!str_starts_with($r['status'], 'ok')) {
						$thumbs['failed'][] = ['file' => $file, 'status' => $r['status']];
					} else {
						$thumbs['made_for']++;
					}
				}
			});
		}

		return ToolResult::json([
			'ok'                 => true,
			'categories_added'   => array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'title' => (string) $c['title'], 'parent_id' => (int) $c['parent_id'], 'folder' => (string) $c['userfolder']], $newCats),
			'images_added'       => \count($newImgs),
			'images'             => array_map(fn (array $r): array => $this->pgFormatImage($r), \array_slice($newImgs, 0, 200)),
			'thumbnails'         => $thumbs,
			'next'               => $thumbs['left'] > 0 ? 'Run create_phocagallery_thumbnails with only_missing: true to make the remaining ' . $thumbs['left'] . '.' : null,
		]);
	}
}
