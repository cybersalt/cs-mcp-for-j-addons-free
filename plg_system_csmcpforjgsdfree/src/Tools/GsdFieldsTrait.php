<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/**
 * The fields of an item: from what a caller sends to what Google Structured Data
 * stores, and back.
 *
 * A mapped field is one of
 *   {"source": "gsd.item.headline"}   a value of the page's item, the author, the page or the site
 *   {"custom": "text"}                typed text, smart tags allowed; a list where the field takes rows or lines
 *   {"fixed": "Hardcover"}            one of a list, a date, an image, a user
 *   {"selector": ".price", "read": "text"}   read from the finished page (Pro)
 *   {"off": true}                     leave the property out
 *   {"unset": true}                   nothing chosen: what the integration has under that name, if anything
 */
trait GsdFieldsTrait
{
	protected static array $gsReads = ['text' => 'text', 'html' => 'html', 'inner_html' => 'innerhtml', 'attribute' => 'attr', 'count' => 'count'];

	protected static array $gsImages = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'];

	protected static array $gsDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

	protected static array $gsSourceCache = [];

	// ----------------------------------------------------------------- sources

	/** @return array<string, array{0: string, 1: string}> source => [group, label], as the mapping list offers them for this integration */
	protected function gsSources(string $plugin): array
	{
		if (isset(self::$gsSourceCache[$plugin])) {
			return self::$gsSourceCache[$plugin];
		}
		$options = \GSD\MappingOptions::$options;
		$this->gsQuiet(static function () use ($plugin, &$options): void {
			\GSD\Helper::event('onMapOptions', [$plugin, &$options]);
		});
		$out = [];
		foreach ($options as $group => $sources) {
			foreach ((array) $sources as $value => $label) {
				$out[strtolower((string) $value)] = [Text::_((string) $group), Text::_((string) $label)];
			}
		}

		return self::$gsSourceCache[$plugin] = $out;
	}

	// ---------------------------------------------------------------- defaults

	/** What the form shows for a new item: every field with its default, where this integration has that source. */
	protected function gsDefaults(string $type, string $plugin): array
	{
		$out = [];
		foreach ($this->gsTypeFields($type) ?? [] as $name => $def) {
			$out[$name] = match ($def['kind']) {
				'map'      => $this->gsEmptyMap($def, isset($this->gsSources($plugin)[strtolower($def['default'])]) || isset($def['sources'][strtolower($def['default'])]) ? strtolower($def['default']) : ''),
				'choice'   => $def['multiple'] ? array_values(array_filter([$def['default']])) : ($def['default'] !== '' || $def['required'] ? $def['default'] : ($this->gsChoices($def)[0] ?? '')),
				'switch'   => in_array($def['default'], ['1', 'true'], true) ? '1' : '0',
				'selector' => is_array($d = json_decode($def['default'], true)) ? $d + ['selector' => '', 'task' => 'text', 'attr' => ''] : ['selector' => '', 'task' => 'text', 'attr' => ''],
				'rows'     => [],
				default    => $def['default'],
			};
		}

		return $out;
	}

	protected function gsEmptyMap(array $def, string $option): array
	{
		$out = ['option' => $option, 'custom' => ''];
		if ($def['fixed'] !== null) {
			$out['fixed'] = '';
		}
		if ($this->gsIsPro()) {
			$out['css_selector'] = ['selector' => '', 'task' => 'text', 'attr' => ''];
		}

		return $out;
	}

	// ----------------------------------------------------------------- writing

