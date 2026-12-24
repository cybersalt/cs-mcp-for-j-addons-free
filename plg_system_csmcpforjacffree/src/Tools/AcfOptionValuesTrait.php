<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools;

\defined('_JEXEC') or die;

/**
 * The options of a field type: checking what is sent, turning it into what the
 * vendor's form stores, and back.
 *
 * Most of these values are printed on the page as they are, so each kind has its own
 * rule about what may be in it.
 */
trait AcfOptionValuesTrait
{
	/** Access levels of the field that is filled in or changed. */
	protected array $acfShownTo = [];

	protected static array $acfDevices = ['desktop', 'tablet', 'mobile'];

	/** File types visitors may upload and an upload field may hold: none that a server runs or a browser takes for a page. */
	protected static array $acfMayUpload = [
		'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico', 'tif', 'tiff', 'heic', 'heif', 'psd', 'ai', 'eps', 'indd', 'raw', 'dng',
		'pdf', 'doc', 'docx', 'dot', 'dotx', 'odt', 'ott', 'rtf', 'txt', 'md', 'pages', 'epub', 'mobi',
		'csv', 'tsv', 'xls', 'xlsx', 'xlt', 'xltx', 'ods', 'ots', 'numbers', 'ppt', 'pptx', 'pps', 'ppsx', 'pot', 'potx', 'odp', 'otp', 'odg', 'key',
		'zip', 'rar', '7z', 'gz', 'tgz', 'tar', 'bz2',
		'mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus', 'flac', 'wma', 'aif', 'aiff', 'mid', 'midi',
		'mp4', 'm4v', 'webm', 'ogv', 'mov', 'avi', 'mkv', 'wmv', 'mpg', 'mpeg', '3gp', 'srt', 'vtt',
		'ics', 'vcf', 'gpx', 'kmz', 'dwg', 'dxf', 'stl', 'step', 'stp', 'woff', 'woff2', 'ttf', 'otf',
	];

	/** What a new field starts with: the same as the vendor's empty form. */
	protected function acfDefaults(string $type): array
	{
		$out = [];
		foreach ($this->acfOptions($type) as $name => $def) {
			if ($name === 'generate_faq') {
				continue;
			}
			$this->acfPut($out, $def['path'], $this->acfDefault($def));
		}

		return array_filter($out, static fn ($v) => $v !== null);
	}

	protected function acfDefault(array $def): mixed
	{
		$start = $def['default'];
		switch ($def['kind']) {
			case 'choices':
				return $start === '' ? null : explode(',', $start);
			case 'ids':
				return null;
			case 'choice':
				return $start !== '' || isset($def['choices']['']) ? $start : (string) (array_values($def['choices'])[0] ?? '');
			case 'border':
				return ['style' => 'none', 'width' => $def['width'], 'color' => $def['colour']];
			case 'imagesize':
				return $def['start'];
			case 'place':
				return ['coordinates' => '', 'address' => ''];
			case 'devices':
				$each = [];
				foreach (self::$acfDevices as $device) {
					$v             = $def['defaults'][$device] ?? '';
					$each[$device] = match ($def['each']) {
						'size'    => is_array($v) ? $v + ['value' => '', 'unit' => $def['units'][0]] : ['value' => '', 'unit' => $def['units'][0]],
						'number'  => (string) (is_array($v) ? $v['value'] ?? '' : $v),
						default   => $this->acfSides(['', '', '', ''], 'px', $def['each']),
					};
				}

				return $def['inner'] === '' ? $each : [$def['inner'] => $each];
		}

		return $start;
	}

