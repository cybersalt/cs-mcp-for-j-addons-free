<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools;

\defined('_JEXEC') or die;

/**
 * The settings of the module types as one table per type:
 *   name => [path in the module's params, kind, options, description, needs]
 * "needs" is [path, values, words]: the setting has no effect unless that path holds
 * one of these values.
 *
 * Kinds: bool, int, pixels (a number or auto), enum, colour, label, html, class,
 * money, url, file, coords, language, idlist. Kinds starting with "r." are stored
 * per device (desktop, tablet, mobile): r.size, r.columns, r.count. A plain value is
 * for the desktop; "tablet" and "mobile" hold what differs there.
 */
trait SmilepackFieldsTrait
{
	/** Settings both editions have. */
	protected function spFreeFields(string $type): array
	{
		$same   = static fn (array $v): array => array_combine($v, $v);
		$common = [
			'css_class'     => ['moduleclass_sfx', 'class', null, 'Extra CSS classes on the module.'],
			'caching'       => ['cache', 'bool', null, 'Let Joomla cache the module.'],
			'cache_seconds' => ['cache_time', 'int', [1, 31536000], 'How long the module stays in the cache.'],
		];
		$fields = match ($type) {
			'gallery' => [
				'thumbnail_width'  => ['thumbnail_size', 'int', [1, 4000], 'Pixels, in the grid layout. The pictures are remade when it changes.'],
				'thumbnail_height' => ['thumbnail_height', 'pixels', [1, 4000], 'Pixels in the grid layout, or auto to keep each picture\'s own shape. Opening and saving the module in the administrator turns auto back into 200.'],
				'columns'          => ['columns', 'r.columns', [1, 6], 'Columns of the grid: 1 to 6, or auto.', ['provider', ['grid', ''], 'the layout is grid']],
				'gap'              => ['gap', 'r.size', ['px', '%', 'em', 'rem'], 'Space between the pictures, such as 10px.', ['provider', ['grid', 'masonry', 'justified', ''], 'the layout is not slideshow']],
				'max_images'       => ['limit_files', 'maximages', null, 'How many pictures the gallery may hold: 1 to 8 on the free edition; on Pro any number, 0 for no limit.'],
			],
			'accordion' => [
				'density'          => ['density', 'enum', $same(['none', 'default', 'comfortable', 'compact']), 'Space inside the panels.'],
				'font_size'        => ['font_size', 'r.size', ['px', 'em', 'rem'], 'Such as 16px.'],
				'gap'              => ['gap', 'enum', $same(['none', 'small', 'large']), 'Space between the panels.'],
				'panel_color'      => ['panel_background_color', 'colour', ['transparent', 'none'], 'Background of the panels, such as #ffffff.'],
				'text_color'       => ['text_color', 'colour', ['transparent', 'none'], 'Text, such as #333333.'],
				'border_color'     => ['border_color', 'colour', ['transparent', 'none'], 'Border, such as #dddddd.'],
				'rounded_corners'  => ['rounded_corners', 'enum', $same(['none', 'small', 'large']), 'Rounded corners.'],
				'icon_side'        => ['show_icon', 'enum', $same(['none', 'left', 'right']), 'Where the open and close icon is.'],
				'icon'             => ['icon', 'enum', $same(['arrow', 'circle_arrow', 'plus_minus', 'circle_plus_minus']), 'Which icon.', ['show_icon', ['left', 'right'], 'icon_side is left or right']],
				'start_state'      => ['initial_state', 'enum', ['closed' => 'collapsed', 'open' => 'expanded', 'first_open' => 'expanded-first'], 'Which panels are open when the page loads.'],
				'one_open_at_a_time' => ['only_one_panel_expanded', 'bool', null, 'Opening a panel closes the others.'],
			],
			'map' => [
				'provider'         => ['provider', 'enum', ['openstreetmap' => 'OpenStreetMap', 'googlemaps' => 'GoogleMap', 'bingmaps' => 'BingMap'], 'Whose map. Google Maps and Bing Maps need a key in the Options (set_smilepack_options).'],
				'width'            => ['width', 'r.size', ['%', 'px', 'em', 'rem'], 'Such as 100% or 600px.'],
				'height'           => ['height', 'r.size', ['px', '%', 'em', 'rem'], 'Such as 400px.'],
				'zoom_mode'        => ['zoom_level', 'enum', ['fit_markers' => 'fitbounds', 'preset' => 'preset'], 'fit_markers shows all markers; preset uses zoom and center.'],
				'zoom'             => ['zoom', 'int', [0, 22], '0 is the whole world, 18 a few houses.', ['zoom_level', ['preset'], 'zoom_mode is preset']],
				'center'           => ['map_center.coordinates', 'coords', null, 'Middle of the map as "latitude,longitude".', ['zoom_level', ['preset'], 'zoom_mode is preset']],
				'editor_sidebar'   => ['show_sidebar', 'bool', null, 'Show the list of markers next to the map in the administrator. Visitors never see it.'],
			],
			'paypal' => [
				'item_name'        => ['item_name', 'label1', 127, 'What is paid for.'],
				'amount'           => ['billing_amount', 'money', [0.01, 9999999], 'The price, such as 19.99.'],
				'currency'         => ['currency', 'enum', $same($this->spCurrencies()), 'Currency of the price.'],
				'color'            => ['color', 'enum', $same(['gold', 'blue', 'silver', 'black', 'white']), 'Colour of the button.'],
				'layout'           => ['button_layout', 'enum', $same(['vertical', 'horizontal']), 'Buttons under or next to each other.'],
				'corner_style'     => ['corner_style', 'enum', $same(['sharp', 'rect', 'pill']), 'Corners of the button.'],
				'max_width'        => ['max_width', 'r.size', ['%', 'px', 'em', 'rem'], 'Such as 100% or 300px.'],
				'tagline'          => ['tagline', 'bool', null, 'PayPal\'s line under the button.', ['button_layout', ['horizontal'], 'layout is horizontal']],
				'thank_you_message' => ['success_message', 'html', 20000, 'HTML shown after the payment.', ['action', ['message', ''], 'after_payment is message']],
				'hide_button_after_payment' => ['success_hide_payment_buttons', 'bool', null, 'Take the button away once paid.', ['action', ['message', ''], 'after_payment is message']],
				'ask_shipping_address' => ['show_shipping_address', 'bool', null, 'Let PayPal ask for a shipping address.'],
				'language'         => ['language', 'enum', ['visitor' => '', 'site' => 'auto'] + $same(['en_US', 'en_GB', 'en_AU', 'es_ES', 'zh_CN', 'zh_HK', 'zh_TW', 'de_DE', 'nl_NL', 'fr_FR', 'fr_CA', 'pt_BR', 'pt_PT', 'cs_CZ',
					'da_DK', 'ru_RU', 'fi_FI', 'el_GR', 'hu_HU', 'en_IN', 'id_ID', 'he_IL', 'it_IT', 'ja_JP', 'no_NO', 'pl_PL']), 'Language of the button: visitor (what the browser asks for), site (the language of the page), or a language such as de_DE.'],
				'test_mode'        => ['testmode', 'bool', true, 'Use PayPal\'s sandbox: no real money moves. A new button starts with it on; switching it off asks for confirmation.'],
			],
			'video' => [
				'video'            => ['provider', 'video', null, 'The address of a YouTube, Vimeo, Facebook or Dailymotion video, or the path of an mp4, webm, ogg or mov file on this site, such as images/intro.mp4.'],
				'width'            => ['width', 'r.size', ['px', '%', 'em', 'rem'], 'Such as 480px or 100%.'],
				'height'           => ['height', 'r.size', ['px', '%', 'auto'], 'Such as 270px, or auto.', ['provider', ['YouTube', 'Vimeo', 'Dailymotion', 'SelfHostedVideo', ''], 'the video is not from Facebook']],
				'privacy_mode'     => ['privacyMode', 'bool', null, 'Set no cookies until the video plays.', ['provider', ['YouTube', 'Vimeo', ''], 'the video is from YouTube or Vimeo']],
				'file_autoplay'    => ['selfhostedvideo_autoplay', 'bool', null, 'Start a video file by itself. Browsers only do that when it is muted.', ['provider', ['SelfHostedVideo'], 'the video is a file on this site']],
				'file_controls'    => ['selfhostedvideo_controls', 'bool', null, 'Play, volume and full screen buttons on a video file.', ['provider', ['SelfHostedVideo'], 'the video is a file on this site']],
				'file_loop'        => ['selfhostedvideo_loop', 'bool', null, 'Start a video file again when it ends.', ['provider', ['SelfHostedVideo'], 'the video is a file on this site']],
				'file_muted'       => ['selfhostedvideo_mute', 'bool', null, 'Play a video file without sound.', ['provider', ['SelfHostedVideo'], 'the video is a file on this site']],
				'file_preload'     => ['preload', 'enum', $same(['auto', 'metadata', 'none']), 'How much of a video file loads with the page.', ['provider', ['SelfHostedVideo'], 'the video is a file on this site']],
			],
		};

		return $fields + $common;
	}