	/**
	 * Puts the sent fields into the stored ones.
	 *
	 * @param array $stored what is in the item now, or the defaults
	 */
	protected function gsApplyFields(mixed $sent, string $type, string $plugin, array $stored): array
	{
		$defs              = $this->gsTypeFields($type);
		$this->gsTagPlugin = $plugin;
		if ($defs === null) {
			$this->gsBad("This edition of Google Structured Data has no form for the content type $type.");
		}
		if (!is_array($sent) || ($sent !== [] && array_is_list($sent))) {
			$this->gsBad('fields must be an object: field name to value. list_gsd_content_types with type ' . $type . ' shows the fields.');
		}
		$unknown = array_diff(array_map('strval', array_keys($sent)), array_keys($defs));
		if ($unknown !== []) {
			$this->gsBad("The content type $type has no field " . $this->gsShow(implode(', ', $unknown)) . '. Fields: ' . implode(', ', array_keys($defs)) . '.');
		}
		foreach ($sent as $name => $value) {
			$label = "fields.$name";
			if ($value === null) {
				$this->gsBad("$label is null. Leave it out to keep what is stored.");
			}
			$stored[$name] = $this->gsFieldIn($value, $defs[$name], $label, $type, (string) $name, $plugin, $stored[$name] ?? null);
		}
		foreach ($sent as $name => $value) {
			if (($why = $this->gsHidden($defs[$name]['showon'], $stored)) !== null) {
				$this->gsBad("fields.$name only counts with $why.");
			}
		}
		$this->gsCheckTogether($type, $stored);

		return $stored;
	}

	protected function gsFieldIn(mixed $v, array $def, string $label, string $type, string $name, string $plugin, mixed $now): mixed
	{
		return match ($def['kind']) {
			'map'      => $this->gsMapIn($v, $def, $label, $type, $name, $plugin, is_array($now) ? $now : $this->gsEmptyMap($def, '')),
			'choice'   => $this->gsChoiceIn($v, $def, $label),
			'switch'   => $this->gsBool($v, $label) ? '1' : '0',
			'code'     => $this->gsCode($v, $label),
			'text'     => $this->gsText($v, $label),
			'selector' => $this->gsSelectorIn($v, $label),
			'rows'     => $this->gsRowsIn($v, $def['columns'], $label, $name),
			default    => $this->gsBad("$label is a kind of field these tools do not know. Set it on Google Structured Data's own screen."),
		};
	}

	protected function gsMapIn(mixed $v, array $def, string $label, string $type, string $name, string $plugin, array $now): array
	{
		$ways = array_values(array_filter(['source', $def['custom'] !== null ? 'custom' : null, $def['fixed'] !== null ? 'fixed' : null, 'selector', 'off', 'unset']));
		$got  = is_array($v) ? array_values(array_intersect($ways, array_keys($v))) : [];
		if (count($got) !== 1 || array_diff(array_keys($v), [$got[0], ...($got[0] === 'selector' ? ['read', 'attribute'] : [])]) !== []) {
			$this->gsBad("$label must be an object with one of " . implode(', ', $ways) . ', for example {"source": "gsd.item.headline"}; got ' . $this->gsShow($v) . '.');
		}
		$way = $got[0];
		$x   = $v[$way];
		$now += $this->gsEmptyMap($def, '');

		switch ($way) {
			case 'off':
			case 'unset':
				if ($x !== true) {
					$this->gsBad("$label.$way can only be true.");
				}
				if ($def['required']) {
					$this->gsBad("$label is required, so it cannot be left out. Give it a source, a custom or a fixed value.");
				}
				$now['option'] = $way === 'off' ? '_disabled_' : '';

				return $now;
			case 'source':
				$x = is_string($x) ? strtolower(trim($x)) : $x;
				if (!is_string($x) || (!isset($this->gsSources($plugin)[$x]) && !isset($def['sources'][$x]) && $x !== ($now['option'] ?? null))) {
					$this->gsBad("$label: " . $this->gsShow($x) . " is not a source the integration $plugin offers. list_gsd_mapping_options shows them.");
				}
				$now['option'] = $x;

				return $now;
			case 'selector':
				if (!$this->gsNeedsPro()) {
					$this->gsBad("$label: reading a value from the page with a CSS selector needs Google Structured Data Pro and the add-on MCP for Google Structured Data Pro.");
				}
				$now['css_selector'] = $this->gsSelectorIn($v, $label);
				$now['option']       = '_css_selector_';

				return $now;
			case 'custom':
				$now['custom'] = $this->gsCustomIn($x, $def['custom'], "$label.custom");
				$now['option'] = '_custom_';

				return $now;
			default:
				$now['fixed']  = $this->gsFixedIn($x, $def['fixed'], "$label.fixed", $type, $name, $now);
				$now['option'] = 'fixed';

				return $now;
		}
	}

