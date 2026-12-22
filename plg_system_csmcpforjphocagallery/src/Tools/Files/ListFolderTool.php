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

/** Phoca Gallery's folder / image browser (Multiple Add, the image form's file picker): images/phocagallery, without the thumbs folders. */
final class ListFolderTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	private const EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

	public function getName(): string { return 'list_phocagallery_folder'; }

	public function getDescription(): string
	{
		return 'Browse images/phocagallery as Phoca Gallery\'s file picker does: the subfolders of a folder and its image files '
			. '(jpg, png, gif, webp, avif) with size, pixel size and which gallery images already use each file. Thumbnail folders '
			. 'are hidden. Use it before create_phocagallery_image or add_phocagallery_images_from_folder.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'folder'      => ['type' => 'string', 'description' => 'Relative to images/phocagallery; "" = the top.'],
				'unused_only' => ['type' => 'boolean', 'description' => 'Only files no gallery image uses yet.'],
				'limit'       => ['type' => 'integer', 'description' => 'Files per page. Default 200, max 1000.'],
				'offset'      => ['type' => 'integer'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor);

		$folder = $this->pgSafeRelPath((string) ($arguments['folder'] ?? ''));
		$abs    = $this->pgImagesRoot() . ($folder !== '' ? '/' . $folder : '');

		if (!is_dir($abs)) {
			throw new \InvalidArgumentException('images/phocagallery/' . $folder . ' is not a folder.');
		}

		$folders = [];
		$files   = [];

		foreach (new \DirectoryIterator($abs) as $entry) {
			if ($entry->isDot() || $entry->isLink()) {
				continue;
			}

			$name = $entry->getFilename();

			if ($entry->isDir()) {
				if (strtolower($name) !== 'thumbs' && $name[0] !== '.') {
					$folders[] = $name;
				}
			} elseif ($entry->isFile() && \in_array(strtolower($entry->getExtension()), self::EXT, true) && !\in_array(strtolower($name), ['watermark-large.png', 'watermark-medium.png'], true)) {
				$files[] = $name;
			}
		}

		natcasesort($folders);
		natcasesort($files);

		$rel   = static fn (string $name): string => ($folder !== '' ? $folder . '/' : '') . $name;
		$used  = [];
		$names = array_map($rel, $files);

		foreach (array_chunk($names, 500) as $chunk) {
			$quoted = implode(',', array_map([$this->db, 'quote'], $chunk));

			foreach ($this->db->setQuery(
				'SELECT id, filename, catid FROM ' . $this->db->quoteName('#__phocagallery') . ' WHERE filename IN (' . $quoted . ')'
			)->loadAssocList() ?: [] as $r) {
				$used[(string) $r['filename']][] = ['image_id' => (int) $r['id'], 'category_id' => (int) $r['catid']];
			}
		}

		$list = [];

		foreach ($files as $name) {
			$path = $rel($name);

			if (!empty($arguments['unused_only']) && isset($used[$path])) {
				continue;
			}

			$list[] = $path;
		}

		$total = \count($list);
		$list  = \array_slice($list, $this->pgOffset($arguments), $this->pgLimit($arguments, 200, 1000));
		$out   = [];

		foreach ($list as $path) {
			$size  = @getimagesize($this->pgImagesRoot() . '/' . $path);
			$out[] = [
				'filename' => $path,
				'bytes'    => (int) filesize($this->pgImagesRoot() . '/' . $path),
				'width'    => \is_array($size) ? (int) $size[0] : null,
				'height'   => \is_array($size) ? (int) $size[1] : null,
				'used_by'  => $used[$path] ?? [],
			];
		}

		return ToolResult::json([
			'folder'     => 'images/phocagallery' . ($folder !== '' ? '/' . $folder : ''),
			'subfolders' => array_map($rel, array_values($folders)),
			'files_total' => $total,
			'files'      => $out,
		]);
	}
}