	/** Currency codes, from the framework's own list. */
	protected function spCurrencies(): array
	{
		$file = (string) @file_get_contents(JPATH_PLUGINS . '/system/nrframework/fields/currencies.php');

		return preg_match_all('/^\s*["\']([A-Z]{3})["\']\s*=>/m', $file, $m) ? array_values(array_unique($m[1])) : ['USD', 'EUR', 'GBP', 'CAD', 'AUD'];
	}

	/** The fields as text: what each takes, for list_smilepack_module_types. */
	protected function spDescribeFields(array $fields, array $defaults): array
	{
		$now = $this->spReadFields($fields, $defaults);
		$out = [];
		foreach ($fields as $name => $f) {
			$out[$name] = array_filter([
				'about'      => $f[3],
				'takes'      => $this->spTakes($f[1], $f[2]),
				'per_device' => str_starts_with($f[1], 'r.') ?: null,
				'default'    => $now[$name] ?? null,
				'only_when'  => $f[4][2] ?? null,
			], static fn ($v) => $v !== null);
		}

		return $out;
	}

	protected function spTakes(string $kind, mixed $opt): string
	{
		$list = is_array($opt) ? implode(', ', array_map('strval', array_keys($opt))) : '';

		return match ($kind) {
			'bool'      => 'true or false',
			'int'       => "a whole number from {$opt[0]} to {$opt[1]}",
			'pixels'    => "a whole number from {$opt[0]} to {$opt[1]}, or \"auto\"",
			'maximages' => 'a whole number',
			'enum'      => strlen($list) > 400 ? 'a code such as ' . implode(', ', array_slice(array_keys($opt), 0, 5)) : $list,
			'enums'     => 'a list of: ' . $list,
			'colour'    => 'a colour such as #336699 or rgba(51, 102, 153, 0.5)' . ($opt ? ', or ' . implode(', ', $opt) : ''),
			'money'     => 'a number such as 19.99',
			'html'      => 'HTML',
			'file'      => 'the path of a file on this site (' . implode(', ', (array) $opt) . ')',
			'url'       => 'a web address or a path on this site',
			'coords'    => '"latitude,longitude"',
			'module'    => 'the id of a module, or 0 for none',
			'r.columns' => "{$opt[0]} to {$opt[1]}" . ($opt[2] ?? true ? ', or "auto"' : ''),
			'r.count'   => "a whole number from {$opt[0]} to {$opt[1]}",
			'r.size'    => 'a size in ' . implode(', ', $opt),
			default     => 'text',
		};
	}

