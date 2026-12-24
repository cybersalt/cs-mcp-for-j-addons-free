<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/**
 * Values, type by type: from what a tool is given to what the vendor's form stores,
 * and back.
 *
 * In between is the "native" value, the one the form itself works with: text, a list
 * (articles, countries, chained fields) or an array with names. On an item a list is
 * stored in one row per entry and an array as JSON; inside a subform both are part of
 * the row. Many values are printed on the page as they are, so every type has its own
 * rule for what may be in it.
 */
trait AcfFormatsTrait
{
	/** Values stored in one row per entry. */
	protected static array $acfRowTypes = ['acfarticles', 'acfcountry', 'acfchainedfields'];

	/** Values that say how to reach a person. */
	protected static array $acfPersonal = ['acfaddress', 'acfemail', 'acfgravatar', 'acftelephone', 'acfwhatsappctc'];

	/** What an address can hold besides its coordinates. */
	protected static array $acfAddressParts = ['address', 'country_code', 'country', 'state', 'county', 'city', 'municipality', 'town', 'village', 'road', 'house_number', 'postal_code'];

	protected static array $acfVideoHosts = [
		'YouTube'       => ['youtube.com', 'youtu.be', 'youtube-nocookie.com'],
		'Vimeo'         => ['vimeo.com'],
		'FacebookVideo' => ['facebook.com', 'fb.watch'],
		'Dailymotion'   => ['dailymotion.com', 'dai.ly'],
	];

	// ------------------------------------------------------------------ storage

	/** @return string[] the rows to store; [] clears the value */
	protected function acfToRows(string $type, mixed $native): array
	{
		if ($native === '' || $native === []) {
			return [];
		}
		if (!is_array($native)) {
			return [(string) $native];
		}

		return in_array($type, self::$acfRowTypes, true) ? array_values(array_map('strval', $native)) : [(string) json_encode($native)];
	}

	/** @param string[] $rows */
	protected function acfFromRows(string $type, array $rows): mixed
	{
		if ($rows === []) {
			return '';
		}
		if (in_array($type, self::$acfRowTypes, true)) {
			return count($rows) === 1 && $type !== 'acfchainedfields' ? $rows[0] : $rows;
		}
		$one = json_decode($rows[0], true);

		return is_array($one) && $type !== 'acfmap' && $type !== 'acfphp' ? $one : $rows[0];
	}

	/** The native value as it sits in a row of a subform. */
	protected function acfToSub(string $type, mixed $native): mixed
	{
		return $type === 'acfchainedfields' && is_array($native) && $native !== [] ? array_combine(range(1, count($native)), $native) : $native;
	}

	protected function acfFromSub(string $type, mixed $v): mixed
	{
		return $type === 'acfchainedfields' && is_array($v) ? array_values($v) : $v;
	}

	// ----------------------------------------------------------------------- in