	protected function gsSelectorIn(mixed $v, string $label): array
	{
		if (!is_array($v) || array_diff(array_keys($v), ['selector', 'read', 'attribute']) !== [] || !isset($v['selector'])) {
			$this->gsBad("$label must be an object such as {\"selector\": \".price\", \"read\": \"text\"}; read can be " . implode(', ', array_keys(self::$gsReads)) . '; got ' . $this->gsShow($v) . '.');
		}
		$selector = trim($this->gsString($v['selector'], "$label.selector", 500));
		if ($selector === '' || preg_match('/[<{}\r\n\t]/', $selector)) {
			$this->gsBad("$label.selector must be one CSS selector, such as .product .price; got " . $this->gsShow($v['selector']) . '.');
		}
		$read      = $this->gsEnum($v['read'] ?? 'text', "$label.read", array_keys(self::$gsReads));
		$attribute = isset($v['attribute']) ? trim($this->gsString($v['attribute'], "$label.attribute", 100)) : '';
		if (($read === 'attribute') !== ($attribute !== '') || ($attribute !== '' && preg_match('/^[a-z_:][a-z0-9_:.-]*\z/i', $attribute) !== 1)) {
			$this->gsBad("$label: read \"attribute\" goes with attribute, the name of one, such as content or src.");
		}

		return ['selector' => $selector, 'task' => self::$gsReads[$read], 'attr' => $attribute];
	}

	protected function gsChoiceIn(mixed $v, array $def, string $label): mixed
	{
		$choices = $this->gsChoices($def);
		$one     = function (mixed $x, string $label) use ($choices, $def): string {
			$x = is_int($x) ? (string) $x : $x;
			if (is_string($x)) {
				foreach ($choices as $c) {
					if (strcasecmp($c, trim($x)) === 0) {
						return (string) $c;
					}
				}
			}
			$this->gsBad("$label: " . $this->gsShow($x) . ' is not one of its values' . (isset($def['list'])
				? '. ' . (in_array($def['list'], ['countries', 'currencies'], true) ? 'It takes a two or three letter code.' : 'list_gsd_field_values of MCP for Google Structured Data Pro shows them.')
				: ': ' . implode(', ', $choices) . '.'));
		};
		if (!$def['multiple']) {
			return $one($v, $label);
		}
		$v = is_string($v) ? [$v] : $v;
		if (!is_array($v) || $v === [] || !array_is_list($v) || count($v) > 50) {
			$this->gsBad("$label must be a list of values, at most 50.");
		}

		return array_values(array_unique(array_map(static fn ($x) => $one($x, $label), $v)));
	}