	protected function spSettingsSchema(string $more = ''): array
	{
		return ['type' => 'object', 'description' => 'Settings by name, such as {"gap": "20px", "tablet": {"gap": "10px"}}. list_smilepack_module_types with a type names them all, with what each takes. ' . $more];
	}

	// ------------------------------------------------------------------ writing

	/** Puts settings into the params. Checks everything; the first wrong value stops the call. */
	protected function spApplyFields(mixed $settings, array $fields, array &$params, string $where = 'settings', string $elsewhere = ''): void
	{
		if (!is_array($settings) || ($settings !== [] && array_is_list($settings))) {
			$this->spBad("$where must be an object with settings by name.");
		}
		$device = array_filter($fields, static fn ($f) => str_starts_with($f[1], 'r.'));
		foreach ($settings as $name => $v) {
			$name = (string) $name;
			if ($v === null) {
				$this->spBad("$where.$name is null. Leave it out to keep what is stored.");
			}
			if ($device !== [] && in_array($name, ['tablet', 'mobile'], true)) {
				if (!is_array($v) || ($v !== [] && array_is_list($v))) {
					$this->spBad("$where.$name must be an object such as {\"" . array_key_first($device) . '": …}.');
				}
				foreach ($v as $key => $value) {
					if (!isset($device[$key])) {
						$this->spBad("$where.$name cannot hold " . $this->spShow((string) $key) . '. It takes: ' . implode(', ', array_keys($device)) . '.');
					}
					$this->spPutDevice($device[$key], $name, $value, "$where.$name.$key", $params);
				}
				continue;
			}
			if (!isset($fields[$name])) {
				$this->spBad("$where has no setting " . $this->spShow($name) . ' for this module type. Settings: ' . implode(', ', array_keys($fields)) . ($device !== [] ? ', tablet, mobile' : '') . '.' . ($elsewhere !== '' ? ' ' . $elsewhere : ''));
			}
			if (isset($device[$name])) {
				$this->spPutDevice($device[$name], 'desktop', $v, "$where.$name", $params);
				continue;
			}
			[$at, $kind, $opt] = $fields[$name];
			if ($kind === 'video') {
				[$provider, $key, $value] = $this->spVideo($v, "$where.$name");
				$params['provider']       = $provider;
				$params[$key]             = $value;
				continue;
			}
			$this->spPut($params, $at, $this->spStored($kind, $opt, $v, "$where.$name", $params));
		}
	}

