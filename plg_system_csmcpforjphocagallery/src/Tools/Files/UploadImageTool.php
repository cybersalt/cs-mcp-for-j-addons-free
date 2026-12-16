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
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images\ImageSupportTrait;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;

/**
 * Phoca Gallery's upload (PhocaGalleryFileUpload::realSingleUpload) without
 * its form handling: the file goes through Phoca Gallery's own canUpload()
 * (file name, type, max size, max resolution, GD re-encode, XSS scan of the
 * first bytes) and Joomla's InputFilter::isSafeFile(), then into
 * images/phocagallery with one extension, never over an existing file,
 * lower-cased as Phoca Gallery names them.
 */
final class UploadImageTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use ImageSupportTrait;

	/** Above Phoca Gallery's own limit (or with it off), an MCP request still carries the whole file. */
	private const HARD_CAP = 20971520;

	public function getName(): string { return 'upload_phocagallery_image'; }

	public function getDescription(): string
	{
		return 'Upload an image file (base64) into images/phocagallery, checked and cleaned by Phoca Gallery\'s own upload code '
			. '(jpg, png, gif, webp, avif; its max size and resolution; re-encoded as Phoca Gallery\'s settings say; files with code in them refused). With category_id it '
			. 'is also added to that category as a gallery image, with its thumbnails (into the category\'s upload folder unless '
			. 'folder is given). An existing file is never overwritten; a name with several dots keeps only its last extension.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'file_name'      => ['type' => 'string', 'description' => 'e.g. "beach.jpg". Phoca Gallery stores it lower-case.'],
				'content_base64' => ['type' => 'string', 'description' => 'The file, base64-encoded.'],
				'folder'         => ['type' => 'string', 'description' => 'Relative to images/phocagallery; created if missing.'],
				'category_id'    => ['type' => 'integer', 'description' => 'Also add it to this category as an image.'],
				'title'          => ['type' => 'string'],
				'description'    => ['type' => 'string'],
				'published'      => ['type' => 'boolean'],
				'tags'           => ['type' => 'array', 'items' => ['type' => 'integer']],
			],
			'required'   => ['file_name', 'content_base64'],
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

		$this->pgRequire($actor, 'core.create', ...(\array_key_exists('published', $arguments) ? ['core.edit.state'] : []));

		$category = null;

		if (!empty($arguments['category_id'])) {
			$category = $this->pgCategoryRow((int) $arguments['category_id']);

			if (!$category) {
				throw new \InvalidArgumentException('No Phoca Gallery category with id ' . (int) $arguments['category_id'] . '.');
			}
		}

		$folder = \array_key_exists('folder', $arguments)
			? $this->pgSafeRelPath((string) $arguments['folder'])
			: ($category ? $this->pgSafeRelPath((string) $category['userfolder']) : '');

		if (str_contains('/' . $folder . '/', '/thumbs/')) {
			throw new \InvalidArgumentException('Files cannot go into a thumbs folder.');
		}

		$name = \Joomla\Filesystem\File::makeSafe(basename(str_replace('\\', '/', (string) $arguments['file_name'])));

		if ($name === '' || !\in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) {
			throw new \InvalidArgumentException('file_name must be a jpg, jpeg, png, gif, webp or avif file name.');
		}

		// One extension only: "x.php.jpg" becomes "x-php.jpg", because some servers run any name containing ".php.".
		$ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		$stem = trim(str_replace('.', '-', pathinfo($name, PATHINFO_FILENAME)), '-_ ');
		$name = strtolower(($stem !== '' ? $stem : 'image') . '.' . $ext);

		// Phoca Gallery stamps watermark-large/medium.png in a folder onto the thumbnails made there.
		if (str_starts_with($name, 'watermark')) {
			throw new \InvalidArgumentException('File names starting with "watermark" are kept for Phoca Gallery\'s watermark images; use another name.');
		}

		// Size before decoding: Phoca Gallery's own limit, never above the hard cap.
		$limit   = (int) $this->pgParams()->get('upload_maxsize', 3145728);
		$limit   = $limit > 0 ? min($limit, self::HARD_CAP) : self::HARD_CAP;
		$encoded = preg_replace('/\s+/', '', (string) $arguments['content_base64']);

		if (\strlen($encoded) > (int) ceil($limit / 3) * 4 + 4) {
			throw new \InvalidArgumentException('The file is larger than the upload limit (' . $limit . ' bytes, Phoca Gallery\'s "Maximum upload size").');
		}

		$bytes = base64_decode($encoded, true);

		if ($bytes === false || $bytes === '') {
			throw new \InvalidArgumentException('content_base64 is not valid base64.');
		}

		$rel  = ($folder !== '' ? $folder . '/' : '') . $name;
		$dest = $this->pgImagesRoot() . '/' . $rel;

		if (file_exists($dest)) {
			throw new \InvalidArgumentException('images/phocagallery/' . $rel . ' already exists (Phoca Gallery never overwrites). Use another name, or add the existing file with create_phocagallery_image.');
		}

		$tmpDir = (string) Factory::getApplication()->get('tmp_path', JPATH_ROOT . '/tmp');
		$tmp    = @tempnam(is_dir($tmpDir) && is_writable($tmpDir) ? $tmpDir : sys_get_temp_dir(), 'pgmcp');

		if ($tmp === false) {
			throw new \RuntimeException('Could not create a temporary file.');
		}

		try {
			if (file_put_contents($tmp, $bytes) !== \strlen($bytes)) {
				throw new \RuntimeException('Could not write the temporary file.');
			}

			unset($bytes);

			$this->pgRun($actor, function () use ($tmp, $name, $folder, $dest): void {
				$file = ['name' => $name, 'tmp_name' => $tmp, 'size' => (int) filesize($tmp), 'type' => '', 'error' => 0];
				$err  = '';

				// canUpload() re-encodes the temporary file in place when it passes.
				if (!\PhocaGalleryFileUpload::canUpload($file, $err, 0)) {
					throw new \InvalidArgumentException('Phoca Gallery refused the file: ' . strip_tags(\Joomla\CMS\Language\Text::_((string) $err)) . '.');
				}

				// Phoca Gallery's re-encode can put the original metadata back (and is off in one mode):
				// Joomla's own check on what will be written, e.g. PHP tags in the content.
				clearstatcache(true, $tmp);
				$file['size'] = (int) filesize($tmp);

				if (!\Joomla\CMS\Filter\InputFilter::isSafeFile($file)) {
					throw new \InvalidArgumentException('The file contains code or other content Joomla refuses in uploads.');
				}

				if ($folder !== '') {
					$this->pgMakeFolder($folder);
				}

				if (file_exists($dest)) {
					throw new \InvalidArgumentException('images/phocagallery/' . ltrim(substr($dest, \strlen($this->pgImagesRoot())), '/') . ' already exists.');
				}

				if (!@copy($tmp, $dest)) {
					throw new \RuntimeException('Could not write the file into images/phocagallery.');
				}
			}, ['folder' => $folder]);
		} finally {
			if (is_file($tmp)) {
				@unlink($tmp);
			}
		}

		$out = ['ok' => true, 'filename' => $rel];

		if ($category) {
			$args = ['category_id' => (int) $category['id'], 'filename' => $rel];

			foreach (['title', 'description', 'published', 'tags'] as $k) {
				if (\array_key_exists($k, $arguments)) {
					$args[$k] = $arguments[$k];
				}
			}

			$saved             = $this->pgSaveImage($actor, $args, null);
			$row               = $this->pgImageRow($saved['id']);
			$out['image']      = $row ? $this->pgFormatImage($row, true) : null;
			$out['thumbnails'] = $saved['thumbnails']['status'] ?? null;
		} else {
			$out['file'] = $this->pgFileInfo($rel);
			$out['next'] = 'The file is uploaded but not in any category yet: create_phocagallery_image adds it.';
		}

		return ToolResult::json($out);
	}
}