	/** @return string|array the native value; '' clears it */
	protected function acfValueIn(array $field, mixed $v, string $label): string|array
	{
		$type = (string) $field['type'];
		$p    = $field['fieldparams'];
		if ($v === '' || $v === []) {
			return '';
		}
		switch ($type) {
			case 'acfarticles':
				if (($p['articles_type'] ?? '') === 'linked') {
					return $this->acfBool($v, "$label (articles_type is linked: show the linked articles or not)") ? '1' : '';
				}

				return $this->acfArticleIds($field, $v, $label);
			case 'acfchainedfields':
				return $this->acfChainedIn($field, $v, $label);
			case 'acfconvertforms':
				$id    = $this->acfInt($v, $label, 1);
				$forms = $this->acfFormChoices($field);
				if (!isset($forms[$id])) {
					$this->acfBad("$label: this field offers no Convert Forms form with id $id. list_acf_value_choices lists them.");
				}

				return (string) $id;
			case 'acfcountry':
				if (is_array($v)) {
					if (($p['multiple_selection'] ?? '0') !== '1' && count($v) > 1) {
						$this->acfBad("$label: this field takes one country (its option multiple_selection is off).");
					}
					$codes = array_values(array_unique(array_map(fn ($c) => $this->acfCountryCode($c, $label), $v)));

					return ($p['multiple_selection'] ?? '0') === '1' ? $codes : $codes[0];
				}
				$code = $this->acfCountryCode($v, $label);

				return ($p['multiple_selection'] ?? '0') === '1' ? [$code] : $code;
			case 'acfcurrency':
				return $this->acfCurrencyCode($v, $label);
			case 'acfdownloadbutton':
				$files = $this->acfFolderFiles($field);
				if (!is_string($v) || !in_array($v, $files, true)) {
					$this->acfBad("$label must be the name of a file directly in the folder " . $this->acfShow(($p['directory'] ?? '') ?: 'images') . ' that the field offers; got ' . $this->acfShow($v) . '. list_acf_value_choices lists them.');
				}

				return $v;
			case 'acfemail':
			case 'acfgravatar':
				$v = is_string($v) ? trim($v) : $v;
				if (!is_string($v) || !filter_var($v, FILTER_VALIDATE_EMAIL) || preg_match('/["\'<>&{}]/', $v)) {
					$this->acfBad("$label must be an email address; got " . $this->acfShow($v) . '.');
				}

				return $v;
			case 'acffacebook':
				$v = $this->acfUrl($v, $label);
				if (!$this->acfOnHost($v, ['facebook.com']) || preg_match('/[?&#]/', $v)) {
					$this->acfBad("$label must be the address of a Facebook page, such as https://www.facebook.com/joomla; got " . $this->acfShow($v) . '.');
				}

				return $v;
			case 'acfhtml5audio':
				return $this->acfMediaSource($v, $label, ['mp3', 'wav', 'ogg']);
			case 'acfiframe':
				$v = is_string($v) ? ['url' => $v] : $v;
				$this->acfOnlyKeys($v, ['url', 'title'], ['url'], $label);
				$url = $this->acfUrl($v['url'], "$label.url", false);
				if (str_contains($url, '|')) {
					$this->acfBad("$label.url cannot hold a |; write it as %7C.");
				}
				$title = $this->acfAttribute($v['title'] ?? '', "$label.title");

				return $url . ($title !== '' ? '|' . $title : '');
			case 'acfmap':
				return $this->acfMarkersIn($field, $v, $label);
			case 'acfprogressbar':
				return (string) $this->acfInt($v, $label, 0, 100);
			case 'acfqrcode':
				$v = $this->acfPlain($v, $label, 1500, true);
				$this->acfCheckTags($v, $label);

				return $v;
			case 'acfsoundcloud':
				$v = is_int($v) || is_string($v) ? ['id' => $v] : $v;
				$this->acfOnlyKeys($v, ['id', 'playlist'], ['id'], $label);

				return ['playlist' => isset($v['playlist']) && $this->acfBool($v['playlist'], "$label.playlist") ? '1' : '0', 'id' => (string) $this->acfInt($v['id'], "$label.id", 1)];
			case 'acftelephone':
				if (($p['enable_country_selector'] ?? '0') === '1' && $this->acfIsPro()) {
					$this->acfRequirePro('A phone number with its country');
					$this->acfOnlyKeys($v, ['country', 'number'], ['country', 'number'], $label);

					return ['code' => $this->acfCountryCode($v['country'], "$label.country"), 'value' => $this->acfPhone($v['number'], "$label.number")];
				}

				return $this->acfPhone($v, $label);
			case 'acftimepicker':
				if (!is_string($v) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $v)) {
					$this->acfBad("$label must be a time from 00:00 to 23:59, such as 14:30; got " . $this->acfShow($v) . '.');
				}

				return $v;
			case 'acftruefalse':
				return $this->acfBool($v, $label) ? '1' : '0';
			case 'acftwitter':
				$v = is_string($v) ? ltrim($v, '@') : $v;
				if (!is_string($v) || !preg_match('/^\w{1,15}$/D', $v)) {
					$this->acfBad("$label must be an account name, such as joomla; got " . $this->acfShow($v) . '.');
				}

				return $v;
			case 'acfurl':
				$v = is_string($v) ? ['url' => $v] : $v;
				$this->acfOnlyKeys($v, ['url', 'text', 'target'], ['url'], $label);

				return [
					'text'   => isset($v['text']) ? $this->acfHtml($v['text'], "$label.text") : '',
					'url'    => $this->acfUrl($v['url'], "$label.url"),
					'target' => isset($v['target']) ? $this->acfEnum($v['target'], "$label.target", ['same_tab', 'new_tab', 'popup']) : 'same_tab',
				];
			case 'acfvideo':
				$provider = (string) ($p['provider'] ?? 'YouTube');
				if ($provider === 'SelfHostedVideo') {
					return $this->acfMediaSource($v, $label, ['mp4', 'webm', 'ogg', 'mov']);
				}
				$v     = $this->acfUrl($v, $label);
				$hosts = self::$acfVideoHosts[$provider] ?? [];
				if ($hosts !== [] && !$this->acfOnHost($v, $hosts)) {
					$this->acfBad("$label: this field plays videos of $provider, so it takes an address on " . implode(', ', $hosts) . '; got ' . $this->acfShow($v) . '.');
				}

				return $v;
			case 'acfwhatsappctc':
				$digits = is_string($v) || is_int($v) ? (string) preg_replace('/[\s()+.\/-]+/', '', (string) $v) : '';
				if (!preg_match('/^[1-9]\d{6,14}$/D', $digits)) {
					$this->acfBad("$label must be a phone number with its country code, such as 16045550100; got " . $this->acfShow($v) . '.');
				}

				return $digits;
			case 'acfaddress':
				return $this->acfAddressIn($v, $label);
			case 'acfcountdown':
				return $this->acfCountdownIn($p, $v, $label);
			case 'acffaq':
				return $this->acfFaqIn($v, $label);
			case 'acfmodule':
				return (string) $this->acfModuleId($v, $label);
			case 'acfpaypal':
				return $this->acfPaypalIn($p, $v, $label);
			case 'acfphp':
				return $this->acfPhpIn($v, $label);
			case 'acfupload':
				return $this->acfUploadIn($field, $v, $label);
			case 'acfgallery':
				$this->acfBad("$label: images go into a gallery with add_acf_gallery_images. Here a gallery can only be emptied (\"\").");
		}
		$this->acfBad("This version of the add-on does not know how fields of the type $type keep their value.");
	}

	/** An object with only these names, and with all of the needed ones. */
	protected function acfOnlyKeys(mixed $v, array $allowed, array $needed, string $label): void
	{
		$form = '{' . implode(', ', array_map(static fn ($k) => '"' . $k . '"', $allowed)) . '}';
		if (!is_array($v) || $v === [] || array_is_list($v)) {
			$this->acfBad("$label must be an object $form; got " . $this->acfShow($v) . '.');
		}
		if (($wrong = array_diff(array_map('strval', array_keys($v)), $allowed)) !== []) {
			$this->acfBad("$label has no " . $this->acfShow(implode(', ', $wrong)) . "; it takes $form.");
		}
		foreach ($needed as $key) {
			if (($v[$key] ?? '') === '') {
				$this->acfBad("$label needs $key.");
			}
		}
	}

	protected function acfOnHost(string $url, array $hosts): bool
	{
		$host = strtolower((string) parse_url($url, PHP_URL_HOST));
		foreach ($hosts as $one) {
			if ($host === $one || str_ends_with($host, '.' . $one)) {
				return true;
			}
		}

		return false;
	}

	protected function acfPhone(mixed $v, string $label): string
	{
		$v = is_string($v) ? trim($v) : (is_int($v) ? (string) $v : '');
		if (!preg_match('/^[0-9A-Za-z+()#*,;. \/-]{3,40}$/D', $v) || !preg_match('/\d/', $v)) {
			$this->acfBad("$label must be a phone number, such as +1 604 555 0100.");
		}

		return $v;
	}

	/** A media file on the site, or on another one by https address. */
	protected function acfMediaSource(mixed $v, string $label, array $extensions): string
	{
		if (is_string($v) && preg_match('#^https?://#i', $v)) {
			$v = $this->acfUrl($v, $label);
			if (!in_array(pathinfo($v, PATHINFO_EXTENSION), $extensions, true) || str_contains($v, ',')) {
				$this->acfBad("$label: the address must end in ." . implode(', .', $extensions) . '; got ' . $this->acfShow($v) . '.');
			}

			return $v;
		}
		$v = $this->acfFile($v, $label, $extensions);
		if (str_contains($v, ',') || !in_array(pathinfo($v, PATHINFO_EXTENSION), $extensions, true)) {
			$this->acfBad("$label: the player only takes files with a lower case ending and without a comma in the path; got " . $this->acfShow($v) . '.');
		}

		return $v;
	}

	protected function acfCoordinate(mixed $v, string $label, int $max): string
	{
		if ((!is_int($v) && !is_float($v) && !(is_string($v) && preg_match('/^-?\d{1,3}(\.\d{1,15})?$/D', $v))) || abs((float) $v) > $max) {
			$this->acfBad("$label must be a number from -$max to $max; got " . $this->acfShow($v) . '.');
		}

		return is_float($v) ? rtrim(rtrim(sprintf('%.10F', $v), '0'), '.') : (string) $v;
	}

	/** Stored as JSON text, as the map editor does. */
	protected function acfMarkersIn(array $field, mixed $v, string $label): string
	{
		if (!is_array($v)) {
			$this->acfBad("$label must be a list of markers: [{\"latitude\", \"longitude\", \"label\"}].");
		}
		$v = array_is_list($v) ? $v : [$v];
		if (count($v) > 1) {
			$this->acfRequirePro('More than one marker');
			$max = (int) ($field['fieldparams']['maximum_markers'] ?? 0);
			if ($max > 0 && count($v) > $max) {
				$this->acfBad("$label holds " . count($v) . " markers; the field takes $max (its option maximum_markers).");
			}
			if (count($v) > 500) {
				$this->acfBad("$label holds " . count($v) . ' markers; the limit is 500.');
			}
		}
		$out = [];
		foreach ($v as $i => $marker) {
			$at = "$label" . '[' . $i . ']';
			$this->acfOnlyKeys($marker, ['latitude', 'longitude', 'address', 'label', 'description'], [], $at);
			$out[] = [
				'id'          => $i,
				'latitude'    => $this->acfCoordinate($marker['latitude'] ?? '', "$at.latitude", 90),
				'longitude'   => $this->acfCoordinate($marker['longitude'] ?? '', "$at.longitude", 180),
				'address'     => $this->acfLabel($marker['address'] ?? '', "$at.address"),
				'label'       => $this->acfLabel($marker['label'] ?? '', "$at.label"),
				'description' => $this->acfHtml($marker['description'] ?? '', "$at.description"),
			];
		}

		return (string) json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	protected function acfAddressIn(mixed $v, string $label): array
	{
		$v = is_string($v) ? ['address' => $v] : $v;
		$this->acfOnlyKeys($v, ['latitude', 'longitude', ...self::$acfAddressParts], [], $label);
		$out = [];
		foreach (self::$acfAddressParts as $part) {
			$out[$part] = $part === 'country_code' && ($v[$part] ?? '') !== '' ? strtolower($this->acfCountryCode($v[$part], "$label.$part")) : $this->acfLabel($v[$part] ?? '', "$label.$part");
		}
		if (isset($v['latitude']) !== isset($v['longitude'])) {
			$this->acfBad("$label needs latitude and longitude together.");
		}
		$out['latitude']    = isset($v['latitude']) ? $this->acfCoordinate($v['latitude'], "$label.latitude", 90) : '';
		$out['longitude']   = isset($v['longitude']) ? $this->acfCoordinate($v['longitude'], "$label.longitude", 180) : '';
		$out['coordinates'] = $out['latitude'] === '' ? '' : $out['latitude'] . ',' . $out['longitude'];

		// in the order of the vendor's form, with the marker it draws
		$sorted = [];
		foreach (['coordinates', 'address', 'latitude', 'longitude', 'country', 'country_code', 'city', 'postal_code', 'county', 'state', 'municipality', 'town', 'village', 'road', 'house_number'] as $part) {
			$sorted[$part] = $out[$part] ?? '';
		}
		$marker = $out['latitude'] === '' ? '' : (string) json_encode([['id' => 1, 'latitude' => $out['latitude'], 'longitude' => $out['longitude']]]);

		return ['markers' => $marker, 'address' => $sorted + $out];
	}

	protected function acfCountdownIn(array $p, mixed $v, string $label): array
	{
		if (($p['countdown_type'] ?? 'static') === 'evergreen') {
			$parts = ['days', 'hours', 'minutes', 'seconds'];
			$this->acfOnlyKeys($v, $parts, [], "$label (countdown_type is evergreen)");
			$out = [];
			foreach ($parts as $part) {
				$out["dynamic_$part"] = (string) $this->acfInt($v[$part] ?? 0, "$label.$part", 0, 9999);
			}
			if ((int) implode('', $out) === 0) {
				$this->acfBad("$label: the time to count down is zero.");
			}

			return $out;
		}
		$v = is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/D', $v) ? $v . ':00' : $v;
		$d = is_string($v) ? \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $v) : false;
		if ($d === false || $d->format('Y-m-d H:i:s') !== $v) {
			$this->acfBad("$label must be the date and time to count down to, such as 2027-01-31 18:00; got " . $this->acfShow($v) . '.');
		}

		return ['value' => $v];
	}

	protected function acfFaqIn(mixed $v, string $label): array
	{
		if (!is_array($v) || !array_is_list($v) || count($v) > 200) {
			$this->acfBad("$label must be a list of at most 200 questions: [{\"question\", \"answer\"}].");
		}
		$out = [];
		foreach ($v as $i => $one) {
			$at = $label . '[' . $i . ']';
			$this->acfOnlyKeys($one, ['question', 'answer'], ['question', 'answer'], $at);
			$out["value$i"] = ['question' => $this->acfHtml($one['question'], "$at.question"), 'answer' => $this->acfHtml($one['answer'], "$at.answer")];
		}

		return ['value' => $out];
	}

	protected function acfPaypalIn(array $p, mixed $v, string $label): array
	{
		$this->acfOnlyKeys($v, ['item_name', 'price'], [], $label);
		$price = is_int($v['price'] ?? '') || is_float($v['price'] ?? '') ? sprintf('%.2F', $v['price']) : ($v['price'] ?? '');
		if ($price !== '' && (!is_string($price) || !preg_match('/^\d{1,9}(\.\d{1,2})?$/D', $price) || (float) $price <= 0)) {
			$this->acfBad("$label.price must be an amount such as 9.95; got " . $this->acfShow($v['price']) . '.');
		}
		$name = $this->acfAttribute($v['item_name'] ?? '', "$label.item_name", 127);
		$kind = (string) ($p['type'] ?? 'checkout');
		if ($price === '' && ($kind === 'subscription' || ($kind === 'checkout' && ($p['allow_empty_value'] ?? '0') !== '1'))) {
			$this->acfBad("$label needs price: without it this field shows no button (its type is $kind).");
		}
		if ($name === '' && $kind === 'subscription') {
			$this->acfBad("$label needs item_name: without it a subscription shows no button.");
		}

		return ['item_name' => $name, 'price' => $price];
	}

	protected function acfPhpIn(mixed $v, string $label): string
	{
		$this->acfRequireSuperUser($this->acfActor, "$label is PHP code that runs on the server.");
		$v = trim($this->acfString($v, $label));
		$v = (string) preg_replace('/^<\?(php\b|=)?\s*/i', '', $v);
		if (str_contains($v, '?>')) {
			$this->acfBad("$label is PHP without <?php and ?> around it.");
		}
		try {
			token_get_all('<?php ' . $v, TOKEN_PARSE);
		} catch (\ParseError $e) {
			$this->acfBad("$label is not valid PHP: " . $e->getMessage() . ' on line ' . $e->getLine() . '.');
		}
		if (str_contains($v, '`')) {
			$this->acfBad("$label: Advanced Custom Fields does not run code with backticks.");
		}
		$row       = json_decode((string) ($this->acfExtensionRow('plugin', 'acfphp', 'fields')['params'] ?? ''), true);
		$forbidden = array_filter(array_map('trim', explode(',', (string) ($row['forbidden_php_functions'] ?? '') ?: self::$acfForbidden)));
		foreach ($forbidden as $name) {
			if (preg_match('/\b' . preg_quote($name, '/') . '\s*\(/i', $v)) {
				$this->acfBad("$label uses $name(), one of the functions this site forbids (forbidden_php_functions).");
			}
		}

		return $v;
	}

	protected function acfUploadIn(array $field, mixed $v, string $label): array
	{
		$v = is_string($v) ? [['file' => $v]] : $v;
		if (!is_array($v)) {
			$this->acfBad("$label must be a list of files: [{\"file\", \"title\", \"description\"}].");
		}
		$v     = array_is_list($v) ? $v : [$v];
		$limit = (int) ($field['fieldparams']['limit_files'] ?? 0);
		if ($limit > 0 && count($v) > $limit) {
			$this->acfBad("$label holds " . count($v) . " files; the field takes $limit (its option limit_files).");
		}
		$out = [];
		foreach ($v as $i => $one) {
			$at = $label . '[' . $i . ']';
			$this->acfOnlyKeys($one, ['file', 'title', 'description'], ['file'], $at);
			$file = $this->acfFile($one['file'], "$at.file");
			$ext  = strtolower(pathinfo($file, PATHINFO_EXTENSION));
			if (!in_array($ext, self::$acfMayUpload, true) || !$this->acfTypeAllowed($file, (string) ($field['fieldparams']['upload_types'] ?? ''))) {
				$this->acfBad("$at.file: the field does not take files of the type ." . $ext . ' (its option upload_types: ' . $this->acfShow($field['fieldparams']['upload_types'] ?? '') . ').');
			}
			$text = $this->acfLines($one['description'] ?? '', "$at.description");
			// It is decoded before it is printed.
			$this->acfLines(html_entity_decode($text), "$at.description");
			$out[] = [
				'value'       => $this->acfOwnCopy($field, $file, $i + 1, count($v), "$at.file"),
				'title'       => $this->acfLabel($one['title'] ?? '', "$at.title"),
				'description' => strtr($text, ['%' => '%25', '+' => '%2B']),
			];
		}

		return $out;
	}

	/** Endings (.pdf) and types (image/*), as the field's own upload check reads them. */
	protected function acfTypeAllowed(string $file, string $types): bool
	{
		$allowed = array_filter(array_map('trim', explode(',', strtolower($types))));
		if ($allowed === []) {
			return true;
		}
		$ext  = strtolower(pathinfo($file, PATHINFO_EXTENSION));
		$mime = function_exists('mime_content_type') ? strtolower((string) @mime_content_type(JPATH_ROOT . '/' . $file)) : '';
		foreach ($allowed as $one) {
			if (ltrim($one, '.') === $ext || $one === $mime || (str_ends_with($one, '/*') && str_starts_with($mime, substr($one, 0, -1)))) {
				return true;
			}
		}

		return false;
	}

	// ------------------------------------------------------------ choices of a type

	/** @return string[] stored article ids */
	protected function acfArticleIds(array $field, mixed $v, string $label): array
	{
		$ids = $this->acfIds(is_array($v) ? $v : [$v], $label);
		$p   = $field['fieldparams'];
		foreach (['min_articles' => 'at least', 'max_articles' => 'at most'] as $key => $words) {
			$n = $this->acfIsPro() ? (int) ($p[$key] ?? 0) : 0;
			if ($n > 0 && ($key === 'min_articles' ? count($ids) < $n : count($ids) > $n)) {
				$this->acfBad("$label holds " . count($ids) . " articles; the field takes $words $n (its option $key).");
			}
		}
		$found   = array_keys($this->acfArticleChoices($field, $ids));
		$missing = array_diff($ids, $found);
		if ($missing !== []) {
			$this->acfBad("$label: the field does not offer the article" . (count($missing) > 1 ? 's ' : ' ') . implode(', ', $missing) . '. An article must exist, be visible to the account this AI app acts for, and match the filters of the field (filters_… options; published articles unless filters_status_value says otherwise). list_acf_value_choices lists them.');
		}

		return array_map('strval', $ids);
	}

	/** @return array<int, string> id => title, what the field would show, for this account */
	protected function acfArticleChoices(array $field, array $ids = [], string $search = '', int $limit = 0): array
	{
		require_once JPATH_PLUGINS . '/fields/acfarticles/fields/acfarticlesfilters.php';
		$db = $this->db;
		$q  = $db->getQuery(true)->select('a.*, c.lft as category_lft, c.title as category_title')
			->from($db->quoteName('#__content', 'a'))
			->join('LEFT', $db->quoteName('#__categories', 'c') . ' ON c.id = a.catid');
		if ($ids !== []) {
			$q->where('a.id IN (' . implode(',', array_map('intval', $ids)) . ')');
		}
		if ($search !== '') {
			$q->where('a.title LIKE ' . $db->quote('%' . $db->escape($search, true) . '%', false));
		}
		if ($this->acfActor !== null && !$this->acfActorIsSuper()) {
			$levels = implode(',', array_map('intval', $this->acfActor->getAuthorisedViewLevels()) ?: [0]);
			$q->where("a.access IN ($levels)")->where("c.access IN ($levels)");
		}
		$p = $field['fieldparams'];
		unset($p['limit']);
		try {
			$q    = $this->acfQuiet(static fn () => (new \ACFArticlesFilters($q, new Registry($p)))->apply());
			$rows = $db->setQuery($q, 0, $limit)->loadAssocList() ?: [];
		} catch (\Throwable) {
			$this->acfBad('The article filters of this field cannot be worked out: a filter that is switched on has nothing to choose from. Check its filters_… options.');
		}

		return array_combine(array_map(static fn ($r) => (int) $r['id'], $rows), array_map(static fn ($r) => (string) $r['title'], $rows));
	}

	/** @return array<int, string> */
	protected function acfFormChoices(array $field): array
	{
		$db = $this->db;
		if (!in_array($db->getPrefix() . 'convertforms', $db->getTableList(), true)) {
			return [];
		}
		$all = $db->setQuery($db->getQuery(true)->select($db->quoteName(['id', 'name']))->from($db->quoteName('#__convertforms'))
			->where($db->quoteName('state') . ' = 1')->order($db->quoteName('name')))->loadAssocList('id', 'name') ?: [];
		if ($this->acfIsPro()) {
			$in  = array_map('intval', (array) ($field['fieldparams']['include_forms'] ?? []));
			$out = array_map('intval', (array) ($field['fieldparams']['exclude_forms'] ?? []));
			$all = array_filter($all, static fn ($id) => ($in === [] || in_array((int) $id, $in, true)) && !in_array((int) $id, $out, true), ARRAY_FILTER_USE_KEY);
		}

		return $all;
	}

	/** @return string[] names of the files a download button can point to */
	protected function acfFolderFiles(array $field): array
	{
		$p      = $field['fieldparams'];
		$folder = trim(str_replace('\\', '/', ((string) ($p['directory'] ?? '')) ?: 'images'), '/');
		if (!in_array($folder, ['images', 'files'], true) && !$this->acfInMediaFolder($folder) || !is_dir(JPATH_ROOT . '/' . $folder) || !$this->acfReallyInside($folder)) {
			$this->acfBad('The folder this field takes its files from (' . $this->acfShow($folder) . ') is not one of the media folders of this site. Change its option directory.');
		}
		$files = array_filter(scandir(JPATH_ROOT . '/' . $folder) ?: [], static fn ($f) => $f[0] !== '.' && is_file(JPATH_ROOT . '/' . $folder . '/' . $f));
		foreach (['filter' => true, 'exclude' => false] as $key => $keep) {
			$rule = (string) ($p[$key] ?? '');
			if ($rule !== '' && @preg_match('/' . $rule . '/', '') !== false) {
				$files = array_filter($files, static fn ($f) => (preg_match('/' . $rule . '/', $f) === 1) === $keep);
			}
		}
		$files = array_filter($files, fn ($f) => $this->acfMayUseFile("$folder/$f"));

		return array_values($files);
	}

	/** The choices of a chained field, level by level: {labels: [...], choices: tree}. */
	protected function acfChain(array $field): array
	{
		$p      = $field['fieldparams'];
		$source = (string) ($p['data_source'] ?? 'custom');
		if ($source === 'csv_file') {
			$file = $this->acfFile((string) ($p['data_source_csv'] ?? ''), 'options.data_source_csv', ['csv'], false);
			$data = (string) file_get_contents(JPATH_ROOT . '/' . $file);
		} else {
			$data = (string) ($p['data_source_custom'] ?? '');
		}
		$sep  = (string) ($p['separator'] ?? ',') ?: ',';
		$rows = array_values(array_filter(array_map(static fn ($l) => array_map('trim', str_getcsv($l, $sep, '"', '\\')), preg_split('/\R/', $data) ?: []), static fn ($r) => implode('', $r) !== ''));
		if ($rows === []) {
			$this->acfBad('This field has no choices yet (its options data_source, data_source_custom and data_source_csv).');
		}
		$labels = array_shift($rows);

		return ['labels' => $labels, 'rows' => $rows];
	}

	protected function acfChainedIn(array $field, mixed $v, string $label): array
	{
		if (!is_array($v) || !array_is_list($v)) {
			$this->acfBad("$label must be a list with the choice of each level, in order.");
		}
		$chain = $this->acfChain($field);
		$rows  = $chain['rows'];
		foreach ($v as $i => $one) {
			$one = is_int($one) ? (string) $one : $one;
			if (!isset($chain['labels'][$i])) {
				$this->acfBad("$label holds " . count($v) . ' choices; the field has ' . count($chain['labels']) . ' levels: ' . implode(', ', $chain['labels']) . '.');
			}
			$next = array_values(array_filter($rows, static fn ($r) => ($r[$i] ?? '') === $one));
			if (!is_string($one) || $one === '' || $next === []) {
				$offer = array_values(array_unique(array_column($rows, $i)));
				$this->acfBad("$label: " . $chain['labels'][$i] . ' cannot be ' . $this->acfShow($one) . ' here. Choices: ' . implode(', ', array_slice($offer, 0, 20)) . (count($offer) > 20 ? ' and ' . (count($offer) - 20) . ' more' : '') . '.');
			}
			$rows  = $next;
			$v[$i] = $one;
		}
		if (count($v) < count($chain['labels'])) {
			$this->acfBad("$label needs a choice for every level: " . implode(', ', $chain['labels']) . '.');
		}

		return $v;
	}

	// ---------------------------------------------------------------------- out

	/** A native value in the shape acfValueIn takes. */
	protected function acfValueOut(array $field, mixed $n): mixed
	{
		$type = (string) $field['type'];
		$p    = $field['fieldparams'];
		if ($n === '' || $n === []) {
			return null;
		}
		$a = is_array($n) ? $n : (array) json_decode((string) $n, true);
		switch ($type) {
			case 'acfarticles':
				return ($p['articles_type'] ?? '') === 'linked' ? in_array($n, ['1', 'true'], true) : array_map('intval', (array) $n);
			case 'acfcountry':
				return ($p['multiple_selection'] ?? '0') === '1' ? (array) $n : (is_array($n) ? $n : (string) $n);
			case 'acfconvertforms':
			case 'acfmodule':
			case 'acfprogressbar':
				return is_string($n) && preg_match('/^\d{1,9}$/D', $n) ? (int) $n : $n;
			case 'acftruefalse':
				return $n === '1';
			case 'acfiframe':
				$parts = explode('|', (string) $n, 2);

				return isset($parts[1]) ? ['url' => trim($parts[0]), 'title' => trim($parts[1])] : trim($parts[0]);
			case 'acfmap':
				if ($a === [] && preg_match('/^-?[\d.]+,\s*-?[\d.]+$/D', (string) $n)) {
					[$lat, $lng] = explode(',', (string) $n);

					return [['latitude' => trim($lat), 'longitude' => trim($lng)]];
				}

				return array_values(array_map(static fn ($m) => array_diff_key((array) $m, ['id' => 1]), $a));
			case 'acfsoundcloud':
				$a = $a === [] || !isset($a['id']) ? ['id' => is_scalar($n) ? $n : ''] : $a;

				return ['id' => is_numeric($a['id']) ? (int) $a['id'] : $a['id'], 'playlist' => in_array($a['playlist'] ?? '0', ['1', 1, true], true)];
			case 'acftelephone':
				return is_array($n) ? ['country' => (string) ($n['code'] ?? ''), 'number' => (string) ($n['value'] ?? '')] : $n;
			case 'acfaddress':
				$parts = (array) ($a['address'] ?? []);

				return array_filter(array_intersect_key($parts, array_flip(['latitude', 'longitude', ...self::$acfAddressParts])), static fn ($x) => $x !== '' && $x !== null);
			case 'acfcountdown':
				if (isset($a['value']) && $a['value'] !== '') {
					return $a['value'];
				}

				return array_combine(['days', 'hours', 'minutes', 'seconds'], array_map(static fn ($k) => (int) ($a["dynamic_$k"] ?? 0), ['days', 'hours', 'minutes', 'seconds']));
			case 'acffaq':
				return array_values(array_map(static fn ($x) => ['question' => (string) ($x['question'] ?? ''), 'answer' => (string) ($x['answer'] ?? '')], (array) ($a['value'] ?? [])));
			case 'acfupload':
				$a = $a === [] ? [['value' => $n]] : (isset($a['value']) ? [$a] : $a);

				return array_values(array_map(static fn ($x) => ['file' => (string) (is_array($x) ? $x['value'] ?? '' : $x), 'title' => (string) ($x['title'] ?? ''), 'description' => rawurldecode((string) ($x['description'] ?? ''))], $a));
			case 'acfgallery':
				$out = [];
				foreach (array_diff_key((array) ($a['items'] ?? []), ['ITEM_ID' => 1]) as $x) {
					$out[] = $this->acfGalleryOut((array) $x);
				}

				return $out;
			case 'acfurl':
			case 'acfpaypal':
				return $a;
		}

		return $n;
	}

	/** One image of a gallery; its file is what the gallery tools know it by. */
	protected function acfGalleryOut(array $x): array
	{
		$path = static fn (string $key): string => str_replace('\\', '/', is_string($x[$key] ?? null) ? $x[$key] : '');
		$tags = is_string($x['tags'] ?? null) ? json_decode($x['tags'], true) : ($x['tags'] ?? []);

		return array_filter([
			'file'      => $path('source') ?: ($path('image') ?: ($path('slideshow') ?: $path('thumbnail'))),
			'thumbnail' => $path('thumbnail'),
			'large'     => $path('image') ?: $path('slideshow'),
			'caption'   => (string) ($x['caption'] ?? ''),
			'alt'       => (string) ($x['alt'] ?? ''),
			'alt_per_language' => (array) ($x['alt_text'] ?? []),
			'tags'      => array_map(static fn ($t) => is_numeric($t) ? (int) $t : $t, array_values(array_filter((array) $tags, 'is_scalar'))),
		], static fn ($v) => $v !== '' && $v !== []);
	}

	/** May this account see a value of this type on this kind of item without asking for it? */
	protected function acfIsPersonal(string $type, string $context): bool
	{
		return in_array($type, self::$acfPersonal, true) && (str_starts_with($context, 'com_users.') || str_starts_with($context, 'com_contact.'));
	}

	/** PHP code is for the eyes of Super Users. */
	protected function acfMayReadValue(User $actor, string $type): bool
	{
		return $type !== 'acfphp' || $this->acfIsSuperUser($actor);
	}
}