	protected function spStored(string $kind, mixed $opt, mixed $v, string $label, array $params): string|int|array
	{
		switch ($kind) {
			case 'bool':
				$v = $this->spBool($v, $label);

				// Joomla's own caching field is a number, Smile Pack's switches are text.
				return str_ends_with($label, '.caching') ? (int) $v : ($v ? '1' : '0');
			case 'int':
				$v = $this->spInt($v, $label, $opt[0], $opt[1]);

				return str_ends_with($label, '.cache_seconds') ? $v : (string) $v;
			case 'pixels':
				return $v === 'auto' || $v === '' ? '' : (string) $this->spInt($v, $label, $opt[0], $opt[1]);
			case 'maximages':
				$free = $this->spEdition() === 'free';
				$n    = $this->spInt($v, $label, $free ? 1 : 0, $free ? 8 : 10000);
				$have = count($this->spRawItems('gallery', $params));
				if ($n > 0 && $n < $have) {
					$this->spBad("$label cannot be $n: the gallery holds " . $this->spCount($have, 'picture') . ", and Smile Pack would drop some. Remove pictures first (remove_smilepack_items).");
				}

				return (string) $n;
			case 'enum':
				return (string) $opt[$this->spEnum($v, $label, array_keys($opt))];
			case 'enums':
				if (!is_array($v) || !array_is_list($v)) {
					$this->spBad("$label must be a list; " . $this->spGot($v) . '.');
				}

				return array_values(array_unique(array_map(fn ($x) => (string) $opt[$this->spEnum($x, $label, array_keys($opt))], $v)));
			case 'colour':
				return $this->spColour($v, $label, (array) $opt);
			case 'label':
				return $this->spLabel($v, $label, $opt ?? 255);
			case 'label1':
				$v = $this->spLabel($v, $label, $opt);
				if ($v === '') {
					$this->spBad("$label cannot be empty.");
				}
				$this->spCheckProductName($params, $label);

				return $v;
			case 'html':
				return $this->spHtml($v, $label, false, $opt ?? 60000);
			case 'class':
				$v = trim($this->spString($v, $label, 200));
				if (!preg_match('/^[A-Za-z0-9_ -]*$/D', $v)) {
					$this->spBad("$label takes letters, digits, spaces, - and _; got " . $this->spShow($v) . '.');
				}

				return $v;
			case 'money':
				if ($v === '' && $opt[0] === 0) {
					return '';
				}
				if (!(is_int($v) || is_float($v) || is_string($v)) || !preg_match('/^\d{1,7}(\.\d{1,2})?$/D', (string) $v) || (float) $v < $opt[0]) {
					$this->spBad("$label must be an amount such as 19.99, without a currency sign" . ($opt[0] > 0 ? ' and above zero' : '') . '; ' . $this->spGot($v, 'text', 'number') . '.');
				}

				return (string) $v;
			case 'coords':
				if ($v === '') {
					return '';
				}
				if (!is_string($v) || !preg_match('/^\s*(-?\d{1,2}(?:\.\d{1,15})?)\s*,\s*(-?\d{1,3}(?:\.\d{1,15})?)\s*$/D', $v, $m) || abs((float) $m[1]) > 90 || abs((float) $m[2]) > 180) {
					$this->spBad("$label must be \"latitude,longitude\" such as \"49.2827,-123.1207\"; " . $this->spGot($v, 'text') . '.');
				}

				return $m[1] . ',' . $m[2];
			case 'file':
				return $v === '' ? '' : $this->spFile($v, $label, $opt);
			case 'url':
				return $v === '' ? '' : $this->spUrl($v, $label, false);
		}

		return $this->spOwnKind($kind, $opt, $v, $label);
	}

