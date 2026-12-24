<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;

/**
 * What is in a module: pictures of a gallery, panels of an accordion, markers of a
 * map. None of them has an id that stays the same, so a tool names one by "ref": its
 * place and a few characters that change with its content. A ref that no longer fits
 * is refused, so nobody changes another item than the one they read.
 */
trait SmilepackItemsTrait
{
	protected static array $spItemWords = ['gallery' => ['picture', 'pictures'], 'accordion' => ['panel', 'panels'], 'map' => ['marker', 'markers']];

	/** The items as stored, in order. */
	protected function spRawItems(string $type, array $params): array
	{
		$v = $params['value'] ?? [];
		if ($type === 'gallery') {
			$v = is_array($v) ? ($v['items'] ?? []) : [];
		} elseif ($type === 'map' && is_string($v)) {
			$v = json_decode($v, true);
		}

		return is_array($v) ? array_values(array_filter($v, 'is_array')) : [];
	}

	protected function spPutItems(string $type, array &$params, array $items): void
	{
		$items = array_values($items);
		if ($type === 'gallery') {
			$params['value'] = ['items' => $items] + (is_array($params['value'] ?? null) ? $params['value'] : []);
		} elseif ($type === 'map') {
			$params['value'] = $items === [] ? '' : (string) json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		} else {
			$params['value'] = [];
			foreach ($items as $i => $item) {
				$params['value']['value' . $i] = $item;
			}
		}
	}

	protected function spRef(int $i, array $item): string
	{
		return ($i + 1) . ':' . substr(md5((string) json_encode($item)), 0, 6);
	}

	/** Where the item with this ref is. */
	protected function spFind(array $items, mixed $ref, string $label, array $row): int
	{
		$words = self::$spItemWords[$this->spTypeOf($row)];
		if (!is_string($ref) || !preg_match('/^(\d{1,5}):([0-9a-f]{6})$/D', $ref, $m)) {
			$this->spBad("$label must be a ref such as \"1:3fa2c4\", as get_smilepack_module gives it; " . $this->spGot($ref, 'text') . '.');
		}
		$i = (int) $m[1] - 1;
		if (!isset($items[$i]) || $this->spRef($i, $items[$i]) !== $ref) {
			$this->spBad("$label: no {$words[0]} fits " . $this->spShow($ref) . '. The ' . $words[1] . ' of ' . $this->spName($row) . ' have changed since; read them again with get_smilepack_module.');
		}

		return $i;
	}

	/** @return int[] places, in the order sent */
	protected function spFindAll(array $items, mixed $refs, string $label, array $row): array
	{
		if (!is_array($refs) || $refs === [] || !array_is_list($refs) || count($refs) > 1000) {
			$this->spBad("$label must be a list of refs, as get_smilepack_module gives them.");
		}
		$out = [];
		foreach ($refs as $j => $ref) {
			$i = $this->spFind($items, $ref, "{$label}[$j]", $row);
			if (in_array($i, $out, true)) {
				$this->spBad("{$label}[$j]: " . $this->spShow($ref) . ' is in the list twice.');
			}
			$out[] = $i;
		}

		return $out;
	}

	/** The items as the tools give them. */
	protected function spItemsOut(array $row, bool $full = true, int $from = 0, int $limit = 100): array
	{
		$type = $this->spTypeOf($row);
		$out  = [];
		foreach (array_slice($this->spRawItems($type, $row['params']), $from, $limit) as $n => $item) {
			$i     = $from + $n;
			$text  = static function (string $key) use ($item, $full): string {
				$v = is_scalar($item[$key] ?? '') ? (string) ($item[$key] ?? '') : '';

				return $full || mb_strlen($v) <= 300 ? $v : mb_substr($v, 0, 300) . '… (' . mb_strlen($v) . ' characters; full_text gives all)';
			};
			$out[] = ['ref' => $this->spRef($i, $item)] + match ($type) {
				'gallery'   => $this->spPictureOut($item, $text),
				'accordion' => ['title' => $text('title'), 'content' => $text('content')],
				'map'       => array_filter([
					'latitude'    => is_numeric($item['latitude'] ?? null) ? (float) $item['latitude'] : null,
					'longitude'   => is_numeric($item['longitude'] ?? null) ? (float) $item['longitude'] : null,
					'address'     => $text('address'),
					'label'       => $text('label'),
					'description' => $text('description'),
				], static fn ($v) => $v !== null && $v !== ''),
				default     => [],
			};
		}

		return $out;
	}

	protected function spPictureOut(array $item, callable $text): array
	{
		$file = str_replace('\\', '/', (string) (is_scalar($item['source'] ?? '') ? $item['source'] ?? '' : ''));
		$file = $file !== '' ? $file : str_replace('\\', '/', (string) (is_scalar($item['image'] ?? '') ? $item['image'] ?? '' : ''));
		$tags = array_map('intval', array_filter((array) ($item['tags'] ?? []), 'is_scalar'));

		return array_filter([
			'file'         => ltrim($file, '/'),
			'file_missing' => $this->spPictureMissing($item) ?: null,
			'description'  => $text('alt'),
			'descriptions' => array_filter((array) ($item['alt_text'] ?? []), static fn ($v) => is_string($v) && $v !== ''),
			'caption'      => $text('caption'),
			'tags'         => $tags,
		], static fn ($v) => $v !== null && $v !== '' && $v !== []);
	}