	protected function gsCustomIn(mixed $v, array $def, string $label): mixed
	{
		switch ($def['as']) {
			case 'rows':
				return $this->gsRowsIn($v, $def['columns'], $label, 'custom');
			case 'lines':
			case 'commas':
				if (is_array($v) && $v !== [] && array_is_list($v)) {
					$lines = $def['as'] === 'lines';
					$v     = implode($lines ? "\n" : ', ', array_map(function ($x) use ($label, $lines) {
						$x = trim($this->gsText($x, "$label (each one)", 2000));
						if ($x === '' || preg_match('/[\r\n]/', $x)) {
							$this->gsBad("$label: each one must be one line of text.");
						}

						return $lines ? $x : str_replace(',', '\\,', $x);
					}, $v));
				}
				break;
			case 'day':
				return $this->gsDate($v, $label, false);
			case 'coordinates':
				if (!is_string($v) || preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*\z/', $v, $m) !== 1 || abs((float) $m[1]) > 90 || abs((float) $m[2]) > 180) {
					if (!is_string($v) || !str_contains($v, '{')) {
						$this->gsBad("$label must be latitude and longitude, such as \"49.2827, -123.1207\"; got " . $this->gsShow($v) . '.');
					}
					break;
				}

				return $m[1] . ', ' . $m[2];
			case 'rating':
				$v = is_int($v) || is_float($v) ? (string) $v : (is_string($v) ? trim($v) : $v);
				if (!is_string($v) || (preg_match('/^\d{1,3}(\.\d{1,2})?\z/', $v) !== 1 && !str_contains($v, '{'))) {
					$this->gsBad("$label must be a number, such as 4.5; got " . $this->gsShow($v) . '.');
				}
				break;
		}
		$v = $this->gsText(is_int($v) || is_float($v) ? (string) $v : $v, $label);
		if (trim($v) === '') {
			$this->gsBad("$label is empty. Send {\"off\": true} to leave the property out.");
		}

		return preg_match('/[\r\n]/', trim($v)) === 1 ? $v : trim($v);
	}

	protected function gsFixedIn(mixed $v, array $def, string $label, string $type, string $name, array $now = []): mixed
	{
		switch ($def['as']) {
			case 'choice':
				return $this->gsChoiceIn($v, $def, $label);
			case 'image':
				return $this->gsFile($v, $label, self::$gsImages);
			case 'date':
				return $this->gsToUtc($type, $name, $this->gsDate($v, $label, !$def['day']));
			case 'user':
				$id = $this->gsInt($v, $label, 1);
				if (($now['option'] ?? '') !== 'fixed' || (string) ($now['fixed'] ?? '') !== (string) $id) {
					$this->gsRequireUser($id, $label);
				}

				return (string) $id;
			case 'hours':
				return $this->gsHoursIn($v, $label);
		}

		return $this->gsText($v, $label);
	}

