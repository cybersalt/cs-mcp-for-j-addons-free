<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use NRFramework\Helpers\Widgets\GalleryManager2;

/**
 * Pictures of a gallery module.
 *
 * Smile Pack's plugin does the work when the module is saved: it takes a file out of
 * its own temporary folder, puts it under media/spgallery/<module id>/ and makes the
 * small sizes. So a picture is added by copying it there and saving. Only files that
 * are already under images, media or files can be picked. The paths of the finished
 * files are never taken from an argument: Smile Pack deletes what they point at.
 */
trait SmilepackGalleryTrait
{
	protected function spPicturesSchema(): array
	{
		return ['type' => 'array', 'items' => ['type' => 'object'], 'description' => 'Each {"file": "images/beach.jpg", "description": "text for people who cannot see it"}, on Smile Pack Pro also "caption". The file must be on this site already (jpg, jpeg, png or webp).'];
	}

	/**
	 * Adds pictures and saves the module.
	 *
	 * @param array[] $pictures file, description, descriptions, caption, tags
	 */
	protected function spAddPictures(array $row, array $pictures, int $limit, string $limitNote): array
	{
		$this->spNeedsPlugin('it puts the pictures of a gallery in place');
		$this->spNeedsPictures();
		$items = $this->spRawItems('gallery', $row['params']);
		$total = count($items) + count($pictures);
		if ($limit > 0 && $total > $limit) {
			$this->spBad($this->spName($row) . ' holds ' . $this->spCount(count($items), 'picture') . '; with these it would be ' . $total . ", and the limit is $limit. $limitNote");
		}
		$new = [];
		$mb  = $this->spIsPro() ? (float) ($row['params']['max_file_size'] ?? 0) : 0.0;
		foreach ($pictures as $i => $picture) {
			$label = "pictures[$i]";
			$file  = $this->spPictureFile($picture['file'] ?? null, "$label.file", $mb);
			$new[] = [$file, $this->spPictureTexts($picture, ['source' => '', 'image' => '', 'thumbnail' => '', 'slideshow' => '', 'caption' => '', 'alt' => '', 'tags' => []], $label)];
		}
		$dir  = GalleryManager2::getScopedTempFolder('module', '', $row['id']);
		$made = [];
		try {
			foreach ($new as [$file, $item]) {
				$info = pathinfo($file);
				$name = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', \Joomla\CMS\Language\Transliterate::utf8_latin_to_ascii($info['filename'])), '_') ?: 'picture';
				if ($this->spIsPro() && (string) ($row['params']['random_suffix'] ?? '0') === '1') {
					$name .= '_' . bin2hex(random_bytes(6));
				}
				$to = $dir . DIRECTORY_SEPARATOR . $name . '.' . strtolower($info['extension']);
				for ($n = 1; in_array($to, $made, true) || is_file($to); $n++) {
					$to = $dir . DIRECTORY_SEPARATOR . $name . '_' . $n . '.' . strtolower($info['extension']);
				}
				if (!$this->spQuiet(static fn () => \NRFramework\File::createDirs($dir)) || !@copy(JPATH_ROOT . '/' . $file, $to)) {
					$this->spBad('Smile Pack\'s temporary folder cannot be written to. check_smilepack_health says more.');
				}
				$made[]         = $to;
				$item['source'] = GalleryManager2::upload($to);
				$items[]        = $item;
			}
			$this->spPutItems('gallery', $row['params'], $items);
			$row = $this->spStore($row);
		} finally {
			foreach ($made as $file) {
				if (is_file($file)) {
					@unlink($file);
				}
			}
		}

		return $row;
	}

	/**
	 * Does this path lead to the picture folder of a gallery that this account cannot see?
	 * Such a file or folder is treated as one that is not there. Looks at where the path
	 * really ends up, however it is written.
	 */
	protected function spOthersPictures(string $path): bool
	{
		$at   = realpath(JPATH_ROOT . '/' . $path);
		$base = realpath(JPATH_ROOT . '/media/spgallery');
		if ($at === false || $base === false || $this->spActorIsSuper()) {
			return false;
		}
		$at   = str_replace('\\', '/', $at) . '/';
		$base = str_replace('\\', '/', $base) . '/';
		if ($at === $base || stripos($at, $base) !== 0) {
			return false;
		}
		$folder = explode('/', substr($at, strlen($base)))[0];

		return !in_array($folder, array_map('strval', array_column($this->spModules('gallery'), 'id')), true);
	}