	/** Kinds only the Pro add-on has. */
	protected function spOwnKind(string $kind, mixed $opt, mixed $v, string $label): string|array
	{
		throw new \LogicException("Unknown kind $kind");
	}

	/** @return array{0: string, 1: string, 2: string} provider, params key, value */
	protected function spVideo(mixed $v, string $label): array
	{
		$v = trim($this->spString($v, $label, 500));
		if (!preg_match('#^https?://#i', $v)) {
			return ['SelfHostedVideo', 'selfhostedvideo_value', $this->spFile($v, $label, ['mp4', 'webm', 'ogg', 'mov'])];
		}
		$v    = $this->spUrl($v, $label, false);
		$host = strtolower((string) parse_url($v, PHP_URL_HOST));
		foreach ([
			'YouTube'       => ['youtube_value', '/^((www|m)\.)?(youtube\.com|youtu\.be)$/', 'youtube'],
			'Vimeo'         => ['vimeo_value', '/^((www|player)\.)?vimeo\.com$/', 'vimeo'],
			'FacebookVideo' => ['facebook_value', '/^(www\.)?facebook\.com$/', 'facebookvideo'],
			'Dailymotion'   => ['dailymotion_value', '/^((www\.)?dailymotion\.com|dai\.ly)$/', 'dailymotion'],
		] as $provider => [$key, $hosts, $known]) {
			if (preg_match($hosts, $host)) {
				$found = \NRFramework\Helpers\Video::getDetails($v);
				if (($found['provider'] ?? '') === $known && ($found['id'] ?? '') !== '') {
					return [$provider, $key, $v];
				}
				$this->spBad("$label: Smile Pack does not find a video in " . $this->spShow($v) . '. Use the address of one video, as the browser shows it.');
			}
		}
		$this->spBad("$label must be the address of a YouTube, Vimeo, Facebook or Dailymotion video, or the path of a video file on this site; got " . $this->spShow($v) . '.');
	}

	protected function spPutDevice(array $field, string $device, mixed $v, string $label, array &$params): void
	{
		[$at, $kind, $opt] = $field;
		$inherit           = $device !== 'desktop' && $v === 'inherit';
		$unit              = ['r.columns' => 'columns', 'r.size' => $opt[0]][$kind] ?? '';
		$one               = match ($kind) {
			'r.count'   => $inherit ? '' : (string) $this->spInt($v, $label, $opt[0], $opt[1]),
			'r.columns' => $inherit ? ['value' => '', 'unit' => $unit]
				: ($v === 'auto' && ($opt[2] ?? true) ? ['value' => '', 'unit' => 'auto'] : ['value' => (string) $this->spInt($v, $label, $opt[0], $opt[1]), 'unit' => $unit]),
			'r.size'    => $inherit ? ['value' => '', 'unit' => $unit] : array_combine(['value', 'unit'], $this->spSize($v, $label, $opt)),
		};
		$all = $this->spDevices($this->spTake($params, $at));
		$out = [];
		foreach (['desktop', 'tablet', 'mobile'] as $d) {
			$old     = $all[$d] ?? null;
			$out[$d] = $d === $device ? $one : ($old ?? ($kind === 'r.count' ? '' : ['value' => '', 'unit' => $unit]));
		}
		$this->spPut($params, $at, $out);
	}

	protected function spPut(array &$params, string $at, mixed $value): void
	{
		$ref = &$params;
		foreach (explode('.', $at) as $key) {
			if (!is_array($ref)) {
				$ref = [];
			}
			$ref = &$ref[$key];
		}
		$ref = $value;
	}