	/** Is none of the item's files on the site any more? */
	protected function spPictureMissing(array $item): bool
	{
		foreach (['source', 'thumbnail', 'image'] as $key) {
			$file = str_replace('\\', '/', (string) (is_scalar($item[$key] ?? '') ? $item[$key] ?? '' : ''));
			if ($file !== '' && !str_contains($file, '..') && is_file(JPATH_ROOT . '/' . ltrim($file, '/'))) {
				return false;
			}
		}

		return true;
	}

	/** @return array<string, float|string> one marker as Smile Pack's map editor stores it */
	protected function spMarker(array $sent, array $old, string $label): array
	{
		foreach (['latitude' => 90, 'longitude' => 180] as $key => $max) {
			if (!array_key_exists($key, $sent)) {
				if (!isset($old[$key])) {
					$this->spBad("$label needs $key.");
				}
				continue;
			}
			$v = $sent[$key];
			if ((!is_int($v) && !is_float($v) && !(is_string($v) && preg_match('/^-?\d{1,3}(\.\d{1,15})?$/D', $v))) || abs((float) $v) > $max) {
				$this->spBad("$label: $key must be a number from -$max to $max; " . $this->spGot($v, 'number') . '.');
			}
			$old[$key] = rtrim(rtrim(number_format((float) $v, 10, '.', ''), '0'), '.');
		}
		if ($this->spEdition() === 'free') {
			foreach (['label', 'description'] as $key) {
				if (($sent[$key] ?? '') !== '') {
					$this->spBad("$label: $key is for the info window that opens on a marker, and only Smile Pack Pro has that. Leave it out" . (($old[$key] ?? '') !== '' ? ', or send empty text to remove what is stored.' : '.'));
				}
			}
		}
		foreach (['address' => 500, 'label' => 255] as $key => $max) {
			if (array_key_exists($key, $sent)) {
				$old[$key] = $this->spLabel($sent[$key], "$label: $key", $max);
			}
		}
		if (array_key_exists('description', $sent)) {
			$old['description'] = $this->spHtml($sent['description'], "$label: description", false, 5000);
		}
		$id = $old['id'] ?? '';

		return [
			'id'          => is_scalar($id) && $id !== '' ? $id : base_convert(bin2hex(random_bytes(7)), 16, 36),
			'latitude'    => (string) $old['latitude'],
			'longitude'   => (string) $old['longitude'],
			'address'     => $old['address'] ?? '',
			'label'       => $old['label'] ?? '',
			'description' => $old['description'] ?? '',
		] + $old;
	}

	/** One panel of an accordion. */
	protected function spPanel(mixed $sent, array $old, string $label): array
	{
		if (!is_array($sent) || $sent === [] || array_is_list($sent)) {
			$this->spBad("$label must be an object such as {\"title\": \"…\", \"content\": \"<p>…</p>\"}.");
		}
		if (($more = array_diff(array_map('strval', array_keys($sent)), ['title', 'content'])) !== []) {
			$this->spBad("$label cannot hold " . $this->spShow(implode(', ', $more)) . '. It takes title and content.');
		}
		$out = ['title' => $old['title'] ?? '', 'content' => $old['content'] ?? ''] + $old;
		foreach (['title' => 2000, 'content' => 60000] as $key => $max) {
			if (array_key_exists($key, $sent)) {
				$out[$key] = $this->spHtml($sent[$key], "$label: $key", false, $max);
			}
		}
		if (trim(strip_tags((string) $out['title'], '<img>')) === '') {
			$this->spBad("$label needs a title: it is what visitors click on.");
		}

		return $out;
	}

	/**
	 * Saves the module after one item changed, and answers with what is different in it.
	 *
	 * @param string[] $keys the parts of the item to compare
	 */
	protected function spSaveItem(array $row, array $items, int $i, array $keys): ToolResult
	{
		$type   = $this->spTypeOf($row);
		$pick   = static fn (array $item): array => array_map(static fn ($key) => $item[$key] ?? '', array_combine($keys, $keys));
		$before = $pick($this->spRawItems($type, $row['params'])[$i]);
		$this->spPutItems($type, $row['params'], $items);
		$row  = $this->spStore($row);
		$now  = $this->spRawItems($type, $row['params'])[$i] ?? [];
		$diff = $this->spChanged($before, $pick($now));
		if (isset($diff['alt'])) {
			$diff = ['description' => $diff['alt']] + $diff;
		}
		if (isset($diff['alt_text'])) {
			$diff['descriptions'] = $diff['alt_text'];
		}

		return ToolResult::json([
			'ok'      => $pick($now) == $pick($items[$i]),
			'id'      => $row['id'],
			'ref'     => $this->spRef($i, $now),
			'changed' => array_diff_key($diff, ['alt' => 1, 'alt_text' => 1]) ?: new \stdClass(),
		] + $this->spAdvice($row));
	}
}