	/** A picture on this site that can go into a gallery, with real image content. */
	protected function spPictureFile(mixed $v, string $label, float $mb): string
	{
		if ($v === null) {
			$this->spBad("$label is required.");
		}
		$file = $this->spFile($v, $label, ['jpg', 'jpeg', 'png', 'webp']);
		$abs  = JPATH_ROOT . '/' . $file;
		$size = @getimagesize($abs);
		$type = [IMAGETYPE_JPEG => ['jpg', 'jpeg'], IMAGETYPE_PNG => ['png'], IMAGETYPE_WEBP => ['webp']][$size[2] ?? 0] ?? [];
		if (!in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), $type, true)) {
			$this->spBad("$label: what is in " . $this->spShow($file) . ' is not a picture of the kind its name says.');
		}
		if ($size[0] * $size[1] > 40_000_000) {
			$this->spBad("$label: " . $this->spShow($file) . " is {$size[0]} by {$size[1]} pixels. The server would run out of memory making the small sizes; the limit here is 40 million pixels.");
		}
		if ($mb > 0 && filesize($abs) > $mb * 1048576) {
			$this->spBad("$label: " . $this->spShow($file) . " is larger than the $mb MB this module allows per picture.");
		}

		return $file;
	}

	/** Description, descriptions per language, caption and tags, checked and put into the item. */
	protected function spPictureTexts(mixed $sent, array $item, string $label, array $takes = ['file', 'description', 'descriptions', 'caption', 'tags']): array
	{
		if (!is_array($sent) || ($sent !== [] && array_is_list($sent))) {
			$this->spBad("$label must be an object such as {\"file\": \"images/beach.jpg\", \"description\": \"…\"}.");
		}
		if (($more = array_diff(array_map('strval', array_keys($sent)), $takes)) !== []) {
			$this->spBad("$label cannot hold " . $this->spShow(implode(', ', $more)) . '. It takes: ' . implode(', ', $takes) . '.');
		}
		$site = (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
		if (array_key_exists('description', $sent)) {
			$item['alt'] = $this->spLabel($sent['description'], "$label: description", 1000, true, true);
			if (!empty($item['alt_text']) && is_array($item['alt_text'])) {
				$item['alt_text'][$site] = $item['alt'];
			}
		}
		if (array_key_exists('descriptions', $sent)) {
			$texts = $sent['descriptions'];
			if (!is_array($texts) || $texts === [] || array_is_list($texts)) {
				$this->spBad("$label: descriptions must be an object with a text per language, such as {\"$site\": \"…\"}.");
			}
			$db    = $this->db;
			$known = $db->setQuery($db->getQuery(true)->select($db->quoteName('lang_code'))->from($db->quoteName('#__languages')))->loadColumn() ?: [];
			$now   = array_filter((array) ($item['alt_text'] ?? []), 'is_string');
			foreach ($texts as $tag => $text) {
				$now[$this->spEnum((string) $tag, "$label: descriptions, the language", $known)] = $this->spLabel($text, "$label: descriptions.$tag", 1000, true, true);
			}
			if (!isset($now[$site])) {
				if (($item['alt'] ?? '') === '') {
					$this->spBad("$label: descriptions needs the text in the site's own language, $site, too.");
				}
				$now[$site] = (string) $item['alt'];
			}
			// Smile Pack uses the texts per language only while this one is the same.
			$item['alt']      = $now[$site];
			$item['alt_text'] = $now;
		}
		if (array_key_exists('caption', $sent)) {
			if ($sent['caption'] !== '' && $this->spEdition() === 'free') {
				$this->spBad("$label: caption is the text under the large picture, and only Smile Pack Pro shows that. Leave it out" . (($item['caption'] ?? '') !== '' ? ', or send empty text to remove what is stored.' : '.'));
			}
			$item['caption'] = $this->spLabel($sent['caption'], "$label: caption", 2000, true, true);
		}
		if (array_key_exists('tags', $sent)) {
			$item['tags'] = $this->spPictureTags($sent['tags'], "$label: tags");
		}

		return $item;
	}

	/** Tags only Pro shows; its add-on fills this in. */
	protected function spPictureTags(mixed $v, string $label): array
	{
		$this->spBad("$label need Smile Pack Pro and are set with set_smilepack_gallery_image_tags of MCP for Smile Pack Pro.");
	}

	/**
	 * Deletes the files of pictures that are no longer in the module. Only files in the
	 * folder of this module, and only when no other gallery uses them.
	 *
	 * @param  array[] $gone
	 * @return int how many files went
	 */
	protected function spDeletePictureFiles(array $row, array $gone): int
	{
		$own  = 'media/spgallery/' . $row['id'] . '/';
		$used = [];
		$db   = $this->db;
		$all  = $db->setQuery($db->getQuery(true)->select($db->quoteName('params'))->from($db->quoteName('#__modules'))->where($db->quoteName('module') . ' = ' . $db->quote('mod_spgallery')))->loadColumn() ?: [];
		foreach ($all as $params) {
			foreach ($this->spRawItems('gallery', (array) json_decode((string) $params, true)) as $item) {
				$used += array_flip($this->spPictureFiles($item));
			}
		}
		$n = 0;
		foreach ($gone as $item) {
			foreach ($this->spPictureFiles($item) as $file) {
				if (str_starts_with($file, $own) && !str_contains($file, '..') && !isset($used[$file]) && is_file(JPATH_ROOT . '/' . $file) && @unlink(JPATH_ROOT . '/' . $file)) {
					$n++;
				}
			}
		}

		return $n;
	}

	/** Takes a folder away when nothing is left in it but the index.html and .htaccess that Smile Pack puts in each. */
	protected function spDeleteEmptyFolder(string $dir): bool
	{
		if (is_link($dir) || !is_dir($dir)) {
			return false;
		}
		$rest = [];
		foreach (array_diff(scandir($dir) ?: ['?'], ['.', '..']) as $name) {
			if (in_array($name, ['index.html', '.htaccess'], true) && is_file("$dir/$name")) {
				$rest[] = "$dir/$name";
			} elseif (!$this->spDeleteEmptyFolder("$dir/$name")) {
				return false;
			}
		}
		foreach ($rest as $file) {
			@unlink($file);
		}

		return @rmdir($dir);
	}

	/** @return string[] the files of one picture, from the site root */
	protected function spPictureFiles(array $item): array
	{
		$out = [];
		foreach (['source', 'image', 'thumbnail', 'slideshow'] as $key) {
			if (is_string($item[$key] ?? null) && $item[$key] !== '') {
				$out[] = ltrim(str_replace('\\', '/', $item[$key]), '/');
			}
		}

		return array_values(array_unique($out));
	}

	/** What an adding tool answers: the new pictures, and whether all of them got their files. */
	protected function spAdded(array $row, int $had, int $sent): array
	{
		$items = $this->spRawItems('gallery', $row['params']);
		$bad   = 0;
		foreach (array_slice($items, $had) as $item) {
			$bad += $this->spPictureMissing($item) || !is_string($item['thumbnail'] ?? null) && !is_string($item['slideshow'] ?? null) ? 1 : 0;
		}

		return array_filter([
			'ok'       => $bad === 0 && count($items) === $had + $sent,
			'id'       => $row['id'],
			'added'    => $this->spItemsOut($row, false, $had),
			'pictures' => count($items),
			'problem'  => $bad > 0 ? $bad . ' of the new pictures did not get ' . ($bad === 1 ? 'its' : 'their') . " small size. check_smilepack_health may say why." : null,
		], static fn ($v) => $v !== null);
	}
}