	// ------------------------------------------------------------------ reading

	protected function spTake(array $params, string $at): mixed
	{
		foreach (explode('.', $at) as $key) {
			if (!is_array($params) || !array_key_exists($key, $params)) {
				return null;
			}
			$params = $params[$key];
		}

		return $params;
	}

	/** A per-device value, whichever way it was stored. */
	protected function spDevices(mixed $v): array
	{
		if (is_string($v) && $v !== '' && $v[0] === '{') {
			$v = json_decode($v, true);
		}
		if (is_array($v)) {
			return array_intersect_key($v, ['desktop' => 1, 'tablet' => 1, 'mobile' => 1]);
		}

		return $v === null || $v === '' ? [] : ['desktop' => (string) $v];
	}

	/** Settings by name, what differs on a tablet or mobile under those names. */
	protected function spReadFields(array $fields, array $params): array
	{
		$out  = [];
		$more = [];
		foreach ($fields as $name => [$at, $kind, $opt]) {
			$raw = $this->spTake($params, $at);
			if (!str_starts_with($kind, 'r.')) {
				$out[$name] = $this->spOut($kind, $opt, $raw, $params);
				continue;
			}
			$all        = $this->spDevices($raw);
			$out[$name] = $this->spDeviceOut($all['desktop'] ?? null) ?? ($kind === 'r.columns' ? 'auto' : '');
			foreach (['tablet', 'mobile'] as $device) {
				if (($v = $this->spDeviceOut($all[$device] ?? null)) !== null) {
					$more[$device][$name] = $v;
				}
			}
		}

		return $out + $more;
	}

	protected function spOut(string $kind, mixed $opt, mixed $raw, array $params = []): mixed
	{
		$s = is_scalar($raw) ? (string) $raw : '';
		switch ($kind) {
			case 'bool':
				// Without a stored value some switches count as on.
				return $raw === null ? $opt === true : $s === '1' || $raw === true;
			case 'int':
			case 'maximages':
				return $s === '' ? null : (int) $s;
			case 'module':
				return (int) $s;
			case 'pixels':
				return $s === '' ? 'auto' : (int) $s;
			case 'enum':
				$key = array_search($s, array_map('strval', $opt), true);

				return $key === false ? $s : (string) $key;
			case 'enums':
				return array_values(array_map(static fn ($x) => is_scalar($x) ? (string) $x : '', (array) ($raw ?? [])));
			case 'video':
				$key = ['YouTube' => 'youtube', 'Vimeo' => 'vimeo', 'FacebookVideo' => 'facebook', 'Dailymotion' => 'dailymotion', 'SelfHostedVideo' => 'selfhostedvideo'][$s === '' ? 'YouTube' : $s] ?? '';
				$v   = $params[$key . '_value'] ?? '';

				return is_string($v) ? $v : '';
		}

		return $s;
	}

	protected function spDeviceOut(mixed $v): string|int|null
	{
		if (is_array($v)) {
			$unit = (string) ($v['unit'] ?? '');
			$n    = (string) (is_scalar($v['value'] ?? '') ? $v['value'] ?? '' : '');
			if ($n === '') {
				return $unit === 'auto' ? 'auto' : null;
			}

			return $unit === 'columns' ? (int) $n : $n . $unit;
		}

		return $v === null || $v === '' ? null : (is_numeric($v) ? (int) $v : (string) (is_scalar($v) ? $v : ''));
	}

	/** Sent settings that have no effect as the module is set now. */
	protected function spNoEffect(array $sent, array $fields, array $params): array
	{
		$out  = [];
		$sent = array_unique([...array_keys($sent), ...array_keys((array) ($sent['tablet'] ?? [])), ...array_keys((array) ($sent['mobile'] ?? []))]);
		foreach ($sent as $name) {
			$need = $fields[$name][4] ?? null;
			if ($need !== null && !in_array((string) (is_scalar($x = $this->spTake($params, $need[0]) ?? '') ? $x : ''), $need[1], true)) {
				$out[$need[2]][] = $name;
			}
		}

		return array_map(static fn ($names, $when) => implode(', ', $names) . (count($names) > 1 ? ' have' : ' has') . " an effect only when $when.", $out, array_keys($out));
	}
}
