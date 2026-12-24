<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools;

\defined('_JEXEC') or die;

/**
 * Popup settings as arguments: one table says where each argument is stored, what
 * it may hold and how it reads, and the schema, the checks, the writing and the
 * reading all come from it. So a value that was read can be sent back as it is.
 *
 * Where: "#name" is a column of #__rstbox, anything else a (dotted) path in params.
 *
 * Kinds: title, note, label, html, css, js, class, zindex, colour, bool, tri, int,
 * enum, url, file, text size. Kinds starting with "r." are stored per device
 * (desktop, tablet, mobile); arguments set the desktop value, and the "tablet" and
 * "mobile" arguments hold the ones that differ there. The Pro add-on adds a few kinds
 * for its own fields (ebOwnKind).
 */
trait EngageboxFieldsTrait
{
	/** Trigger names of these tools => what EngageBox stores. The first two exist in the free edition. */
	protected static array $ebTriggers = [
		'page_load'       => 'pageload',
		'on_demand'       => 'ondemand',
		'click'           => 'onclick',
		'hover'           => 'elementHover',
		'scroll_depth'    => 'pageheight',
		'element_visible' => 'element',
		'exit_intent'     => 'userleave',
		'external_link'   => 'onexternallink',
		'adblock'         => 'onAdBlockDetect',
		'idle'            => 'onIdle',
		'floating_button' => 'floatingbutton',
	];

	/** After the visitor closes it. The first two exist in the free edition. */
	protected static array $ebAfterClosing = [
		'show_again'            => 'never',
		'hide_until_next_visit' => 'session',
		'hide_for_minutes'      => 'minutes',
		'hide_for_hours'        => 'hours',
		'hide_for_days'         => 'days',
		'hide_forever'          => 'ever',
	];

	/** What the free edition offers. */
	protected static array $ebFreeIn  = ['fadeIn', 'zoomIn'];
	protected static array $ebFreeOut = ['fadeOut', 'zoomOut', 'hinge', 'rollOut'];

