<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/**
 * Phoca Gallery's Info screen (the image functions it needs) plus what goes
 * wrong in practice: originals missing on disk, thumbnails never made,
 * folders not writable, items waiting for approval, images in a category
 * that no longer exists.
 */
final class CheckHealthTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	/** Phoca Gallery's Info screen checks these (views/phocagalleryin). */
	private const FUNCTIONS = ['getImageSize', 'imageCreateFromJPEG', 'imageCreateFromPNG', 'imageCreateFromGIF', 'imageCreateFromWEBP', 'imageCreateFromAVIF', 'imageRotate', 'imageCreateTruecolor', 'imageCopyResampled', 'imageFill', 'imageColorTransparent', 'imageColorAllocate', 'exif_read_data'];

	public function getName(): string { return 'check_phocagallery_health'; }

	public function getDescription(): string
	{
		return 'Check that Phoca Gallery is ready: versions, the PHP image functions its Info screen checks (GD, WebP, AVIF, EXIF), '
			. 'whether images/phocagallery is writable, thumbnail creation and sizes, counts of categories / images / comments / '
			. 'ratings / tags, items waiting for approval, images whose original file is missing, images without thumbnails '
			. '(scans up to 2000), and images whose category is gone. Read-only; run it first.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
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

		$db       = $this->db;
		$params   = $this->pgParams();
		$problems = [];
		$warnings = [];

		$functions = [];

		foreach (self::FUNCTIONS as $fn) {
			$functions[$fn] = \function_exists($fn);
		}

		foreach (['getImageSize', 'imageCreateFromJPEG', 'imageCreateFromPNG', 'imageCreateTruecolor', 'imageCopyResampled'] as $fn) {
			if (!$functions[$fn]) {
				$problems[] = 'PHP function ' . $fn . '() is missing (the GD extension), so Phoca Gallery cannot make thumbnails.';
			}
		}

		$root     = $this->pgImagesRoot();
		$writable = is_dir($root) && is_writable($root);

		if (!is_dir($root)) {
			$problems[] = 'images/phocagallery does not exist.';
		} elseif (!$writable) {
			$problems[] = 'images/phocagallery is not writable, so uploads and thumbnails will fail.';
		}

		$thumbsOn = (int) $params->get('enable_thumb_creation', 1) === 1;

		if (!$thumbsOn) {
			$warnings[] = 'Thumbnail creation is switched off in Phoca Gallery\'s Options (Phoca Gallery switches it off itself after a thumbnail error).';
		}

		// Both settings came with Phoca Gallery 6.1.4; its feed gives Joomla 5 the 5.1 line.
		$config      = (string) @file_get_contents(JPATH_ADMINISTRATOR . '/components/com_phocagallery/config.xml');
		$hasReencode = str_contains($config, 'name="upload_image_reencode"');
		$hasHarden   = str_contains($config, 'name="harden_folder"');

		$reencode    = $hasReencode ? (int) $params->get('upload_image_reencode', 2) : null;
		$harden      = $hasHarden ? (int) $params->get('harden_folder', 1) === 1 : null;
		$missing     = array_filter([
			$reencode === null || $reencode === 3 ? 're-encode uploaded images' : '',
			$harden !== true ? 'add rules that stop scripts running in new folders' : '',
		]);

		if ($config === '') {
			$warnings[] = 'Phoca Gallery\'s config.xml could not be read, so upload_limits.reencode and images_folder.harden_new are unknown (null).';
		} elseif ($missing) {
			$warnings[] = 'Phoca Gallery does not ' . implode(' or ', $missing) . ' on this site: '
				. ($hasReencode && $hasHarden
					? 'switched off in its Options.'
					: 'version ' . ($this->pgVersion() ?? 'unknown') . ' does not have the setting (null below); Phoca Gallery 6.1.4 and later do.')
				. ' Uploads through these tools are still refused with PHP or script code in them.';
		}

		if (trim((string) $params->get('youtube_api_key', '')) !== '' && ($youtube = $this->pgYoutubeWarning()) !== null) {
			$warnings[] = $youtube;
		}

		// Images: original present? thumbnails present?
		$rows = $db->setQuery(
			'SELECT id, catid, title, filename, extid FROM ' . $db->quoteName('#__phocagallery') . ' ORDER BY id', 0, 2000
		)->loadAssocList() ?: [];

		$missingOriginal = [];
		$missingThumbs   = [];

		foreach ($rows as $row) {
			if ($this->pgIsExternal($row)) {
				continue;
			}

			$info = $this->pgFileInfo((string) $row['filename']);

			if (!$info['original_exists']) {
				$missingOriginal[] = ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'filename' => (string) $row['filename']];
			} elseif (!$info['thumbnails']['small']['exists'] || !$info['thumbnails']['medium']['exists'] || !$info['thumbnails']['large']['exists']) {
				$missingThumbs[] = ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'filename' => (string) $row['filename']];
			}
		}

		if ($missingOriginal) {
			$problems[] = \count($missingOriginal) . ' image(s) point at an original file that is not in images/phocagallery; they show broken.';
		}

		if ($missingThumbs) {
			$warnings[] = \count($missingThumbs) . ' image(s) have no thumbnails yet; create_phocagallery_thumbnails makes them.';
		}

		$orphans = $db->setQuery(
			'SELECT a.id, a.title, a.catid FROM ' . $db->quoteName('#__phocagallery') . ' a LEFT JOIN ' . $db->quoteName('#__phocagallery_categories')
			. ' c ON c.id = a.catid WHERE c.id IS NULL', 0, 200
		)->loadAssocList() ?: [];

		if ($orphans) {
			$problems[] = \count($orphans) . ' image(s) belong to a category that no longer exists; they do not show anywhere.';
		}

		$counts = [
			'categories'             => $this->pgCount('phocagallery_categories'),
			'categories_unpublished' => $this->pgCount('phocagallery_categories', 'published = 0'),
			'categories_unapproved'  => $this->pgCount('phocagallery_categories', 'approved = 0'),
			'images'                 => $this->pgCount('phocagallery'),
			'images_unpublished'     => $this->pgCount('phocagallery', 'published = 0'),
			'images_unapproved'      => $this->pgCount('phocagallery', 'approved = 0'),
			'images_external'        => $this->pgCount('phocagallery', "extid <> '' AND extid <> '0'"),
			'category_comments'      => $this->pgTableExists('phocagallery_comments') ? $this->pgCount('phocagallery_comments') : null,
			'image_comments'         => $this->pgTableExists('phocagallery_img_comments') ? $this->pgCount('phocagallery_img_comments') : null,
			'category_ratings'       => $this->pgTableExists('phocagallery_votes') ? $this->pgCount('phocagallery_votes') : null,
			'image_ratings'          => $this->pgTableExists('phocagallery_img_votes') ? $this->pgCount('phocagallery_img_votes') : null,
			'tags'                   => $this->pgTableExists('phocagallery_tags') ? $this->pgCount('phocagallery_tags') : null,
			'users'                  => $this->pgTableExists('phocagallery_user') ? $this->pgCount('phocagallery_user') : null,
			'styles'                 => $this->pgTableExists('phocagallery_styles') ? $this->pgCount('phocagallery_styles') : null,
		];

		if ($counts['images_unapproved'] || $counts['categories_unapproved']) {
			$warnings[] = 'Items waiting for approval: ' . $counts['images_unapproved'] . ' image(s), ' . $counts['categories_unapproved'] . ' categor(y/ies). Unapproved items do not show on the site.';
		}

		$missingTables = [];

		foreach (['phocagallery_comments', 'phocagallery_img_comments', 'phocagallery_votes', 'phocagallery_votes_statistics', 'phocagallery_img_votes', 'phocagallery_img_votes_statistics', 'phocagallery_tags', 'phocagallery_tags_ref', 'phocagallery_user', 'phocagallery_styles', 'phocagallery_fb_users'] as $t) {
			if (!$this->pgTableExists($t)) {
				$missingTables[] = $t;
			}
		}

		if ($missingTables) {
			$problems[] = 'Phoca Gallery tables missing: ' . implode(', ', $missingTables) . '. Reinstall Phoca Gallery over itself.';
		}

		$enabled = (int) $db->setQuery(
			"SELECT enabled FROM " . $db->quoteName('#__extensions') . " WHERE type = 'component' AND element = 'com_phocagallery'"
		)->loadResult();

		if (!$enabled) {
			$problems[] = 'The Phoca Gallery component is disabled in Extensions: Manage.';
		}

		return ToolResult::json([
			'ok'               => $problems === [],
			'phoca_gallery'    => $this->pgVersion(),
			'joomla'           => JVERSION,
			'php'              => PHP_VERSION,
			'problems'         => $problems,
			'warnings'         => $warnings,
			'php_functions'    => $functions,
			'images_folder'    => [
				'path'       => 'images/phocagallery',
				'exists'     => is_dir($root),
				'writable'   => $writable,
				'harden_new' => $harden,
			],
			'thumbnails'       => [
				'creation_enabled' => $thumbsOn,
				'small'            => $params->get('small_image_width', 128) . 'x' . $params->get('small_image_height', 96),
				'medium'           => $params->get('medium_image_width', 256) . 'x' . $params->get('medium_image_height', 192),
				'large'            => $params->get('large_image_width', 640) . 'x' . $params->get('large_image_height', 480),
				'crop'             => (int) $params->get('crop_thumbnail', 5),
				'watermark'        => (int) $params->get('create_watermark', 0) === 1,
			],
			'upload_limits'    => [
				'max_bytes'      => (int) $params->get('upload_maxsize', 3145728),
				'max_resolution' => $params->get('upload_maxres_width', 3072) . 'x' . $params->get('upload_maxres_height', 2304)
					. ' (the setting; Phoca Gallery\'s upload check does not enforce it)',
				'reencode'       => $reencode,
			],
			'counts'           => $counts,
			'images_scanned'   => \count($rows),
			'missing_original' => \array_slice($missingOriginal, 0, 50),
			'missing_thumbnails' => \array_slice($missingThumbs, 0, 50),
			'orphan_images'    => \array_slice($orphans, 0, 50),
		]);
	}
}