	/**
	 * Puts the options that were sent into what is stored. Nothing else changes.
	 *
	 * @return array the new fieldparams
	 */
	protected function acfApplyOptions(string $type, array $stored, mixed $options): array
	{
		if (!is_array($options) || ($options !== [] && array_is_list($options))) {
			$this->acfBad('options must be an object with option names and values, for example {"' . (array_key_first($this->acfOptions($type)) ?? 'name') . '": …}.');
		}
		$defs = $this->acfOptions($type);
		foreach ($options as $name => $value) {
			$name = (string) $name;
			$def  = $defs[$name] ?? null;
			if ($def === null) {
				if (in_array($name, self::$acfProOptions[$type] ?? [], true)) {
					$this->acfRequirePro("The option $name of $type");
				}
				$this->acfBad("$type has no option named " . $this->acfShow($name) . '. Options: ' . (implode(', ', array_keys($defs)) ?: '(none)') . '.');
			}
			if ($value === null) {
				$this->acfBad("options.$name is null. Leave it out to keep what is stored, or send the value it should have.");
			}
			if ($def['pro']) {
				$this->acfRequirePro("The option $name of $type");
			}
			$short = "$type.$name";
			if (is_string($value) && in_array($value, self::$acfProChoices[$short] ?? [], true)) {
				$this->acfRequirePro("The choice $value for the option $name of $type");
			}
			$new = $this->acfOptionIn($def, $value, "options.$name", $this->acfGet($stored, $def['path']));
			if ($new === [] && count($def['path']) === 1) {
				// As the form leaves it when nothing is chosen.
				unset($stored[$name]);
			} else {
				$this->acfPut($stored, $def['path'], $new);
			}
		}
		$this->acfCheckOptions($type, $stored, array_map('strval', array_keys($options)));

		return $stored;
	}

	/** What one option alone cannot tell. Only looks at options that were sent, so older settings never block a change. */
	protected function acfCheckOptions(string $type, array $p, array $sent): void
	{
		$is    = static fn (string $name, string $value): bool => (string) ($p[$name] ?? '') === $value;
		$empty = static fn (string $name): bool => ($p[$name] ?? '') === '' || ($p[$name] ?? null) === [];
		$need  = function (string $because, string $needed, string $what) use ($sent, $empty): void {
			if (array_intersect([$because, $needed], $sent) !== [] && $empty($needed)) {
				$this->acfBad("options.$because: this choice needs $needed, $what.");
			}
		};
		if ($type === 'acfcountdown') {
			$is('action', 'redirect') && $need('action', 'redirect_url', 'the address to go to');
			$is('action', 'message') && $need('action', 'finish_text', 'the text to show');
			$is('preset_source', 'custom') && $need('preset_source', 'format', 'the text with {days}, {hours}, {minutes} and {seconds}');
		}
		if ($type === 'acfpaypal') {
			$is('type', 'subscription') && $need('type', 'billing_interval', 'the number of days between payments');
			$is('button_style', 'image') && $need('button_style', 'button_style_image', 'the picture of the button');
			$is('sandbox_mode', '1') && $need('sandbox_mode', 'sandbox_account', 'the PayPal test account');
		}
		if ($type === 'acfarticles') {
			$is('articles_type', 'linked') && $need('articles_type', 'articles_fields', 'the ids of the fields that hold the links');
			foreach (['category' => 'the ids of the categories', 'tag' => 'the ids of the tags', 'author' => 'the ids of the users'] as $filter => $what) {
				$is("filters_{$filter}_enabled", '1') && $need("filters_{$filter}_enabled", "filters_{$filter}_value", $what);
			}
			if (preg_grep('/^filters_/', $sent) !== []) {
				$this->acfArticleChoices(['fieldparams' => $p], [], '', 1);
			}
			str_contains((string) ($p['layout'] ?? ''), 'custom') && $need('layout', 'custom_layout', 'the HTML of one article');
			$max = (int) ($p['max_articles'] ?? 0);
			if (array_intersect(['min_articles', 'max_articles'], $sent) !== [] && $max > 0 && (int) ($p['min_articles'] ?? 0) > $max) {
				$this->acfBad('options.min_articles is larger than max_articles.');
			}
		}
		if (in_array($type, ['acfupload', 'acfchainedfields'], true) && $is('layout', 'custom')) {
			$need('layout', 'custom_layout', 'the HTML to show');
		}
		if ($type === 'acfaddress' && $is('layout_type', 'custom')) {
			$need('layout_type', 'custom_layout', 'the HTML to show');
		}
		if ($type === 'acfchainedfields') {
			$is('data_source', 'csv_file') && $need('data_source', 'data_source_csv', 'the path of a CSV file');
			if (array_intersect(['data_source_custom', 'separator'], $sent) !== [] && $is('data_source', 'custom')) {
				$this->acfCheckCsv((string) ($p['data_source_custom'] ?? ''), (string) ($p['separator'] ?? ',') ?: ',');
			}
		}
		if ($type === 'acfvideo') {
			$is('coverImageType', 'custom') && $need('coverImageType', 'coverImage', 'the path of the picture');
		}
		if ($type === 'acfgallery') {
			$mark = (array) ($p['watermark'] ?? []);
			if (($mark['type'] ?? '') === 'image' && ($mark['image'] ?? '') === '' && array_intersect(['watermark.type', 'watermark.image'], $sent) !== []) {
				$this->acfBad('options.watermark.type: an image watermark needs watermark.image, the path of the picture.');
			}
			if (($mark['type'] ?? '') === 'text' && ($mark['text_preset'] ?? '') === 'custom' && ($mark['text'] ?? '') === '' && array_intersect(['watermark.type', 'watermark.text_preset', 'watermark.text'], $sent) !== []) {
				$this->acfBad('options.watermark.text_preset: custom needs watermark.text, the text to print.');
			}
		}
	}