	/** Settings both editions have. */
	protected function ebBaseFields(): array
	{
		$same = static fn (array $v): array => array_combine($v, $v);

		return [
			'name'               => ['#name', 'title', null, 'The popup\'s name in the administrator, and its heading when show_title is on. At most 50 characters.'],
			'content'            => ['#customhtml', 'html', null, 'The popup\'s HTML. Follows the account\'s Joomla text filters.'],
			'note'               => ['note', 'note', null, 'A note for the administrator only.'],
			'label_color'        => ['colorgroup', 'label_colour', null, 'Colour label in the popup list; empty for none. On Joomla 5 only the colours EngageBox\'s form offers there.'],
			'test_mode'          => ['#testmode', 'bool', null, 'Show it only to signed-in Super Users, and count no opens.'],
			'show_title'         => ['showtitle', 'bool', null, 'Show the name as a heading in the popup.'],
			'trigger'            => ['#triggermethod', 'enum', ['page_load' => 'pageload', 'on_demand' => 'ondemand', '?' => 'The other triggers need EngageBox Pro and are set with set_engagebox_trigger of MCP for EngageBox Pro.'],
				'page_load opens it when the page loads; on_demand only by a button or link (get_engagebox_button_code).'],
			'early_trigger'      => ['early_trigger', 'bool', null, 'With page_load: open as soon as the page can show it, without waiting for images.'],
			'after_closing'      => ['cookietype', 'enum', ['show_again' => 'never', 'hide_until_next_visit' => 'session', '?' => 'Hiding it for minutes, hours, days or forever needs EngageBox Pro and is set with set_engagebox_popup_behavior of MCP for EngageBox Pro.'],
				'What a visitor who closed it gets on the next page.'],
			'animation_open'     => ['animationin', 'enum', $same(self::$ebFreeIn) + ['?' => 'The other animations need EngageBox Pro and are set with set_engagebox_popup_behavior of MCP for EngageBox Pro.'], 'Opening animation.'],
			'animation_close'    => ['animationout', 'enum', $same(self::$ebFreeOut) + ['?' => 'The other animations need EngageBox Pro and are set with set_engagebox_popup_behavior of MCP for EngageBox Pro.'], 'Closing animation.'],
			'animation_duration' => ['duration', 'int', [0, 60000], 'Milliseconds.'],
			'position'           => ['#position', 'r.enum', $same(['top-left', 'top-center', 'top-right', 'middle-left', 'center', 'middle-right', 'bottom-left', 'bottom-center', 'bottom-right']), 'Where on the screen.'],
			'width'              => ['width', 'r.size', ['px', '%', 'em', 'rem'], 'Such as 500px or 80%.'],
			'height'             => ['height', 'r.size', ['px', '%', 'auto'], 'Such as auto or 400px.'],
			'padding'            => ['padding', 'r.box', null, 'Space inside: 30px, or top right bottom left as "10px 20px 10px 20px".'],
			'margin'             => ['margin', 'r.box', null, 'Space to the edge of the screen, written like padding.'],
			'text_color'         => ['textcolor', 'r.colour', null, 'Such as #333333 or rgba(51, 51, 51, 1).'],
			'background_color'   => ['backgroundcolor', 'r.colour', null, 'Such as #ffffff or transparent.'],
			'align'              => ['aligncontent', 'r.enum', ['auto' => 'auto', 'top-left' => 'act acl', 'top-center' => 'act acc', 'top-right' => 'act acr', 'middle-left' => 'acm acl', 'middle-center' => 'acm acc',
				'middle-right' => 'acm acr', 'bottom-left' => 'acb acl', 'bottom-center' => 'acb acc', 'bottom-right' => 'acb acr'], 'Where the content sits in the popup.'],
			'shadow'             => ['boxshadow', 'r.enum', ['none' => 'none', 'style-1' => '1', 'style-2' => '2', 'style-3' => '3', 'elevation' => 'elevation'], 'Shadow around the popup.'],
			'border_style'       => ['bordertype', 'r.enum', $same(['none', 'solid', 'dotted', 'double', 'dashed', 'inset', 'outset', 'groove', 'ridge', 'hidden']), 'Border.'],
			'border_color'       => ['bordercolor', 'r.colour', null, 'Border colour.'],
			'border_width'       => ['borderwidth', 'r.size', ['px'], 'Such as 1px.'],
			'border_radius'      => ['borderradius', 'r.radius', null, 'Rounded corners: 10px, or top-left top-right bottom-right bottom-left.'],
			'close_button'       => ['closebutton.show', 'r.enum', ['inside' => '1', 'outside' => '2', 'none' => '0'], 'Close button.'],
			'close_button_type'  => ['closebutton.source', 'r.enum', $same(['icon', 'image']), 'A cross, or an image of your own.'],
			'close_button_color' => ['closebutton.color', 'r.colour', null, 'Colour of the cross.'],
			'close_button_hover_color' => ['closebutton.hover', 'r.colour', null, 'Its colour under the mouse.'],
			'close_button_size'  => ['closebutton.size', 'r.size', ['px'], 'Such as 30px.'],
			'close_button_image' => ['closebutton.image', 'r.image', null, 'Path of an image on this site, such as images/close.png.'],
			'close_button_delay' => ['closebutton.delay', 'r.size', ['ms'], 'Show the close button after this many milliseconds.'],
			'statistics'         => ['stats', 'tri', null, 'Count opens: as in the Options, yes or no.'],
			'show_when_offline'  => ['assign_offline', 'tri', null, 'Show it while the site is offline.'],
			'css_class'          => ['classsuffix', 'class', null, 'Extra CSS classes on the popup.'],
			'z_index'            => ['zindex', 'zindex', null, 'Stacking order; empty for EngageBox\'s own (99999).'],
			'custom_css'         => ['customcss', 'css', null, 'CSS for the page the popup is on; .eb-{eb.id} is this popup. Needs an account whose text filters allow raw HTML.'],
			'custom_js'          => ['customcode', 'js', null, 'JavaScript for the page the popup is on. Needs an account whose text filters allow raw HTML.'],
		];
	}

