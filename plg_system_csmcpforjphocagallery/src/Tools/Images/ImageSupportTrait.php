<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;

/**
 * Create and update share one path: the image form's fields, checked, then
 * Phoca Gallery's own image model save (file size and format, geo from EXIF,
 * alias, ordering, tags, plugin events), run inside pgRun() with
 * task = save2new so the save does not render its thumbnail page and exit;
 * the thumbnails are then made by pgCreateThumbnails().
 */
trait ImageSupportTrait
{
	protected function pgImageProperties(): array
	{
		$link = [
			'type'       => 'object',
			'properties' => [
				'link'   => ['type' => 'string', 'description' => 'http(s) URL; "" removes the link.'],
				'title'  => ['type' => 'string'],
				'target' => ['type' => 'string', 'enum' => ['_self', '_blank', '_parent', '_top']],
				'icon'   => ['type' => 'boolean', 'description' => 'Show the link icon.'],
			],
			'additionalProperties' => false,
		];

		return [
			'title'         => ['type' => 'string', 'description' => 'Made from the file name when empty.'],
			'alias'         => ['type' => 'string'],
			'category_id'   => ['type' => 'integer'],
			'filename'      => ['type' => 'string', 'description' => 'The image file, relative to images/phocagallery (e.g. "holiday/beach.jpg"); it must already be there (upload_phocagallery_image puts it there).'],
			'description'   => ['type' => 'string', 'description' => 'HTML; your Joomla Text Filters apply, as in the image form.'],
			'published'     => ['type' => 'boolean'],
			'approved'      => ['type' => 'boolean'],
			'language'      => ['type' => 'string'],
			'date'          => ['type' => 'string', 'description' => 'Y-m-d H:i:s'],
			'tags'          => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Phoca Gallery tag ids (list_phocagallery_tags); replaces the image\'s tags. Left out = tags kept.'],
			'latitude'      => ['type' => 'string', 'description' => 'Left empty, Phoca Gallery reads it from the photo\'s EXIF GPS.'],
			'longitude'     => ['type' => 'string'],
			'zoom'          => ['type' => 'integer'],
			'geotitle'      => ['type' => 'string'],
			'video_url'     => ['type' => 'string', 'description' => 'A YouTube video URL shown with the image; "" removes it.'],
			'vm_product_id' => ['type' => 'integer', 'description' => 'VirtueMart product to link to.'],
			'pc_product_id' => ['type' => 'integer', 'description' => 'Phoca Cart product to link to.'],
			'link1'         => $link,
			'link2'         => $link,
			'metakey'       => ['type' => 'string'],
			'metadesc'      => ['type' => 'string'],
			'robots'        => $this->pgRobotsSchema(),
			'author'        => ['type' => 'string'],
			'rights'        => ['type' => 'string'],
			'hits'          => ['type' => 'integer'],
		];
	}

	/**
	 * @return array{id:int,changed:string[],warnings:string[],thumbnails:?array}
	 */
	protected function pgSaveImage(User $actor, array $args, ?array $existing, bool $thumbnails = true): array
	{
		$warnings = [];
		$changed  = [];
		$data     = $existing ?? [
			'id' => 0, 'catid' => 0, 'title' => '', 'alias' => '', 'filename' => '', 'description' => '', 'published' => 1, 'approved' => 1,
			'language' => '*', 'latitude' => '', 'longitude' => '', 'zoom' => '', 'geotitle' => '', 'videocode' => '', 'vmproductid' => 0,
			'pcproductid' => 0, 'extlink1' => '', 'extlink2' => '', 'metakey' => '', 'metadesc' => '', 'metadata' => '', 'extid' => '', 'hits' => 0,
		];

		foreach (['title' => 'title', 'alias' => 'alias', 'description' => 'description', 'geotitle' => 'geotitle', 'latitude' => 'latitude', 'longitude' => 'longitude', 'metakey' => 'metakey', 'metadesc' => 'metadesc', 'date' => 'date'] as $arg => $col) {
			if (\array_key_exists($arg, $args)) {
				$data[$col] = \in_array($col, ['title', 'geotitle', 'metakey', 'metadesc'], true) ? $this->pgPlain((string) $args[$arg]) : trim((string) $args[$arg]);
				$changed[]  = $arg;
			}
		}

		if (\array_key_exists('title', $args) && mb_strlen($data['title']) > 250) {
			throw new \InvalidArgumentException('title is longer than 250 characters.');
		}

		if (\array_key_exists('date', $args) && $data['date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $data['date'])) {
			throw new \InvalidArgumentException('date must be Y-m-d H:i:s.');
		}

		foreach (['latitude', 'longitude'] as $geo) {
			if (\array_key_exists($geo, $args) && $data[$geo] !== '' && !is_numeric($data[$geo])) {
				throw new \InvalidArgumentException($geo . ' must be a number.');
			}
		}

		foreach (['published', 'approved'] as $flag) {
			if (\array_key_exists($flag, $args)) {
				$data[$flag] = (int) (bool) $args[$flag];
				$changed[]   = $flag;
			}
		}

		foreach (['zoom' => 'zoom', 'vm_product_id' => 'vmproductid', 'pc_product_id' => 'pcproductid', 'hits' => 'hits'] as $arg => $col) {
			if (\array_key_exists($arg, $args)) {
				$data[$col] = max(0, (int) $args[$arg]);
				$changed[]  = $arg;
			}
		}

		if (\array_key_exists('language', $args)) {
			$data['language'] = $this->pgLanguage((string) $args['language']);
			$changed[]        = 'language';
		}

		if (\array_key_exists('category_id', $args)) {
			$cat = (int) $args['category_id'];

			if (!$this->pgCategoryRow($cat)) {
				throw new \InvalidArgumentException('No Phoca Gallery category with id ' . $cat . ' (category_id).');
			}

			$data['catid'] = $cat;
			$changed[]     = 'category_id';
		}

		if (\array_key_exists('filename', $args)) {
			if ($existing && $this->pgIsExternal($existing)) {
				throw new \InvalidArgumentException('This image is hosted elsewhere (imported); it has no file to change.');
			}

			$file = $this->pgSafeRelPath((string) $args['filename']);

			if ($file === '' || !is_file($this->pgImagesRoot() . '/' . $file)) {
				throw new \InvalidArgumentException('images/phocagallery/' . $file . ' does not exist. Upload it first (upload_phocagallery_image) or pick one with list_phocagallery_folder.');
			}

			if (!\in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) {
				throw new \InvalidArgumentException('Phoca Gallery takes jpg, jpeg, png, gif, webp and avif images only.');
			}

			if (str_contains('/' . strtolower($file) . '/', '/thumbs/')) {
				throw new \InvalidArgumentException('That is one of Phoca Gallery\'s thumbnails, not an original.');
			}

			$data['filename'] = $file;
			$changed[]        = 'filename';
		}

		if (\array_key_exists('video_url', $args)) {
			$url = trim((string) $args['video_url']);

			if ($url !== '') {
				$code = $this->pgYoutubeCode($url);

				if ($code === '') {
					throw new \InvalidArgumentException('video_url must be a YouTube video URL (youtube.com/watch?v=…, youtu.be/…, /embed/, /shorts/).');
				}

				$url = 'https://www.youtube.com/watch?v=' . $code;
			}

			$data['videocode'] = $url;
			$changed[]         = 'video_url';
		}

		// The form's six link fields; Phoca Gallery's save joins them into extlinkN.
		foreach ([1, 2] as $n) {
			$current = $this->pgDecodeLink((string) ($data['extlink' . $n] ?? '')) ?? ['link' => '', 'title' => '', 'target' => '_self', 'icon' => '1'];

			if (\array_key_exists('link' . $n, $args)) {
				$in = (array) $args['link' . $n];

				if (\array_key_exists('link', $in)) {
					$url = trim((string) $in['link']);

					if ($url !== '' && (!preg_match('#^https?://[^\s"\'<>|]+$#i', $url) || !filter_var($url, FILTER_VALIDATE_URL))) {
						throw new \InvalidArgumentException('link' . $n . '.link must be an http(s) URL.');
					}

					$current['link'] = $url;
				}

				if (\array_key_exists('title', $in)) {
					// Phoca Gallery prints the title into a title="" attribute unescaped.
					$current['title'] = trim(str_replace(['"', '\'', '<', '>', '|'], '', strip_tags((string) $in['title'])));
				}

				if (\array_key_exists('target', $in)) {
					if (!\in_array($in['target'], ['_self', '_blank', '_parent', '_top'], true)) {
						throw new \InvalidArgumentException('link' . $n . '.target must be _self, _blank, _parent or _top.');
					}

					$current['target'] = (string) $in['target'];
				}

				if (\array_key_exists('icon', $in)) {
					$current['icon'] = (string) (int) (bool) $in['icon'];
				}

				$changed[] = 'link' . $n;
			}

			$data['extlink' . $n . 'link']   = $current['link'];
			$data['extlink' . $n . 'title']  = $current['title'];
			$data['extlink' . $n . 'target'] = $current['target'] !== '' ? $current['target'] : '_self';
			$data['extlink' . $n . 'icon']   = $current['icon'] !== '' ? $current['icon'] : '1';
		}

		$metadata = new \Joomla\Registry\Registry((string) ($data['metadata'] ?? ''));

		foreach (['robots', 'author', 'rights'] as $key) {
			if (\array_key_exists($key, $args)) {
				$metadata->set($key, $key === 'robots' ? $this->pgRobotsValue((string) $args[$key]) : $this->pgPlain((string) $args[$key]));
				$changed[] = $key;
			}
		}

		$data['metadata'] = $metadata->toArray();

		// Phoca Gallery deletes the image's tags when "tags" is missing: always send them.
		if (\array_key_exists('tags', $args)) {
			$tags  = array_values(array_unique(array_filter(array_map('intval', (array) $args['tags']), static fn (int $t): bool => $t > 0)));
			$known = $this->pgTagTitles($tags);

			foreach ($tags as $t) {
				if (!isset($known[$t])) {
					throw new \InvalidArgumentException('No Phoca Gallery tag with id ' . $t . ' (list_phocagallery_tags).');
				}
			}

			$data['tags'] = $tags;
			$changed[]    = 'tags';
		} else {
			$data['tags'] = $existing ? $this->pgImageTagIds((int) $existing['id']) : [];
		}

		if (!$existing) {
			if ((int) $data['catid'] <= 0) {
				throw new \InvalidArgumentException('category_id is required.');
			}

			if ((string) $data['filename'] === '') {
				throw new \InvalidArgumentException('filename is required.');
			}
		} elseif (!$changed) {
			throw new \InvalidArgumentException('Nothing to change: send at least one field.');
		}

		$data['extid'] = (string) ($data['extid'] ?? '');
		$data['zoom']  = (string) ($data['zoom'] ?? '') === '0' ? '' : (string) ($data['zoom'] ?? '');

		$id = (int) $this->pgRun($actor, function () use ($data, $existing): int {
			if ($existing && (int) $existing['checked_out'] > 0 && (int) $existing['checked_out'] !== (int) \Joomla\CMS\Factory::getUser()->id) {
				throw new \RuntimeException('Image ' . (int) $existing['id'] . ' is checked out by user ' . (int) $existing['checked_out'] . '. Check it in first (core\'s checkin_items).');
			}

			$model = $this->pgModel('PhocaGalleryImg');
			$data  = $this->pgFilterText($data, ['description']);

			if (!$model->save($data)) {
				throw new \RuntimeException('Phoca Gallery did not save the image: ' . $this->pgModelError($model, 'unknown error') . '.');
			}

			return (int) $model->getState($model->getName() . '.id');
		}, ['task' => 'save2new']);

		if ($id <= 0) {
			throw new \RuntimeException('Phoca Gallery reported the image saved but returned no id.');
		}

		$thumbs = null;
		$row    = $this->pgImageRow($id);

		if ($thumbnails && $row && !$this->pgIsExternal($row) && (!$existing || \in_array('filename', $changed, true) || !$this->pgThumbsComplete((string) $row['filename']))) {
			$thumbs = $this->pgRun($actor, fn (): array => $this->pgCreateThumbnails((string) $row['filename'], false));
		}

		return ['id' => $id, 'changed' => $changed, 'warnings' => $warnings, 'thumbnails' => $thumbs];
	}

	protected function pgThumbsComplete(string $filename): bool
	{
		$t = $this->pgFileInfo($filename)['thumbnails'];

		return $t['small']['exists'] && $t['medium']['exists'] && $t['large']['exists'];
	}

	/** The video id from a YouTube URL, by the same rules as Phoca Gallery's PhocaGalleryYoutube::getCode(). */
	protected function pgYoutubeCode(string $url): string
	{
		$parts = parse_url(trim($url));

		if (!\is_array($parts) || empty($parts['host']) || !\in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
			return '';
		}

		$host = preg_replace('/^(www\.|m\.|music\.)/', '', strtolower($parts['host']));
		$path = (string) ($parts['path'] ?? '');
		$code = '';

		if ($host === 'youtu.be') {
			$code = trim($path, '/');
		} elseif ($host === 'youtube.com' || $host === 'youtube-nocookie.com') {
			if ($path === '/watch') {
				parse_str((string) ($parts['query'] ?? ''), $q);
				$code = \is_string($q['v'] ?? null) ? $q['v'] : '';
			} elseif (preg_match('#^/(?:embed|v|shorts|live)/([^/?\#]+)#', $path, $m)) {
				$code = $m[1];
			}
		}

		return preg_match('/^[A-Za-z0-9_-]{11}$/', $code) ? $code : '';
	}
}
