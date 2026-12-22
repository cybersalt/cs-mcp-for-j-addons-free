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
 * The image form's YouTube import (phocagalleryytb.import →
 * PhocaGalleryYoutube::importYtb()): the video's title, description and
 * thumbnail come from the YouTube Data API with the key in Phoca Gallery's
 * Options; the thumbnail is saved as <category folder>/<video id>.jpg; then
 * the image is saved with the video, as the form does after an import. Before
 * 6.1.7 importYtb() doesn't check YouTube's certificate or strip tags, so what
 * it returns is cleaned and checked here.
 */
final class ImportYoutubeTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use ImageSupportTrait;

	public function getName(): string { return 'import_phocagallery_youtube'; }

	public function getDescription(): string
	{
		return 'Add a YouTube video to a Phoca Gallery category, as the image form\'s YouTube import does: Phoca Gallery fetches the '
			. 'title, description and thumbnail with the YouTube API key from its Options, saves the thumbnail into the category\'s '
			. 'folder and the image plays the video. title / description override what YouTube returns.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'url'         => ['type' => 'string', 'description' => 'YouTube video URL.'],
				'category_id' => ['type' => 'integer'],
				'title'       => ['type' => 'string'],
				'description' => ['type' => 'string'],
				'published'   => ['type' => 'boolean'],
				'tags'        => ['type' => 'array', 'items' => ['type' => 'integer']],
			],
			'required'   => ['url', 'category_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor, 'core.create', ...(\array_key_exists('published', $arguments) ? ['core.edit.state'] : []));

		$catid = $this->requirePositiveInt($arguments, 'category_id');
		$cat   = $this->pgCategoryRow($catid);

		if (!$cat) {
			throw new \InvalidArgumentException('No Phoca Gallery category with id ' . $catid . '.');
		}

		$code = $this->pgYoutubeCode((string) $arguments['url']);

		if ($code === '') {
			throw new \InvalidArgumentException('url must be a YouTube video URL.');
		}

		if (trim((string) $this->pgParams()->get('youtube_api_key', '')) === '') {
			throw new \RuntimeException('Phoca Gallery\'s YouTube import needs a YouTube Data API key in its Options (youtube_api_key); set it with set_phocagallery_settings.');
		}

		$folder = $this->pgSafeRelPath((string) $cat['userfolder']);

		// Phoca Gallery saves the thumbnail as <folder>/<video id>.jpg and would write over a file of that name.
		$target = ($folder !== '' ? $folder . '/' : '') . strtolower($code) . '.jpg';

		$written = $this->pgImagesRoot() . '/' . ($folder !== '' ? $folder . '/' : '') . $code . '.jpg';

		if (file_exists($this->pgImagesRoot() . '/' . $target) || file_exists($written) || is_link($written)) {
			throw new \InvalidArgumentException('images/phocagallery/' . $target . ' already exists; this video seems to be imported already. Nothing was changed.');
		}

		$ytb = $this->pgRun($actor, function () use ($code, $folder): array {
			\phocagalleryimport('phocagallery.youtube.youtube');

			if ($folder !== '') {
				$this->pgMakeFolder($folder);
			}

			$err = '';
			$ytb = \PhocaGalleryYoutube::importYtb('https://www.youtube.com/watch?v=' . $code, $folder !== '' ? $folder . '/' : '', $err);

			if ($ytb === false) {
				throw new \RuntimeException('Phoca Gallery\'s YouTube import failed: ' . strip_tags((string) $err));
			}

			return $ytb;
		});

		$file = (string) ($ytb['filename'] ?? '');
		$abs  = $this->pgImagesRoot() . '/' . $file;

		$usable = $file !== '' && is_file($abs);

		if ($usable) {
			try {
				$this->pgCheckImageHeader($abs, 'jpg');
				$this->pgCheckImageContent($abs, basename($abs));
			} catch (\InvalidArgumentException) {
				$usable = false;
			}
		}

		if (!$usable) {
			// Don't leave what YouTube sent behind when it isn't an image.
			$root = realpath($this->pgImagesRoot());

			if ($file !== '' && $root !== false && is_file($abs) && str_starts_with((string) realpath($abs), $root . DIRECTORY_SEPARATOR)) {
				@unlink($abs);
			}

			throw new \RuntimeException('YouTube returned no usable thumbnail for this video, so no image was added.');
		}

		$args = [
			'category_id' => $catid,
			'filename'    => $file,
			'title'       => \array_key_exists('title', $arguments) ? (string) $arguments['title'] : strip_tags((string) $ytb['title']),
			'description' => \array_key_exists('description', $arguments) ? (string) $arguments['description'] : strip_tags((string) $ytb['desc']),
			'video_url'   => 'https://www.youtube.com/watch?v=' . $code,
		];

		foreach (['published', 'tags'] as $k) {
			if (\array_key_exists($k, $arguments)) {
				$args[$k] = $arguments[$k];
			}
		}

		$saved = $this->pgSaveImage($actor, $args, null);
		$row   = $this->pgImageRow($saved['id']);

		return ToolResult::json([
			'ok'         => (bool) $row,
			'image'      => $row ? $this->pgFormatImage($row, true) : null,
			'thumbnails' => $saved['thumbnails']['status'] ?? null,
			'warning'    => $this->pgYoutubeWarning(),
		], !$row);
	}
}