	// ------------------------------------------------------------------- schema

	protected function ebFieldsSchema(array $fields): array
	{
		$out    = [];
		$device = [];
		foreach ($fields as $name => [, $kind, $opt, $description]) {
			$kind = str_starts_with($kind, 'r.') ? substr($kind, 2) : $kind;
			$p    = match ($kind) {
				'bool'  => ['type' => 'boolean'],
				'int', 'popup', 'module' => ['type' => 'integer'],
				'list'  => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $opt]],
				'tri'   => ['type' => 'string', 'enum' => ['global', 'yes', 'no']],
				'enum'  => ['type' => 'string', 'enum' => array_values(array_diff(array_map('strval', array_keys($opt)), ['?']))],
				default => ['type' => 'string'],
			};
			$out[$name] = $p + ['description' => $description];
			if (str_starts_with($fields[$name][1], 'r.')) {
				$device[] = $name;
			}
		}
		if ($device !== []) {
			foreach (['tablet', 'mobile'] as $d) {
				$out[$d] = ['type' => 'object', 'description' => "What differs on a $d, for example {\"{$device[0]}\": …}. Names: " . implode(', ', $device) . '. "inherit" goes back to the desktop value.'];
			}
		}

		return $out;
	}

	// ------------------------------------------------------------------ writing

	/**
	 * Puts the sent arguments into the row's columns and params. Checks everything;
	 * the first wrong value stops the call.
	 */
	protected function ebApplyFields(array $arguments, array $fields, array &$cols, array &$params): void
	{
		foreach ($fields as $name => [$at, $kind, $opt]) {
			if (!array_key_exists($name, $arguments)) {
				continue;
			}
			if (str_starts_with($kind, 'r.')) {
				$this->ebPutDevice($at, 'desktop', $this->ebDeviceValue(substr($kind, 2), $opt, $arguments[$name], $name, false), $kind, $opt, $cols, $params);
			} else {
				$this->ebPut($at, $this->ebStoredValue($kind, $opt, $arguments[$name], $name), $cols, $params);
			}
		}
		foreach (['tablet', 'mobile'] as $device) {
			if (!array_key_exists($device, $arguments) || isset($fields[$device])) {
				continue;
			}
			if (!is_array($arguments[$device]) || ($arguments[$device] !== [] && array_is_list($arguments[$device]))) {
				$this->ebBad("$device must be an object such as {\"width\": \"90%\"}; got " . $this->ebShow($arguments[$device]) . '.');
			}
			foreach ($arguments[$device] as $name => $value) {
				$field = $fields[$name] ?? null;
				if ($field === null || !str_starts_with($field[1], 'r.')) {
					$this->ebBad("$device cannot hold " . $this->ebShow((string) $name) . '. It takes: ' . implode(', ', array_keys(array_filter($fields, static fn ($f) => str_starts_with($f[1], 'r.')))) . '.');
				}
				$this->ebPutDevice($field[0], $device, $this->ebDeviceValue(substr($field[1], 2), $field[2], $value, "$device.$name", true), $field[1], $field[2], $cols, $params);
			}
		}
	}

	private function ebStoredValue(string $kind, mixed $opt, mixed $v, string $label): string|array
	{
		if ($v === self::$ebHiddenText) {
			$this->ebBad("$label is hidden from this account, and this is the notice that says so. Leave it out to keep what is stored.");
		}
		switch ($kind) {
			case 'title':
				$v = $this->ebTitle($v, $label);
				if ($v === '') {
					$this->ebBad("$label cannot be empty.");
				}

				return $v;
			case 'note':
				return $this->ebPlain($v, $label, 2000, true);
			case 'label':
				return $this->ebLabel($v, $label);
			case 'html':
				return $this->ebHtml($v, $label);
			case 'css':
			case 'js':
				return $this->ebCode($v, $label);
			case 'class':
				$v = trim($this->ebString($v, $label, 200));
				if (!preg_match('/^[A-Za-z0-9_ -]*$/', $v)) {
					$this->ebBad("$label takes letters, digits, spaces, - and _; got " . $this->ebShow($v) . '.');
				}

				return $v;
			case 'zindex':
				return $v === '' ? '' : (string) $this->ebInt($v, $label, 0, 2147483647);
			case 'colour':
				return $this->ebColour($v, $label);
			case 'label_colour':
				return $v === '' || $v === 'none' ? 'none' : $this->ebLabelColour($this->ebColour($v, $label), $label);
			case 'bool':
				return $this->ebBool($v, $label) ? '1' : '0';
			case 'tri':
				return ['global' => '', 'yes' => '1', 'no' => '0'][$this->ebEnum($v, $label, ['global', 'yes', 'no'])];
			case 'int':
				return (string) $this->ebInt($v, $label, $opt[0], $opt[1]);
			case 'enum':
				return (string) $opt[$this->ebEnum($v, $label, array_values(array_diff(array_map('strval', array_keys($opt)), ['?'])), (string) ($opt['?'] ?? ''))];
			case 'url':
				return $v === '' ? '' : $this->ebUrl($v, $label);
			case 'file':
				return $v === '' ? '' : $this->ebFile($v, $label, $opt);
			case 'textsize':
				[$n, $unit] = $this->ebSize($v, $label, $opt);

				return $unit === 'auto' ? 'auto' : $n . $unit;
		}

		return $this->ebOwnKind($kind, $opt, $v, $label);
	}

	/** Kinds of a tool's own field table. */
	protected function ebOwnKind(string $kind, mixed $opt, mixed $v, string $label): string|array
	{
		throw new \LogicException("Unknown kind $kind");
	}

	/** How they read; null for as stored. */
	protected function ebOwnKindOut(string $kind, mixed $opt, mixed $raw): mixed
	{
		return null;
	}

	/** One device's value, as EngageBox's own form stores it. */
	private function ebDeviceValue(string $kind, mixed $opt, mixed $v, string $label, bool $mayInherit): string|array
	{
		$inherit = $mayInherit && $v === 'inherit';
		switch ($kind) {
			case 'enum':
				return $inherit ? (string) ($opt['?inherit'] ?? '')
					: (string) $opt[$this->ebEnum($v, $label, array_values(array_diff(array_map('strval', array_keys($opt)), ['?', '?inherit'])))];
			case 'onoff':
				return $inherit ? 'inherit' : ($this->ebBool($v, $label) ? '1' : '0');
			case 'colour':
				return $inherit ? '' : $this->ebColour($v, $label);
			case 'image':
				return $inherit || $v === '' ? '' : $this->ebFile($v, $label, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'avif']);
			case 'size':
				[$n, $unit] = $inherit ? ['', $opt[0]] : $this->ebSize($v, $label, $opt);

				return ['value' => $n, 'unit' => $unit];
			case 'box':
			case 'radius':
				$sides = $kind === 'box' ? ['top', 'right', 'bottom', 'left'] : ['top_left', 'top_right', 'bottom_right', 'bottom_left'];
				if ($inherit || $v === '') {
					return array_fill_keys($sides, '') + ['unit' => 'px', 'linked' => '1'];
				}
				$parts = preg_split('/\s+/', is_string($v) ? trim($v) : (string) (is_int($v) || is_float($v) ? $v : ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
				if ($parts === [] || count($parts) > 4) {
					$this->ebBad("$label takes one to four sizes, such as 30px or \"10px 20px\"; got " . $this->ebShow($v) . '.');
				}
				$sizes = array_map(fn ($p) => $this->ebSize($p, $label, ['px', '%', 'em', 'rem']), $parts);
				if (count(array_unique(array_column($sizes, 1))) > 1) {
					$this->ebBad("$label: EngageBox keeps one unit for all four sides; got " . $this->ebShow($v) . '.');
				}
				$n = array_column($sizes, 0);
				$n = [$n[0], $n[1] ?? $n[0], $n[2] ?? $n[0], $n[3] ?? $n[1] ?? $n[0]];

				return array_combine($sides, $n) + ['unit' => $sizes[0][1], 'linked' => count(array_unique($n)) === 1 ? '1' : '0'];
		}
		throw new \LogicException("Unknown device kind $kind");
	}

	private function ebPut(string $at, mixed $value, array &$cols, array &$params): void
	{
		if ($at[0] === '#') {
			$cols[substr($at, 1)] = $value;

			return;
		}
		$ref = &$params;
		foreach (explode('.', $at) as $key) {
			if (!is_array($ref)) {
				$ref = [];
			}
			$ref = &$ref[$key];
		}
		$ref = $value;
	}

	private function ebPutDevice(string $at, string $device, string|array $value, string $kind, mixed $opt, array &$cols, array &$params): void
	{
		$all = $this->ebDevices($this->ebTake($at, $cols, $params));
		if (!array_key_exists('desktop', $all) && $device !== 'desktop') {
			$all = ['desktop' => ''] + $all;
		}
		$all[$device] = $value;
		foreach (['desktop', 'tablet', 'mobile'] as $d) {
			// The form always stores all three; an older record may have the desktop only.
			$all[$d] ??= $this->ebDeviceValue(substr($kind, 2), $opt, 'inherit', $at, true);
		}
		$all = array_replace(array_flip(['desktop', 'tablet', 'mobile']), $all);
		$this->ebPut($at, $at[0] === '#' ? (string) json_encode($all) : $all, $cols, $params);
	}

	// ------------------------------------------------------------------ reading

	private function ebTake(string $at, array $cols, array $params): mixed
	{
		if ($at[0] === '#') {
			return $cols[substr($at, 1)] ?? null;
		}
		$v = $params;
		foreach (explode('.', $at) as $key) {
			if (!is_array($v) || !array_key_exists($key, $v)) {
				return null;
			}
			$v = $v[$key];
		}

		return $v;
	}

	/** A stored per-device value, whichever way it was written: JSON text, a plain value, or per device. */
	private function ebDevices(mixed $v): array
	{
		if (is_string($v) && $v !== '' && $v[0] === '{') {
			$v = json_decode($v, true);
		}
		if (is_array($v)) {
			return array_intersect_key($v, ['desktop' => 1, 'tablet' => 1, 'mobile' => 1]);
		}

		return $v === null || $v === '' ? [] : ['desktop' => (string) $v];
	}

	/**
	 * The settings, by argument name. Per-device ones give the desktop value; what
	 * differs on a tablet or mobile is under "tablet" and "mobile".
	 */
	protected function ebReadFields(array $fields, array $cols, array $params): array
	{
		$out = $tablet = $mobile = [];
		foreach ($fields as $name => [$at, $kind, $opt]) {
			$raw = $this->ebTake($at, $cols, $params);
			if (!str_starts_with($kind, 'r.')) {
				$out[$name] = $this->ebPlainOut($kind, $opt, $raw);
				continue;
			}
			$all        = $this->ebDevices($raw);
			$kind       = substr($kind, 2);
			$out[$name] = $this->ebDeviceOut($kind, $opt, $all['desktop'] ?? null) ?? '';
			foreach (['tablet' => &$tablet, 'mobile' => &$mobile] as $device => &$list) {
				$v = $this->ebDeviceOut($kind, $opt, $all[$device] ?? null);
				if ($v !== null) {
					$list[$name] = $v;
				}
			}
			unset($list);
		}
		if ($tablet !== []) {
			$out['tablet'] = $tablet;
		}
		if ($mobile !== []) {
			$out['mobile'] = $mobile;
		}

		return $out;
	}

	private function ebPlainOut(string $kind, mixed $opt, mixed $raw): mixed
	{
		$s = is_scalar($raw) ? (string) $raw : '';
		switch ($kind) {
			case 'bool':
				return $s === '1' || $raw === true;
			case 'int':
				return $s === '' ? null : (int) $s;
			case 'tri':
				return ['' => 'global', '1' => 'yes', '0' => 'no'][$s] ?? 'global';
			case 'label_colour':
				return $s === 'none' ? '' : $s;
			case 'enum':
				unset($opt['?']);
				$key = array_search($s, $opt, true);
				if ($key !== false) {
					return $key;
				}
				foreach ([self::$ebTriggers, self::$ebAfterClosing] as $known) {
					if (($key = array_search($s, $known, true)) !== false) {
						return $key;
					}
				}

				return $s;
		}

		return $this->ebOwnKindOut($kind, $opt, $raw) ?? $this->ebTyped($s);
	}

	/** null = nothing of its own (it follows the desktop). */
	private function ebDeviceOut(string $kind, mixed $opt, mixed $v): string|bool|null
	{
		if (is_array($v) && !array_key_exists('unit', $v) && array_key_exists('value', $v)) {
			$v = $v['value'];
		}
		if ($v === null || $v === '' || $v === 'inherit') {
			return null;
		}
		switch ($kind) {
			case 'enum':
				unset($opt['?'], $opt['?inherit']);
				$key = array_search((string) (is_scalar($v) ? $v : ''), $opt, true);

				return $key === false ? (is_scalar($v) ? (string) $v : null) : (string) $key;
			case 'onoff':
				return (string) (is_scalar($v) ? $v : '') === '1';
			case 'colour':
				// Without JavaScript the colour picker leaves "none" for an empty colour.
				return is_string($v) && !in_array($v, ['none', ''], true) ? $v : null;
			case 'image':
				return is_string($v) ? (string) preg_replace('/#joomlaImage:.*$/', '', $v) : null;
			case 'size':
				if (!is_array($v)) {
					return is_scalar($v) ? (is_numeric($v) ? $v . $opt[0] : (string) $v) : null;
				}
				if (($v['unit'] ?? '') === 'auto') {
					return 'auto';
				}
				$n = (string) ($v['value'] ?? '');

				return $n === '' ? null : $n . ($v['unit'] ?? $opt[0]);
			case 'box':
			case 'radius':
				if (!is_array($v)) {
					return is_scalar($v) ? (string) $v : null;
				}
				$sides = $kind === 'box' ? ['top', 'right', 'bottom', 'left'] : ['top_left', 'top_right', 'bottom_right', 'bottom_left'];
				$n     = array_map(static fn ($s) => (string) (is_scalar($v[$s] ?? '') ? $v[$s] ?? '' : ''), $sides);
				if (implode('', $n) === '') {
					return null;
				}
				$n = array_map(static fn ($x) => ($x === '' ? '0' : $x) . ($v['unit'] ?? 'px'), $n);

				return count(array_unique($n)) === 1 ? $n[0] : implode(' ', $n);
		}

		return null;
	}

	/** Joomla 5 shows this field as a fixed set of colours, and saving the popup there would drop any other. */
	private function ebLabelColour(string $colour, string $label): string
	{
		$offered = ['#049cdb', '#46a546', '#9d261d', '#ffc40d', '#f89406', '#c3325f', '#7a43b6', '#ffffff', '#999999', '#555555', '#000000'];
		if (version_compare(JVERSION, '6.0', '<') && !in_array($colour = strtolower($colour), $offered, true)) {
			$this->ebBad("$label: on Joomla 5 EngageBox's form offers only " . implode(', ', $offered) . ', and would drop another colour at the next save.');
		}

		return $colour;
	}
}
