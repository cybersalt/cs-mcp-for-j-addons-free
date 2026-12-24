<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * Content types and what their fields take, read from Google Structured Data's own form
 * files each time, so a type or field it adds later works without a change here.
 *
 * A field is an array: kind, label, required, default, options, and for a mapped field
 * what its "fixed" and "custom" values are.
 *
 * - map: gets its value from the page's item, from the site, or from what is typed
 * - choice, types: one of a list, or more
 * - switch, text, code
 * - selector: a CSS selector with what to read from it
 * - rows: a list of small forms
 */
trait GsdTypesTrait
{
	protected static array $gsTypeCache = [];

	/** @return string[] the content types this edition offers */
	protected function gsTypes(): array
	{
		return array_values(array_map('strval', $this->gsQuiet(static fn () => \GSD\Helper::getContentTypes())));
	}

	protected function gsTypeLabel(string $type): string
	{
		$key   = 'GSD_' . strtoupper($type);
		$label = Text::_($key);

		return $label === $key ? $type : $label;
	}

	/** @return array<string, array>|null null when there is no form for it (the free edition has two) */
	protected function gsTypeFields(string $type): ?array
	{
		if (array_key_exists($type, self::$gsTypeCache)) {
			return self::$gsTypeCache[$type];
		}
		$file = $this->gsAdminPath() . '/models/forms/contenttypes/' . $type . '.xml';
		$xml  = preg_match('/^[a-z0-9_]+\z/', $type) === 1 && is_file($file) ? simplexml_load_file($file, \SimpleXMLElement::class, LIBXML_NONET) : false;
		if ($xml === false) {
			return self::$gsTypeCache[$type] = null;
		}
		$out = [];
		foreach ($xml->xpath('//fields[@name="' . $type . '"]//field[not(ancestor::field)]') ?: [] as $field) {
			$def = $this->gsFieldDef($field);
			if ($def !== null) {
				$out[(string) $field['name']] = $def;
			}
		}

		return self::$gsTypeCache[$type] = $out;
	}

	protected function gsFieldDef(\SimpleXMLElement $f): ?array
	{
		$type = strtolower((string) $f['type']);
		$def  = [
			'label'    => Text::_((string) $f['label']),
			'required' => (string) $f['required'] === 'true',
			'default'  => (string) $f['default'],
			'showon'   => (string) $f['showon'],
			'about'    => trim(strip_tags(Text::_((string) $f['description']))),
			'example'  => Text::_((string) $f['hint']),
		];
		if (in_array($type, ['map', 'mapuser', 'mapimage', 'mapdate'], true)) {
			$def += ['kind' => 'map', 'fixed' => null, 'custom' => ['as' => (string) $f['custom_value_multiple'] !== '' ? 'lines' : ((string) $f['split_on_commas'] !== '' ? 'commas' : 'text')], 'sources' => []];
			foreach ($f->option as $o) {
				$def['sources'][strtolower((string) $o['value'])] = Text::_((string) $o);
			}
			foreach ($f->subform->field ?? [] as $sub) {
				$as = $this->gsValueDef($sub);
				if (in_array((string) $sub['name'], ['fixed', 'custom'], true)) {
					$def[(string) $sub['name']] = $as;
				}
			}
			$def['fixed'] = ['mapuser' => ['as' => 'user'], 'mapimage' => ['as' => 'image'], 'mapdate' => ['as' => 'date', 'day' => (string) $f['format'] !== '']][$type] ?? $def['fixed'];
			if ((string) $f['hidecustomvalue'] !== '') {
				$def['custom'] = null;
			}
			unset($def['sources']['fixed'], $def['sources']['_custom_'], $def['sources']['_css_selector_'], $def['sources']['_disabled_'], $def['sources']['']);

			return $def;
		}

		return match ($type) {
			'list', 'radio'  => $def + ['kind' => 'choice', 'multiple' => (string) $f['multiple'] === 'true', 'options' => $this->gsXmlOptions($f)],
			'businesstypes', 'persontypes' => $def + ['kind' => 'choice', 'multiple' => (string) $f['multiple'] === 'true', 'list' => $type],
			'nrtoggle'       => $def + ['kind' => 'switch'],
			'textarea'       => $def + ['kind' => (string) $f['filter'] === 'raw' ? 'code' : 'text'],
			'text'           => $def + ['kind' => 'text'],
			'cssselector'    => $def + ['kind' => 'selector'],
			'subform'        => $def + ['kind' => 'rows', 'columns' => $this->gsColumns($f)],
			'note', 'spacer' => null,
			default          => $def + ['kind' => 'other'],
		};
	}