	/**
	 * A user whose name an item prints. An account that may open Users can take anybody;
	 * others their own account and the authors of articles they may view, and they get one
	 * answer for all the rest, whether that user exists or not.
	 */
	protected function gsRequireUser(int $id, string $label): void
	{
		$db = $this->db;
		if ($this->gsActor !== null && $this->gsActor->authorise('core.manage', 'com_users')) {
			if ((int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__users'))->where('id = ' . $id))->loadResult() === 0) {
				$this->gsBad("$label: there is no user $id on this site.");
			}

			return;
		}
		if ($this->gsActor !== null && (int) $this->gsActor->id === $id) {
			return;
		}
		$q = $db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__content', 'a'))
			->join('INNER', $db->quoteName('#__categories', 'c') . ' ON c.id = a.catid')
			->join('INNER', $db->quoteName('#__users', 'u') . ' ON u.id = a.created_by')
			->where('a.created_by = ' . $id)->where('a.state IN (1, 2)')->where('c.published > 0');
		$this->gsOnlyVisible($q, 'a.access');
		$this->gsOnlyVisible($q, 'c.access');
		if ((int) $db->setQuery($q)->loadResult() === 0) {
			$this->gsBad("$label: user $id cannot be used. The account this AI app acts for may not open Users, so it can take itself or the author of a published article it may view.");
		}
	}

	/** {"open": "always"} or {"open": "selected", "monday": ["09:00-17:00"]} */
	protected function gsHoursIn(mixed $v, string $label): array
	{
		if (!is_array($v) || !isset($v['open']) || array_diff(array_keys($v), ['open', ...self::$gsDays]) !== []) {
			$this->gsBad("$label must be an object such as {\"open\": \"selected\", \"monday\": [\"09:00-12:00\", \"13:00-17:00\"], \"saturday\": []}, or {\"open\": \"always\"}; got " . $this->gsShow($v) . '.');
		}
		$open = $this->gsEnum($v['open'], "$label.open", ['not_given', 'always', 'selected']);
		$out  = ['option' => ['not_given' => '0', 'always' => '1', 'selected' => '2'][$open]];
		if ($open === 'selected' ? count($v) < 2 : count($v) > 1) {
			$this->gsBad($open === 'selected' ? "$label: say on which days it is open." : "$label: days go with open \"selected\".");
		}
		foreach (self::$gsDays as $day) {
			$row = ['start' => '', 'end' => '', 'start1' => '', 'end1' => ''];
			if (isset($v[$day])) {
				$hours = $v[$day];
				if (!is_array($hours) || !array_is_list($hours) || count($hours) > 2) {
					$this->gsBad("$label.$day must be a list of at most two times, such as [\"09:00-17:00\"]; an empty list means open all day. Leave a closed day out.");
				}
				foreach ($hours as $n => $h) {
					if (!is_string($h) || preg_match('/^([01]\d|2[0-3]):([0-5]\d)\s*-\s*(?:([01]\d|2[0-3]):([0-5]\d)|24:00)\z/', $h, $m) !== 1) {
						$this->gsBad("$label.$day: write a time as 09:00-17:00; got " . $this->gsShow($h) . '.');
					}
					$row['start' . ($n ?: '')] = $m[1] . ':' . $m[2];
					$row['end' . ($n ?: '')]   = isset($m[3]) ? $m[3] . ':' . $m[4] : '23:59';
				}
				$row = ['enabled' => '1'] + $row;
			}
			$out[$day] = $row;
		}

		return $out;
	}

	/** A list of small forms, stored as {name0: {…}, name1: {…}} like Joomla's repeatable form does. */
	protected function gsRowsIn(mixed $v, array $columns, string $label, string $prefix): array
	{
		$keys = array_keys($columns);
		if (!is_array($v) || !array_is_list($v) || count($v) > 200) {
			$this->gsBad("$label must be a list" . (count($keys) > 1 ? ' of objects with ' . implode(', ', $keys) : ' of texts') . ', at most 200.');
		}
		$out = [];
		foreach ($v as $n => $row) {
			$row = is_string($row) && count($keys) === 1 ? [$keys[0] => $row] : $row;
			if (!is_array($row) || array_is_list($row) || array_diff(array_keys($row), $keys) !== []) {
				$this->gsBad("$label, row " . ($n + 1) . ' must have ' . implode(', ', $keys) . ' and nothing else; got ' . $this->gsShow($row) . '.');
			}
			$store = [];
			$empty = true;
			foreach ($columns as $key => $col) {
				$x  = $row[$key] ?? '';
				$at = "$label, row " . ($n + 1) . ", $key";
				if ($x === '' || $x === null) {
					$store[$key] = $col['type'] === 'list' ? ($col['options'][0] ?? '') : '';
					continue;
				}
				$empty       = false;
				$store[$key] = match ($col['type']) {
					'list'  => $this->gsEnum($x, $at, $col['options']),
					'line'  => $this->gsNoBraces($this->gsPlain($x, $at, 1000), $at),
					'email' => $this->gsEmail($x, $at),
					'url'   => $this->gsUrl($x, $at),
					'media' => $this->gsFile($x, $at, self::$gsImages),
					default => $this->gsText($x, $at),
				};
			}
			if ($empty) {
				$this->gsBad("$label, row " . ($n + 1) . ' is empty.');
			}
			$out[$prefix . $n] = $store;
		}

		return $out;
	}

	/** Runs the date through the same step Google Structured Data's form does: the account's time zone to UTC, for the fields it does that for. */
	protected function gsToUtc(string $type, string $name, string $date): string
	{
		$data = ['item_reviewed_product_pricevaliduntil' => ['option' => '', 'fixed' => ''], $name => ['option' => 'fixed', 'fixed' => $date]];
		$data[$name] = ['option' => 'fixed', 'fixed' => $date];
		$this->gsQuiet(static function () use ($type, &$data): void {
			\GSD\Schemas\Helper::getInstance($type)->onSave($data);
		});

		return (string) $data[$name]['fixed'];
	}

	/** A stored UTC time in the account's time zone. */
	protected function gsLocal(string $utc): string
	{
		$app = Factory::getApplication();

		return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))
			->setTimezone(new \DateTimeZone((string) ($app->getIdentity()?->getParam('timezone') ?: $app->get('offset', 'UTC'))))->format('Y-m-d H:i:s');
	}

	protected function gsFromUtc(string $type, string $name, string $date): string
	{
		try {
			$local = $this->gsLocal($date);

			return $this->gsToUtc($type, $name, $local) === (new \DateTimeImmutable($date))->format('Y-m-d H:i:s') ? $local : $date;
		} catch (\Throwable) {
			return $date;
		}
	}

	// ---------------------------------------------------------- whole-type checks

	/** Joomla's showon ("mode:manual", "type:A,B"): what is missing for the field to count, or null. */
	protected function gsHidden(string $showon, array $stored): ?string
	{
		if ($showon === '') {
			return null;
		}
		foreach (preg_split('/\[(AND|OR)\]/', $showon) ?: [] as $part) {
			[$name, $values] = explode(':', $part, 2) + [1 => ''];
			$is              = $stored[$name] ?? '';
			$is              = is_array($is) ? $is : [(string) $is];
			if (array_intersect($is, explode(',', $values)) === []) {
				return $name . ' ' . (str_contains($values, ',') ? 'one of ' : '') . str_replace(',', ', ', $values);
			}
		}

		return null;
	}

	/** Required fields that have nothing, by name. */
	protected function gsMissing(string $type, array $stored): array
	{
		$out = [];
		foreach ($this->gsTypeFields($type) ?? [] as $name => $def) {
			if (!$def['required'] || $this->gsHidden($def['showon'], $stored) !== null) {
				continue;
			}
			$is = $stored[$name] ?? null;
			if ($def['kind'] === 'map' ? in_array($is['option'] ?? '', ['', '_disabled_'], true) : in_array($is, [null, '', []], true)) {
				$out[] = $name;
			}
		}

		return $out;
	}

	/** FAQ and HowTo: rows for "manual", selectors for "auto". */
	protected function gsCheckTogether(string $type, array $stored): void
	{
		if (!isset($stored['mode'])) {
			return;
		}
		foreach ($this->gsTypeFields($type) ?? [] as $name => $def) {
			if ($def['showon'] === '' || $this->gsHidden($def['showon'], $stored) !== null) {
				continue;
			}
			$is = $stored[$name] ?? null;
			if ($def['kind'] === 'rows') {
				if ($is === [] || $is === null) {
					$this->gsBad("mode {$stored['mode']} needs $name, with at least one row.");
				}
				if ($type === 'faq') {
					foreach (array_values($is) as $n => $row) {
						if (trim((string) $row['question']) === '' || trim((string) $row['answer']) === '') {
							$this->gsBad("fields.$name, row " . ($n + 1) . ' needs a question and an answer.');
						}
					}
				}
			}
			if ($type === 'faq' && $def['kind'] === 'text' && trim((string) $is) === '') {
				$this->gsBad("mode {$stored['mode']} needs $name.");
			}
		}
	}

	// ----------------------------------------------------------------- reading

	/** The fields of an item in the way they are written; nothing chosen goes to "unset". */
	protected function gsReadFields(string $type, array $stored): array
	{
		$defs = $this->gsTypeFields($type);
		if ($defs === null) {
			return $stored === [] ? [] : ['stored' => $stored];
		}
		$out   = [];
		$unset = [];
		foreach ($defs as $name => $def) {
			$is = $stored[$name] ?? null;
			if ($this->gsHidden($def['showon'], $stored) !== null) {
				continue;
			}
			if ($is === null || ($def['kind'] === 'map' && (is_array($is) ? (string) ($is['option'] ?? '') : '') === '')) {
				$unset[] = $name;
				continue;
			}
			$out[$name] = match ($def['kind']) {
				'map'      => $this->gsMapOut($is, $def, $type, $name),
				'switch'   => in_array((string) (is_scalar($is) ? $is : ''), ['1', 'true'], true),
				'selector' => $this->gsSelectorOut($is),
				'rows'     => $this->gsRowsOut($is, $def['columns']),
				default    => $is,
			};
		}

		return ['fields' => $out ?: new \stdClass()] + ($unset !== [] ? ['unset' => $unset] : []);
	}

	protected function gsMapOut(array $is, array $def, string $type, string $name): array
	{
		switch ((string) $is['option']) {
			case '_disabled_':
				return ['off' => true];
			case '_css_selector_':
				return $this->gsSelectorOut($is['css_selector'] ?? []);
			case '_custom_':
				$v = $is['custom'] ?? '';
				if (($def['custom']['as'] ?? '') === 'rows') {
					return ['custom' => $this->gsRowsOut($v, $def['custom']['columns'])];
				}

				return ['custom' => ($def['custom']['as'] ?? '') === 'lines' && is_string($v) ? array_values(array_filter(array_map('trim', explode("\n", $v)), static fn ($x) => $x !== '')) : $v];
			case 'fixed':
				$v = $is['fixed'] ?? '';
				if (($def['fixed']['as'] ?? '') === 'date' && is_string($v) && $v !== '') {
					$v = $def['fixed']['day'] ? substr($v, 0, 10) : $this->gsFromUtc($type, $name, $v);
				} elseif (($def['fixed']['as'] ?? '') === 'hours' && is_array($v)) {
					$v = $this->gsHoursOut($v);
				} elseif (($def['fixed']['as'] ?? '') === 'user') {
					$v = (int) $v;
				}

				return ['fixed' => $v];
		}

		return ['source' => (string) $is['option']];
	}

	protected function gsSelectorOut(mixed $is): array
	{
		$is  = is_array($is) ? $is : [];
		$out = ['selector' => (string) ($is['selector'] ?? ''), 'read' => array_search($is['task'] ?? 'text', self::$gsReads, true) ?: 'text'];

		return $out + ($out['read'] === 'attribute' ? ['attribute' => (string) ($is['attr'] ?? '')] : []);
	}

	protected function gsRowsOut(mixed $rows, array $columns): array
	{
		$out = [];
		foreach (is_array($rows) ? $rows : [] as $row) {
			$row = array_filter(is_array($row) ? $row : [], static fn ($x) => $x !== '' && $x !== null);
			if ($row !== []) {
				$out[] = count($columns) === 1 ? reset($row) : $row;
			}
		}

		return $out;
	}

	protected function gsHoursOut(array $v): array
	{
		$out = ['open' => ['0' => 'not_given', '1' => 'always', '2' => 'selected'][(string) ($v['option'] ?? '0')] ?? 'not_given'];
		if ($out['open'] === 'selected') {
			foreach (self::$gsDays as $day) {
				$d = $v[$day] ?? [];
				if (empty($d['enabled'])) {
					continue;
				}
				$out[$day] = [];
				foreach (['', '1'] as $n) {
					if (!empty($d['start' . $n]) && !empty($d['end' . $n])) {
						$out[$day][] = $d['start' . $n] . '-' . $d['end' . $n];
					}
				}
			}
		}

		return $out;
	}

	/** How each field is written, for list_gsd_content_types. $sources: what the integration offers. */
	protected function gsDescribeField(array $def, array $sources): array
	{
		$values = static fn (array $d): array => isset($d['list']) ? ['values_from' => $d['list']] : ['values' => $d['options']];
		$out    = ['label' => $def['label']] + ($def['required'] ? ['required' => true] : []);
		if ($def['about'] !== '') {
			$out['about'] = mb_strlen($def['about']) > 300 ? mb_substr($def['about'], 0, 300) . '…' : $def['about'];
		}
		if ($def['example'] !== '') {
			$out['example'] = $def['example'];
		}
		if ($def['showon'] !== '') {
			$out['only_with'] = $def['showon'];
		}
		$columns = $def['columns'] ?? $def['custom']['columns'] ?? [];
		if (count($columns) > 1) {
			$out['row'] = array_map(static fn (array $c): string => ['list' => 'one of ' . implode(', ', $c['options']), 'media' => 'the path of an image on this site', 'url' => 'a web address', 'email' => 'an email address'][$c['type']] ?? 'text', $columns);
		}
		if ($def['kind'] !== 'map') {
			return $out + ['takes' => match ($def['kind']) {
				'choice'   => $def['multiple'] ? 'a list of values' : 'one value',
				'switch'   => 'true or false',
				'selector' => '{"selector": "…", "read": "' . implode('|', array_keys(self::$gsReads)) . '", "attribute": "…"}',
				'rows'     => 'a list of {' . implode(', ', array_keys($def['columns'])) . '}',
				'code'     => 'code, printed as it is',
				default    => 'text',
			}] + ($def['kind'] === 'choice' ? $values($def) : []) + ($def['default'] !== '' && $def['kind'] !== 'rows' ? ['default' => $def['kind'] === 'selector' ? $this->gsSelectorOut(json_decode($def['default'], true)) : $def['default']] : []);
		}
		$takes = ['source'];
		if ($def['custom'] !== null) {
			$takes['custom'] = match ($def['custom']['as']) {
				'rows'        => 'a list of ' . (count($def['custom']['columns']) === 1 ? 'texts' : '{' . implode(', ', array_keys($def['custom']['columns'])) . '}'),
				'lines', 'commas' => 'text or a list of texts',
				'day'         => 'a date, 2026-12-24',
				'coordinates' => 'latitude, longitude',
				'rating'      => 'a number',
				default       => 'text',
			};
		}
		if ($def['fixed'] !== null) {
			$takes['fixed'] = match ($def['fixed']['as']) {
				'choice' => ($def['fixed']['multiple'] ? 'a list from ' : 'one of ') . (isset($def['fixed']['list']) ? $def['fixed']['list'] : implode(', ', $def['fixed']['options'])),
				'user'   => 'a user id',
				'image'  => 'the path of an image on this site',
				'date'   => $def['fixed']['day'] ? 'a date, 2026-12-24' : 'a date, 2026-12-24 or 2026-12-24 18:30, in the account\'s time zone',
				'hours'  => '{"open": "not_given|always|selected", "monday": ["09:00-17:00"], …}',
				default  => 'text',
			};
		}
		if ($this->gsIsPro()) {
			$takes['selector'] = 'a CSS selector, with read and attribute; set with MCP for Google Structured Data Pro';
		}
		if (!$def['required']) {
			$takes[] = 'off';
			$takes[] = 'unset';
		}
		$ways = [];
		foreach ($takes as $k => $t) {
			$ways[is_int($k) ? $t : $k] = is_int($k) ? ($t === 'source' ? 'see list_gsd_mapping_options' : 'true') : $t;
		}

		return $out + ['takes' => $ways] + (isset($sources[strtolower($def['default'])]) || isset($def['sources'][strtolower($def['default'])]) ? ['default' => ['source' => strtolower($def['default'])]] : []) + ($def['sources'] !== [] ? ['extra_sources' => $def['sources']] : []);
	}
}