	protected function acfOptionIn(array $def, mixed $v, string $label, mixed $stored): mixed
	{
		switch ($def['kind']) {
			case 'bool':
				return $this->acfBool($v, $label) ? '1' : '0';
			case 'choice':
				$v = is_bool($v) && isset($def['choices']['0'], $def['choices']['1']) ? ($v ? '1' : '0') : $v;

				return (string) $def['choices'][$this->acfEnum($v, $label, array_keys($def['choices']))];
			case 'choices':
				if (!is_array($v) || !array_is_list($v)) {
					$this->acfBad("$label must be a list with some of " . implode(', ', array_keys($def['choices'])) . '; got ' . $this->acfShow($v) . '.');
				}

				return array_values(array_unique(array_map(fn ($x) => $this->acfEnum($x, "$label (each)", array_keys($def['choices'])), $v)));
			case 'number':
				return $v === '' ? '' : (string) $this->acfInt($v, $label, $def['min'], $def['max']);
			case 'pixels':
				return (string) $this->acfInt($v, $label, 1, 5000);
			case 'hex':
				if (!is_string($v) || !preg_match('/^(#([0-9a-f]{3}){1,2})?$/iD', $v)) {
					$this->acfBad("$label must be a colour written as #336699; got " . $this->acfShow($v) . '.');
				}

				return $v;
			case 'colour':
				return $v === '' ? '' : $this->acfColour($v, $label);
			case 'image':
				return $v === '' ? '' : $this->acfFile($v, $label, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'avif']);
			case 'file':
				return $v === '' ? '' : $this->acfFile($v, $label, $def['more']);
			case 'folder':
				return $this->acfFolder($v, $label, (string) $def['more']);
			case 'html':
				return $this->acfHtml($v, $label, (string) $def['more']);
			case 'csv':
				return $this->acfCsvIn($v, $label);
			case 'separator':
				if (!is_string($v) || !preg_match('/^[,;|\t:]$/D', $v)) {
					$this->acfBad("$label must be one of the characters , ; | : or a tab.");
				}

				return $v;
			case 'ids':
				return $this->acfIdList($v, $label, $def);
			case 'url':
				return $v === '' ? '' : $this->acfUrl($v, $label);
			case 'attribute':
				return $this->acfAttribute($v, $label);
			case 'label':
				return $this->acfLabel($v, $label);
			case 'timeformat':
				$v = $this->acfAttribute($v, $label, 40);
				if (!preg_match('/[gGhH]/', $v)) {
					$this->acfBad("$label must be a time format such as H:i or g:i A.");
				}

				return $v;
			case 'class':
				if (!is_string($v) || !preg_match('#^[A-Za-z0-9_ :/.\[\]-]{0,255}$#D', $v)) {
					$this->acfBad("$label must be CSS class names, separated by spaces; got " . $this->acfShow($v) . '.');
				}

				return trim($v);
			case 'csssize':
				$v = is_int($v) ? $v . 'px' : $v;
				if (!is_string($v) || !preg_match('/^(auto|\d{1,5}(\.\d{1,3})?(px|%|em|rem|vh|vw)?)$/D', $v)) {
					$this->acfBad("$label must be a size such as 400px or 100%; got " . $this->acfShow($v) . '.');
				}

				return $v;
			case 'regex':
				$v = $this->acfString($v, $label, 200);
				if ($v !== '' && @preg_match('/' . $v . '/', '') === false) {
					$this->acfBad("$label must be a regular expression such as \\.pdf$; got " . $this->acfShow($v) . '.');
				}
				$this->acfCheckTags((string) preg_replace('/(?<!^)\{\d{1,4}(,\d{0,4})?\}/', '', $v), $label);

				return $v;
			case 'module':
				return $v === '' ? '' : (string) $this->acfModuleId($v, $label);
			case 'paypal':
				if ($v !== '' && (!is_string($v) || (!filter_var($v, FILTER_VALIDATE_EMAIL) && !preg_match('/^[A-Z0-9]{13}$/D', $v)) || preg_match('/["\'<>{}]/', $v))) {
					$this->acfBad("$label must be the email address or the merchant id of a PayPal account; got " . $this->acfShow($v) . '.');
				}

				return $v;
			case 'locale':
				if (!is_string($v) || !preg_match('/^[a-z]{2}_[A-Z]{2}$/D', $v)) {
					$this->acfBad("$label must be a language code such as en_US; got " . $this->acfShow($v) . '.');
				}

				return $v;
			case 'currency':
				return $this->acfCurrencyCode($v, $label);
			case 'country':
				return $v === '' ? '' : $this->acfCountryCode($v, $label);
			case 'attributes':
				$v = $this->acfString($v, $label, 1000);
				if ($v !== '') {
					$this->acfRequireRaw($label);
				}
				if (preg_match('/[<>]/', $v)) {
					$this->acfBad("$label takes HTML attributes only, such as loading=\"lazy\".");
				}
				$this->acfCheckTags($v, $label);

				return $v;
			case 'onclick':
				$v = $this->acfCode($v, $label, false);
				if (preg_match('/["<>]/', $v)) {
					$this->acfBad("$label ends up inside an HTML attribute: use single quotes, and &lt; or &gt; for < and >.");
				}

				return $v;
			case 'filetypes':
				return $this->acfFileTypes($v, $label);
			case 'unsafe':
				$on = $this->acfBool($v, $label);
				if ($on && (string) $stored !== '1') {
					$this->acfRequireSuperUser($this->acfActor, "$label lets visitors upload files without the check for dangerous content.");
				}

				return $on ? '1' : '0';
			case 'place':
				return $this->acfPlace($v, $label);
			case 'border':
				return $this->acfBorder($v, $label);
			case 'imagesize':
				return $this->acfImageSize($v, $label, $def['fixed']);
			case 'devices':
				return $this->acfDevicesIn($def, $v, $label, $stored);
		}
		throw new \LogicException('Unknown option kind ' . $def['kind']);
	}

	/** A stored option in the shape the tools take. */
	protected function acfOptionOut(array $def, mixed $s): mixed
	{
		if ($s === null) {
			return null;
		}
		switch ($def['kind']) {
			case 'bool':
			case 'unsafe':
				return (string) (is_scalar($s) ? $s : '') === '1';
			case 'choice':
				$found = array_search((string) (is_scalar($s) ? $s : ''), array_map('strval', $def['choices']), true);

				return $found === false ? $s : (string) $found;
			case 'number':
			case 'pixels':
			case 'module':
				return is_string($s) && preg_match('/^-?\d{1,18}$/D', $s) ? (int) $s : $s;
			case 'ids':
				return array_map('intval', (array) $s);
			case 'colour':
				return $s === 'none' ? '' : $s;
			case 'border':
				$s = (array) $s;

				return in_array($s['style'] ?? 'none', ['', 'none'], true) ? 'none' : trim(($s['width'] ?? '') . 'px ' . $s['style'] . ' ' . ($s['color'] ?? ''));
			case 'imagesize':
				$s = (array) $s;

				return match ((string) ($s['by'] ?? 'disabled')) {
					'custom' => ($s['width'] ?? '') . 'x' . ($s['height'] ?? ''),
					'width'  => ['width' => (int) ($s['width'] ?? 0)],
					'height' => ['height' => (int) ($s['height'] ?? 0)],
					default  => 'original',
				};
			case 'place':
				$s = (array) $s;

				return ($s['coordinates'] ?? '') === '' ? '' : ['coordinates' => $s['coordinates'], 'address' => $s['address'] ?? ''];
			case 'devices':
				$s   = $def['inner'] === '' ? (array) $s : (array) (((array) $s)[$def['inner']] ?? []);
				$out = [];
				foreach (self::$acfDevices as $device) {
					$out[$device] = $this->acfEachOut($def, $s[$device] ?? '');
				}

				return count(array_unique($out, SORT_REGULAR)) === 1 ? $out['desktop'] : $out;
		}

		return $s;
	}

	// -------------------------------------------------------------- one by one

	/** A folder for files, always inside images, files or media. */
	protected function acfFolder(mixed $v, string $label, string $own): string
	{
		$sent = trim($this->acfString($v, $label, 255));
		$v    = trim(str_replace('\\', '/', $sent), '/');
		if ($sent === '' && $own === '') {
			return '';
		}
		$this->acfCheckTags($v, $label, $own);
		$plain = $own === '' ? $v : str_replace($this->acfAllowedTags($own), 'x', $v);
		// A tag can come out empty: an item without a category, a category without an alias.
		$empty = trim((string) preg_replace('#/+#', '/', $this->acfTagsOut((string) preg_replace('/\{(?:acf\.file\.\w+|acf\.field\.id|field\.field_id)\}/', 'x', $v))), '/');
		if ($own !== '' && (preg_match('#^media/[^/]*\{#', $v) || (!in_array($empty, ['images', 'files', 'media'], true) && !$this->acfInMediaFolder($empty)))) {
			$this->acfBad("$label: with a tag that comes out empty, " . $this->acfShow($v) . ' could lead to a folder that is not for uploads. Use a fixed name first, such as media/acfupload, and no tag at a place where taking it out leaves a name that starts with a dot.');
		}
		if ($own === '' && in_array($plain, ['images', 'files'], true)) {
			return $v;
		}
		if (!$this->acfInMediaFolder($plain)) {
			$this->acfBad("$label must be a folder inside images, files or media, such as images/downloads" . ($own !== '' ? ($own === 'gallery' ? ' or media/acfgallery/{field.item_id}' : ' or media/acfupload/{acf.item.id}') : '') . ', and not one of Joomla\'s own folders there; got ' . $this->acfShow($v) . '.');
		}
		if ($own === 'folder' && (preg_match('#^media/acfgallery(/|$)#iD', $plain) || preg_match('#^media/acfgallery(/|$)#iD', $empty))) {
			$this->acfBad("$label: media/acfgallery is where galleries keep their pictures. Take another folder, such as media/acfupload.");
		}
		if ($own === 'folder' && str_contains(basename(str_replace($this->acfAllowedTags($own), '', $v)), '.') && !str_ends_with($v, '.{acf.file.extension}')) {
			$this->acfBad("$label: a dot in the last part makes it the name of a file. Leave the dot out, or end with .{acf.file.extension}.");
		}
		if ($own === 'gallery' && preg_match('#^media/(acfupload(/|$)|acfgallery/[^/{}]+/\d+(/|$))#iD', $v)) {
			$this->acfBad("$label: " . $this->acfShow($v) . ' is where other fields or items keep their files. Take a folder with {field.item_id} in it, or one of its own.');
		}
		$fixed = rtrim((string) preg_replace('/\{.*$/sD', '', $v), '/');
		for ($part = $fixed; $part !== '' && $part !== '.'; $part = dirname($part)) {
			if (file_exists(JPATH_ROOT . '/' . $part)) {
				if (!is_dir(JPATH_ROOT . '/' . $part) || !$this->acfReallyInside($part)) {
					$this->acfBad("$label: " . $this->acfShow($part) . ' is not a folder inside the media folders.');
				}
				break;
			}
		}
		if ($own === '' && (!is_dir(JPATH_ROOT . '/' . $v) || !$this->acfMaySeeFolder($v))) {
			$this->acfBad("$label: there is no folder " . $this->acfShow($v) . ' on this site, or it belongs to an item the account this AI app acts for may not see. create_media_folder makes one.');
		}

		return $v;
	}

	protected function acfFileTypes(mixed $v, string $label): string
	{
		$v = is_array($v) && array_is_list($v) ? implode(',', array_map(fn ($x) => $this->acfString($x, $label, 100), $v)) : $this->acfString($v, $label, 1000);
		$out = [];
		foreach (array_filter(array_map('trim', explode(',', strtolower($v)))) as $one) {
			$ending = ltrim($one, '.');
			if (!in_array($ending, self::$acfMayUpload, true)) {
				$this->acfBad("$label: " . $this->acfShow($one) . (str_contains($one, '/')
					? ' is a kind of file. Name the endings instead, such as .jpg, .png, .pdf.'
					: ' is not one of the file endings accepted here: ' . implode(', ', self::$acfMayUpload) . '.'));
			}
			$out[] = '.' . $ending;
		}
		if ($out === []) {
			$this->acfBad("$label cannot be empty: name the file types visitors may upload.");
		}

		return implode(', ', array_unique($out));
	}

	protected function acfCsvIn(mixed $v, string $label): string
	{
		if (is_array($v)) {
			$this->acfBad("$label must be text: one line per combination, the first line with the names of the levels.");
		}
		$v = $this->acfHtml((string) preg_replace('/\R/u', "\n", $this->acfString($v, $label, 1000000)), $label);
		$lines = array_values(array_filter(array_map('trim', explode("\n", $v)), static fn ($l) => $l !== ''));

		// The form stores what a browser sends.
		return implode("\r\n", $lines);
	}

	protected function acfCheckCsv(string $data, string $separator): void
	{
		$lines = $data === '' ? [] : explode("\r\n", $data);
		if ($lines === []) {
			return;
		}
		$width = count(explode($separator, $lines[0]));
		if (count($lines) < 2 || $width < 2) {
			$this->acfBad('options.data_source_custom needs a first line with the names of at least two levels and one line per combination, separated by ' . $this->acfShow($separator) . '.');
		}
		foreach ($lines as $i => $line) {
			if (count(explode($separator, $line)) !== $width) {
				$this->acfBad('options.data_source_custom: line ' . ($i + 1) . ' has ' . count(explode($separator, $line)) . " parts, the first line has $width. The separator is " . $this->acfShow($separator) . '.');
			}
		}
	}

	protected function acfIdList(mixed $v, string $label, array $def): array
	{
		if ($v === []) {
			return [];
		}
		$ids   = $this->acfIds($v, $label);
		$table = (string) $def['more'];
		if (!in_array(str_replace('#__', $this->db->getPrefix(), $table), $this->db->getTableList(), true)) {
			$this->acfBad("$label: this site has no " . $def['what'] . 's.');
		}
		$q = $this->db->getQuery(true)->select($this->db->quoteName('id'))->from($this->db->quoteName($table))->whereIn($this->db->quoteName('id'), $ids);
		if ($table === '#__categories') {
			$q->where($this->db->quoteName('extension') . " = 'com_content'");
		}
		if (in_array($table, ['#__categories', '#__tags', '#__fields'], true)) {
			$this->acfOnlyMyLevels($q, 'access');
		}
		if ($table === '#__fields') {
			$q->where($this->db->quoteName('type') . " = 'acfarticles'");
		}
		$missing = array_diff($ids, array_map('intval', $this->db->setQuery($q)->loadColumn() ?: []));
		if ($missing !== []) {
			$this->acfBad("$label: there is no " . $def['what'] . ($table === '#__fields' ? ' of the type acfarticles' : '') . ' with id ' . implode(', ', $missing) . ' that the account this AI app acts for may see.');
		}

		return array_map('strval', $ids);
	}

	protected function acfModuleId(mixed $v, string $label): int
	{
		$id = $this->acfInt($v, $label, 1);
		$q  = $this->db->getQuery(true)->select($this->db->quoteName(['title', 'access']))->from($this->db->quoteName('#__modules'))
			->where($this->db->quoteName('id') . ' = ' . $id)->where($this->db->quoteName('client_id') . ' = 0');
		$this->acfOnlyMyLevels($q, 'access');
		$module = $this->db->setQuery($q)->loadAssoc();
		if (!is_array($module)) {
			$this->acfBad("$label: there is no site module with id $id that the account this AI app acts for may see.");
		}
		// The field shows the module without asking for the module's own access level.
		$more = array_diff_key($this->acfAudience($this->acfShownTo), $this->acfAudience([(int) $module['access']]));
		if ($more !== []) {
			$this->acfAsk('The module ' . $this->acfShow($module['title']) . ' is for the access level ' . $this->acfShow($this->acfLevelTitle((int) $module['access'])) . ', the field for '
				. implode(' and ', array_map(fn ($l) => $this->acfShow($this->acfLevelTitle($l)), $this->acfShownTo)) . '. Through the field these user groups can see the module too: ' . $this->acfNames($more) . '.');
		}

		return $id;
	}

	protected function acfPlace(mixed $v, string $label): array
	{
		if ($v === '') {
			return ['coordinates' => '', 'address' => ''];
		}
		if (is_string($v)) {
			$v = ['coordinates' => $v];
		}
		if (!is_array($v) || !is_string($v['coordinates'] ?? null) || array_diff(array_keys($v), ['coordinates', 'address']) !== []
			|| !preg_match('/^\s*(-?\d{1,2}(?:\.\d{1,15})?)\s*,\s*(-?\d{1,3}(?:\.\d{1,15})?)\s*$/D', $v['coordinates'], $m) || abs((float) $m[1]) > 90 || abs((float) $m[2]) > 180) {
			$this->acfBad("$label must be coordinates such as \"49.2827,-123.1207\", or {\"coordinates\", \"address\"}; got " . $this->acfShow($v) . '.');
		}

		return ['coordinates' => $m[1] . ',' . $m[2], 'address' => $this->acfAttribute($v['address'] ?? '', "$label.address")];
	}

	protected function acfBorder(mixed $v, string $label): array
	{
		if ($v === 'none' || $v === '') {
			return ['style' => 'none', 'width' => '', 'color' => ''];
		}
		if (!is_string($v) || !preg_match('/^(\d{1,3})(?:px)?\s+(solid|dotted|dashed|double|groove|ridge)\s+(\S.*)$/iD', trim($v), $m)) {
			$this->acfBad("$label must be none or a border such as \"1px solid #333333\"; got " . $this->acfShow($v) . '.');
		}

		return ['style' => strtolower($m[2]), 'width' => $m[1], 'color' => $this->acfColour($m[3], "$label (colour)")];
	}

	protected function acfImageSize(mixed $v, string $label, bool $both): array
	{
		if ($v === 'original' && !$both) {
			return ['by' => 'disabled', 'width' => '', 'height' => ''];
		}
		if (is_string($v) && preg_match('/^(\d{1,5})\s*x\s*(\d{1,5})$/D', $v, $m)) {
			$v = ['width' => (int) $m[1], 'height' => (int) $m[2]];
		}
		if (!is_array($v) || $v === [] || array_diff(array_keys($v), ['width', 'height']) !== [] || ($both && count($v) < 2)) {
			$this->acfBad("$label must be a size such as \"800x600\"" . ($both ? '' : ', {"width": 800} to keep the proportions, or "original"') . '; got ' . $this->acfShow($v) . '.');
		}
		$out = ['by' => count($v) === 2 ? 'custom' : (string) array_key_first($v), 'width' => '', 'height' => ''];
		foreach ($v as $side => $size) {
			$out[$side] = (string) $this->acfInt($size, "$label.$side", 1, 10000);
		}

		return $out;
	}

	protected function acfDevicesIn(array $def, mixed $v, string $label, mixed $stored): array
	{
		$old = $def['inner'] === '' ? (array) $stored : (array) (((array) $stored)[$def['inner']] ?? []);
		if (is_array($v)) {
			if ($v === [] || array_diff(array_keys($v), self::$acfDevices) !== []) {
				$this->acfBad("$label must be one value for every device, or an object with desktop, tablet and mobile.");
			}
		} else {
			$v = array_fill_keys(self::$acfDevices, $v);
		}
		$out = $old;
		foreach (self::$acfDevices as $device) {
			if (array_key_exists($device, $v)) {
				$out[$device] = $this->acfEachIn($def, $v[$device], "$label.$device");
			} elseif (!array_key_exists($device, $out)) {
				$out[$device] = $this->acfEachIn($def, '', $label);
			}
		}

		return $def['inner'] === '' ? $out : [$def['inner'] => $out];
	}

	protected function acfEachIn(array $def, mixed $v, string $label): mixed
	{
		switch ($def['each']) {
			case 'number':
				return $v === '' ? '' : (string) $this->acfInt($v, $label, $def['min'], $def['max']);
			case 'size':
				if ($v === '') {
					return ['value' => '', 'unit' => $def['units'][0]];
				}
				[$value, $unit] = $this->acfSize($v, $label, $def['units']);
				if ($value !== '' && ((float) $value < $def['min'] || (float) $value > $def['max'])) {
					$this->acfBad("$label must be from {$def['min']} to {$def['max']}; got " . $this->acfShow($v) . '.');
				}

				return ['value' => $value, 'unit' => $unit];
		}
		if ($v === '') {
			return $this->acfSides(['', '', '', ''], 'px', $def['each']);
		}
		$parts = preg_split('/\s+/', trim(is_int($v) ? (string) $v : (is_string($v) ? $v : 'x')));
		if (count($parts) > 4) {
			$this->acfBad("$label takes one to four sizes, such as \"10px\" or \"10px 20px\".");
		}
		$sizes = array_map(fn ($p) => $this->acfSize($p, $label, $def['units']), $parts);
		$units = array_unique(array_column(array_filter($sizes, static fn ($s) => (float) $s[0] != 0) ?: $sizes, 1));
		if (count($units) > 1) {
			$this->acfBad("$label can have one unit only; got " . $this->acfShow($v) . '.');
		}
		$n    = array_column($sizes, 0);
		$four = [$n[0], $n[1] ?? $n[0], $n[2] ?? $n[0], $n[3] ?? $n[1] ?? $n[0]];

		return $this->acfSides($four, (string) reset($units), $def['each']);
	}

	protected function acfSides(array $four, string $unit, string $each): array
	{
		$names = $each === 'corners' ? ['top_left', 'top_right', 'bottom_right', 'bottom_left'] : ['top', 'right', 'bottom', 'left'];

		return array_combine($names, $four) + ['unit' => $unit, 'linked' => count(array_unique($four)) === 1 ? '1' : '0'];
	}

	protected function acfEachOut(array $def, mixed $s): mixed
	{
		if (!is_array($s)) {
			return is_string($s) && preg_match('/^\d{1,9}$/D', $s) ? (int) $s : $s;
		}
		if ($def['each'] === 'size' || isset($s['value'])) {
			$value = (string) ($s['value'] ?? '');

			return ($s['unit'] ?? '') === 'auto' ? 'auto' : ($value === '' ? '' : ((string) ($s['unit'] ?? '') === 'columns' ? (int) $value : $value . ($s['unit'] ?? '')));
		}
		$names = $def['each'] === 'corners' ? ['top_left', 'top_right', 'bottom_right', 'bottom_left'] : ['top', 'right', 'bottom', 'left'];
		$four  = array_map(static fn ($n) => (string) ($s[$n] ?? ''), $names);
		if (implode('', $four) === '') {
			return '';
		}
		$four = array_map(static fn ($x) => ($x === '' ? '0' : $x) . ($x === '' || $x === '0' ? '' : ($s['unit'] ?? 'px')), $four);

		return count(array_unique($four)) === 1 ? $four[0] : implode(' ', $four);
	}

	// ------------------------------------------------------------------- lists

	protected function acfCountryCode(mixed $v, string $label): string
	{
		$v = is_string($v) ? strtoupper(trim($v)) : $v;
		if (!is_string($v) || !array_key_exists($v, $this->acfCountries())) {
			$this->acfBad("$label must be a two-letter country code such as CA or DE; got " . $this->acfShow($v) . '. list_acf_value_choices lists them.');
		}

		return $v;
	}

	protected function acfCountries(): array
	{
		return (array) \NRFramework\Countries::getCountriesList();
	}

	protected function acfCurrencyCode(mixed $v, string $label): string
	{
		$v = is_string($v) ? strtoupper(trim($v)) : $v;
		if (!is_string($v) || !array_key_exists($v, $this->acfCurrencies())) {
			$this->acfBad("$label must be a currency code such as EUR or CAD; got " . $this->acfShow($v) . '. list_acf_value_choices lists them.');
		}

		return $v;
	}

	/** The list is in the framework's form field; it is read, not opened as a form. */
	protected function acfCurrencies(): array
	{
		static $list = null;
		if ($list === null) {
			$list = [];
			$code = (string) @file_get_contents(JPATH_PLUGINS . '/system/nrframework/fields/currencies.php');
			if (preg_match_all('/["\']([A-Z]{3})["\']\s*=>\s*["\']([^"\']+)["\']/', $code, $m)) {
				$list = array_combine($m[1], $m[2]);
			}
		}

		return $list;
	}

	// ----------------------------------------------------------------- nesting

	protected function acfGet(array $data, array $path): mixed
	{
		foreach ($path as $key) {
			if (!is_array($data) || !array_key_exists($key, $data)) {
				return null;
			}
			$data = $data[$key];
		}

		return $data;
	}

	protected function acfPut(array &$data, array $path, mixed $value): void
	{
		$key = array_shift($path);
		if ($path === []) {
			$data[$key] = $value;

			return;
		}
		$data[$key] = is_array($data[$key] ?? null) ? $data[$key] : [];
		$this->acfPut($data[$key], $path, $value);
	}
}