	/** What a "fixed" or "custom" value of a mapped field is. */
	protected function gsValueDef(\SimpleXMLElement $f): array
	{
		$multiple = (string) $f['multiple'] === 'true';

		return match (strtolower((string) $f['type'])) {
			'list'                          => ['as' => 'choice', 'multiple' => $multiple, 'options' => $this->gsXmlOptions($f)],
			'nr_geo'                        => ['as' => 'choice', 'multiple' => false, 'list' => 'countries'],
			'nr_currencies'                 => ['as' => 'choice', 'multiple' => false, 'list' => 'currencies'],
			'tassos_googleproductcategory'  => ['as' => 'choice', 'multiple' => false, 'list' => 'google_product_categories'],
			'openinghours'                  => ['as' => 'hours'],
			'media'                         => ['as' => 'image'],
			'user'                          => ['as' => 'user'],
			'calendar'                      => ['as' => 'day'],
			'nr_rate'                       => ['as' => 'rating'],
			'tflatlongmapselector'          => ['as' => 'coordinates'],
			'subform'                       => ['as' => 'rows', 'columns' => $this->gsColumns($f)],
			'textarea'                      => ['as' => 'text', 'long' => true],
			default                         => ['as' => 'text'],
		};
	}

	/** @return array<string, array> the fields of one row of a subform */
	protected function gsColumns(\SimpleXMLElement $f): array
	{
		$out = [];
		foreach ($f->form->field ?? [] as $c) {
			$out[(string) $c['name']] = [
				'type'    => strtolower((string) $c['type']),
				'label'   => Text::_((string) $c['label']),
				'options' => $this->gsXmlOptions($c),
			];
		}

		return $out;
	}

	/** @return string[] */
	protected function gsXmlOptions(\SimpleXMLElement $f): array
	{
		$out = [];
		foreach ($f->xpath('.//option') ?: [] as $o) {
			if ((string) $o['value'] !== '') {
				$out[] = (string) $o['value'];
			}
		}

		return $out;
	}

	/** The long value lists of Google Structured Data and Tassos' framework: value => label. */
	protected function gsList(string $list): array
	{
		static $cache = [];
		if (isset($cache[$list])) {
			return $cache[$list];
		}
		$fields = $this->gsAdminPath() . '/models/forms/fields/';
		$frame  = JPATH_PLUGINS . '/system/nrframework/fields/';

		return $cache[$list] = (array) $this->gsQuiet(function () use ($list, $fields, $frame): array {
			switch ($list) {
				case 'businesstypes':
					require_once $fields . 'businesstypes.php';
					$tree = (new \ReflectionProperty('JFormFieldBusinessTypes', 'businessTypes'))->getValue(new \JFormFieldBusinessTypes());
					$out  = [];
					$walk = static function (array $types) use (&$walk, &$out): void {
						foreach ($types as $key => $type) {
							$out[is_array($type) ? $key : $type] = '';
							if (is_array($type)) {
								$walk($type);
							}
						}
					};
					$walk($tree);

					return $out;
				case 'persontypes':
					require_once $fields . 'persontypes.php';

					return array_fill_keys((new \ReflectionProperty('JFormFieldPersonTypes', 'personTypes'))->getValue(new \JFormFieldPersonTypes()), '');
				case 'countries':
					return \NRFramework\Countries::getCountriesList();
				case 'currencies':
					require_once $frame . 'currencies.php';

					return (new \JFormFieldNR_Currencies())->currencies;
				case 'google_product_categories':
					require_once $frame . 'googleproductcategory.php';
					$out = [];
					foreach ((new \ReflectionProperty('JFormFieldTassos_GoogleProductCategory', 'categories'))->getValue() as $id => $first) {
						$out[$id] = $first['title'];
						foreach ($first['subcategories'] as $sub => $title) {
							$out[$sub] = $first['title'] . ' > ' . $title;
						}
					}

					return $out;
			}

			return [];
		});
	}

	/** The values a choice may have. */
	protected function gsChoices(array $def): array
	{
		return isset($def['list']) ? array_map('strval', array_keys($this->gsList($def['list']))) : $def['options'];
	}
}
