<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\Database\ParameterType;

/**
 * Publishing rules (Pro): who sees a field, and where.
 *
 * Stored in params.rules as groups: {enabled, matching_method all|any, rules: [{name,
 * enabled, operator, value, params}]}. One matching group is enough. What a rule may
 * hold comes from the framework's own form files (xml/conditions), read when the tool
 * runs, so new conditions of a later version work too.
 *
 * A rule without a value is skipped by the framework, and a field whose rules are all
 * skipped shows to everyone, so an incomplete rule is refused here.
 *
 * The dates of a date rule are stored in UTC. Advanced Custom Fields turns them from
 * local time into UTC on every save of a field, so acfRulesForSave() writes the offset
 * to them, also when something else of the field is changed.
 */
trait AcfConditionsTrait
{
	/** Where the vendor's own plugin acts on publishing rules. */
	protected static array $acfRuleContexts = ['com_content.article', 'com_content.categories', 'com_dpcalendar.event'];

	/** Where the form has the tab for them too. */
	protected static array $acfRuleForms = ['com_users.user', 'com_contact.contact'];

	protected ?array $acfCatalog = null;

	/** Every rule of every group, whichever way it is stored. */
	protected function acfRuleList(mixed $rules): array
	{
		$out = [];
		foreach ($this->acfGroups($rules) as $group) {
			foreach ((array) ($group['rules'] ?? []) as $rule) {
				if (is_array($rule)) {
					$out[] = $rule;
				}
			}
		}

		return $out;
	}

	protected function acfGroups(mixed $rules): array
	{
		$rules = is_string($rules) ? json_decode($rules, true) : $rules;

		return is_array($rules) ? array_values(array_filter($rules, 'is_array')) : [];
	}

	// ------------------------------------------------------------------ catalog

	/** @return array<string, array> stored name => title, about, section, needs (components) */
	protected function acfConditionCatalog(): array
	{
		if ($this->acfCatalog !== null) {
			return $this->acfCatalog;
		}
		$out = [];
		foreach (\NRFramework\Conditions\ConditionsHelper::getConditionsList('Advanced Custom Fields') as $section) {
			foreach ((array) ($section['conditions'] ?? []) as $key => $info) {
				$needs = [];
				$name  = (string) $key;
				foreach (explode('|', (string) $key) as $part) {
					if (str_contains($part, '#')) {
						[$component, $name] = explode('#', $part, 2);
						$needs[]            = $component;
					}
				}
				$out[$name] = [
					'title'   => (string) ($info['title'] ?? $name),
					'about'   => trim(strip_tags((string) ($info['desc'] ?? ''))),
					'section' => (string) ($section['title'] ?? ''),
					'needs'   => $needs,
				];
			}
		}

		return $this->acfCatalog = $out;
	}

	/** "Joomla/Menu", "joomla\menu" or "Menu" → the stored name. */
	protected function acfConditionName(mixed $v, string $label): string
	{
		if (!is_string($v) || $v === '') {
			$this->acfBad("$label needs a type, for example \"Joomla/Menu\" or \"URL\".");
		}
		$want  = strtolower(str_replace('/', '\\', trim($v)));
		$short = [];
		foreach (array_keys($this->acfConditionCatalog()) as $name) {
			if (strtolower($name) === $want) {
				return $name;
			}
			if (str_ends_with(strtolower($name), '\\' . $want)) {
				$short[] = $name;
			}
		}
		if (count($short) === 1) {
			return $short[0];
		}
		$this->acfBad("$label: there is no condition type " . $this->acfShow($v) . '. Types: ' . str_replace('\\', '/', implode(', ', array_keys($this->acfConditionCatalog()))) . '.');
	}

	protected function acfConditionInstalled(string $name): bool
	{
		$needs = $this->acfConditionCatalog()[$name]['needs'] ?? [];
		foreach ($needs as $component) {
			if ((int) ($this->acfExtensionRow('component', $component)['enabled'] ?? 0) === 1) {
				return true;
			}
		}

		return $needs === [];
	}

	/**
	 * What a condition takes, from the framework's form file.
	 *
	 * @return array<string, array> "operator", "value" and "params.x" => kind, options, min, repeat
	 */
	protected function acfConditionForm(string $name): array
	{
		$file = JPATH_PLUGINS . '/system/nrframework/xml/conditions/' . strtolower(str_replace('\\', '/', $name)) . '.xml';
		$xml  = preg_match('/^[A-Za-z0-9\\\\]+$/D', $name) && is_file($file) ? simplexml_load_string((string) file_get_contents($file)) : false;
		if ($xml === false) {
			$this->acfBad('The framework on this site has no form for the condition ' . $this->acfShow($name) . '.');
		}
		$out = [];
		foreach ($xml->xpath('//field[not(ancestor::field)]') as $field) {
			$in  = $field->xpath('ancestor::fields[@name="params"]') ? 'params.' : '';
			$def = $this->acfConditionField($field);
			if ($def !== null) {
				$out[$in . $field['name']] = $def;
			}
		}

		return $out;
	}

	protected function acfConditionField(\SimpleXMLElement $f): ?array
	{
		$type    = strtolower((string) $f['type']);
		$options = [];
		foreach ($f->option as $o) {
			$options[] = (string) $o['value'];
		}
		$many = (string) $f['multiple'] === 'true';
		$min  = isset($f['min']) ? (int) $f['min'] : 0;

		switch ($type) {
			case 'comparator':
				return ['kind' => 'operator', 'options' => $options ?: ['includes', 'not_includes']];
			case 'list':
				return ['kind' => $many ? 'options' : 'option', 'options' => $options, 'default' => (string) $f['default']];
			case 'nrtoggle':
				return ['kind' => 'bool'];
			case 'number':
			case 'nrnumber':
				return ['kind' => 'number', 'min' => $min];
			case 'hidden':
				return ['kind' => 'fixed', 'default' => (string) ($f['default'] ?? '') ?: '1'];
			case 'calendar':
				return ['kind' => 'date'];
			case 'nr_time':
				return ['kind' => 'time'];
			case 'editor':
				return ['kind' => 'php'];
			case 'text':
			case 'textarea':
				return ['kind' => 'text'];
			case 'tfinputrepeater':
				$sub = $f->xpath('form//field[@name="value"]')[0] ?? null;
				if ($f->xpath('form//field[@name="params"]')) {
					return ['kind' => 'products'];
				}

				return ['kind' => strtolower((string) ($sub['type'] ?? '')) === 'user' ? 'users' : 'texts'];
			case 'nrdevice':
				return ['kind' => 'options', 'options' => ['desktop', 'tablet', 'mobile']];
			case 'nros':
				return ['kind' => 'options', 'options' => ['linux', 'mac', 'android', 'ios', 'windows', 'blackberry', 'chromeos']];
			case 'nrbrowser':
				return ['kind' => 'options', 'options' => ['chrome', 'firefox', 'edge', 'ie', 'safari', 'opera']];
			case 'nr_geo':
				$list = (string) $f['geo'] === 'continents' ? \NRFramework\Continents::getContinentsList() : \NRFramework\Countries::getCountriesList();

				return ['kind' => 'options', 'options' => array_map('strval', array_keys((array) $list))];
			case 'contentlanguage':
				return ['kind' => 'language'];
			case 'nrcomponents':
				return ['kind' => 'options', 'options' => $this->acfFrontComponents()];
			case 'nrmenuitems':
				return ['kind' => 'menu'];
			case 'nrk2':
				return (string) $f['group'] === 'pagetypes' ? ['kind' => 'words'] : ['kind' => 'ids'];
			case 'nrgrouplevel':
				return ['kind' => 'ids', 'table' => '#__usergroups', 'what' => 'user group'];
			case 'accesslevel':
				return ['kind' => 'ids', 'table' => '#__viewlevels', 'what' => 'access level'];
			case 'boxes':
				return ['kind' => 'ids', 'table' => '#__rstbox', 'what' => 'EngageBox popup'];
			case 'tag':
				return ['kind' => 'ids', 'table' => '#__tags', 'what' => 'tag'];
			case 'nr_content':
				return ['kind' => 'ids', 'table' => '#__categories', 'what' => 'category'];
			case 'componentitems':
				return ['kind' => 'ids'] + ((string) $f['preset'] === 'content' ? ['table' => '#__content', 'what' => 'article'] : []);
			case 'virtuemartcomponentitems':
			case 'nrvirtuemartcategories':
			case 'nrhikashopcategories':
			case 'convertforms':
			case 'campaigns':
			case 'akeebasubs':
			case 'acymailing':
				return ['kind' => 'ids'];
		}

		return null;
	}

	/** The components the vendor's own list offers: switched on, with pages of their own. */
	protected function acfFrontComponents(): array
	{
		$q   = $this->db->getQuery(true)->select($this->db->quoteName('element'))->from($this->db->quoteName('#__extensions'))
			->where($this->db->quoteName('type') . ' = ' . $this->db->quote('component'))->where($this->db->quoteName('enabled') . ' = 1')->order($this->db->quoteName('element'));
		$out = [];
		foreach ($this->db->setQuery($q)->loadColumn() ?: [] as $name) {
			$dir = JPATH_SITE . '/components/' . $name;
			if (preg_match('/^com_[a-z0-9_]+$/D', (string) $name) && (is_dir("$dir/views") || is_dir("$dir/View") || is_dir("$dir/view"))) {
				$out[] = $name;
			}
		}

		return $out;
	}

	// ------------------------------------------------------------------ writing

	protected function acfGroupsSchema(string $types): array
	{
		return [
			'type'        => 'array',
			'items'       => ['type' => 'object'],
			'description' => 'Groups of rules; one matching group is enough. Each: {"match": "all" or "any", "rules": [{"type", "operator", "value", "params"}]}. ' . $types,
		];
	}

	/** The groups as sent → as Advanced Custom Fields stores them. Never returns a list without a working rule. */
	protected function acfBuildGroups(mixed $groups): array
	{
		if (!is_array($groups) || $groups === [] || !array_is_list($groups)) {
			$this->acfBad('groups must be a list with at least one group: [{"match": "all", "rules": […]}]. To show the field to everyone, always, use show always.');
		}
		$out = [];
		$on  = 0;
		foreach ($groups as $i => $group) {
			$label = 'groups[' . $i . ']';
			if (!is_array($group) || !is_array($group['rules'] ?? null) || $group['rules'] === [] || !array_is_list($group['rules'])) {
				$this->acfBad("$label needs rules, a list with at least one rule.");
			}
			$this->acfKeys($group, ['match', 'enabled', 'rules'], $label);
			$enabled = !array_key_exists('enabled', $group) || $this->acfBool($group['enabled'], "$label.enabled");
			$rules   = [];
			foreach ($group['rules'] as $j => $rule) {
				$built   = $this->acfBuildRule($rule, "{$label}.rules[$j]");
				$rules[] = $built;
				$on     += $enabled && $built['enabled'] === '1' ? 1 : 0;
			}
			$out[] = [
				'enabled'         => $enabled ? '1' : '0',
				'matching_method' => $this->acfEnum($group['match'] ?? 'all', "$label.match", ['all', 'any']),
				'rules'           => $rules,
			];
		}
		if ($on === 0) {
			$this->acfBad('Every rule or group is switched off, and Advanced Custom Fields would then show the field to everyone. Leave at least one on, or use show always.');
		}

		return $out;
	}

	protected function acfKeys(array $v, array $known, string $label): void
	{
		if (($unknown = array_diff(array_map('strval', array_keys($v)), $known)) !== []) {
			$this->acfBad("$label cannot hold " . $this->acfShow(implode(', ', $unknown)) . '. It takes: ' . implode(', ', $known) . '.');
		}
	}

	protected function acfBuildRule(mixed $rule, string $label): array
	{
		if (!is_array($rule)) {
			$this->acfBad("$label must be an object with at least a type.");
		}
		$this->acfKeys($rule, ['type', 'title', 'enabled', 'operator', 'value', 'params'], $label);
		$name = $this->acfConditionName($rule['type'] ?? null, $label);
		if (!$this->acfConditionInstalled($name)) {
			$this->acfBad("$label: " . str_replace('\\', '/', $name) . ' needs ' . implode(' or ', $this->acfConditionCatalog()[$name]['needs']) . ', which is not installed and on.');
		}
		$form   = $this->acfConditionForm($name);
		$params = $rule['params'] ?? [];
		if (!is_array($params) || ($params !== [] && array_is_list($params))) {
			$this->acfBad("$label.params must be an object.");
		}
		$this->acfKeys($params, array_values(array_map(static fn ($k) => substr($k, 7), array_filter(array_keys($form), static fn ($k) => str_starts_with($k, 'params.')))), "$label.params");
		foreach (['operator', 'value'] as $key) {
			if (array_key_exists($key, $rule) && !isset($form[$key]) && !($key === 'operator' && isset($form['params.operator']))) {
				$this->acfBad("$label: " . str_replace('\\', '/', $name) . " takes no $key.");
			}
		}

		$out = ['name' => $name, 'enabled' => !array_key_exists('enabled', $rule) || $this->acfBool($rule['enabled'], "$label.enabled") ? '1' : '0'];
		if (isset($form['operator'])) {
			$out['operator'] = $this->acfOperator($rule['operator'] ?? null, $form['operator']['options'], "$label.operator");
		} elseif (isset($form['params.operator']) && array_key_exists('operator', $rule)) {
			// Same thing for the person asking, stored in another place.
			if (array_key_exists('operator', $params)) {
				$this->acfBad("$label has the operator twice; send it once.");
			}
			$params['operator'] = $rule['operator'];
		}
		$operator = '';
		if (isset($form['params.operator'])) {
			$operator = $form['params.operator']['kind'] === 'operator'
				? $this->acfOperator($params['operator'] ?? null, $form['params.operator']['options'], "$label.operator")
				: $this->acfEnum($params['operator'] ?? $form['params.operator']['default'], "$label.params.operator", $form['params.operator']['options']);
			$out['params']['operator'] = $operator;
		}
		if (isset($form['value'])) {
			$optional = $name === 'Joomla\\Menu' && ($params['noitem'] ?? false) !== false
				|| str_starts_with($operator, 'within_');
			if (!array_key_exists('value', $rule) && $form['value']['kind'] !== 'fixed') {
				if (!$optional) {
					$this->acfBad("$label needs a value: " . $this->acfKindHint($form['value']) . '.');
				}
			} else {
				$out['value'] = $this->acfRuleValue($form['value'], $rule['value'] ?? null, "$label.value");
			}
		}
		foreach ($form as $key => $def) {
			if ($key === 'params.operator' || !str_starts_with($key, 'params.')) {
				continue;
			}
			$key = substr($key, 7);
			if (array_key_exists($key, $params)) {
				$out['params'][$key] = $this->acfRuleValue($def, $params[$key], "$label.params.$key");
			} elseif (in_array($def['kind'], ['option', 'bool'], true)) {
				$out['params'][$key] = $def['default'] ?? '0';
			} elseif ($def['kind'] === 'options') {
				$out['params'][$key] = [$def['default']];
			}
		}

		return $this->acfCheckRule($out, $label, $operator);
	}

	protected function acfOperator(mixed $v, array $options, string $label): string
	{
		if ($v === null) {
			$this->acfBad("$label is required: " . implode(', ', $options) . '.');
		}

		return $this->acfEnum($v, $label, $options);
	}

	/** What one field alone cannot tell. */
	protected function acfCheckRule(array $rule, string $label, string $operator): array
	{
		$p = $rule['params'] ?? [];
		if ($rule['name'] === 'Date\\Date') {
			// Both ends are needed: the vendor's form has no empty end, it starts from the current time.
			if (empty($p['publish_up']) || empty($p['publish_down'])) {
				$this->acfBad("$label needs params.publish_up and params.publish_down, the start and the end (YYYY-MM-DD HH:MM in the site's time zone). For no end give a date far away, such as 2099-12-31 23:59.");
			}
			if ($p['publish_down'] <= $p['publish_up']) {
				$this->acfBad("$label ends before it starts.");
			}
		}
		if ($rule['name'] === 'Date\\Time' && (empty($p['publish_up']) || empty($p['publish_down']))) {
			$this->acfBad("$label needs params.publish_up and params.publish_down, both as HH:MM.");
		}
		if ($rule['name'] === 'Date\\Time' && $p['publish_down'] <= $p['publish_up']) {
			$this->acfBad("$label ends before it starts. For a time across midnight use two rules with match any: from the start to 23:59, and from 00:00 to the end.");
		}
		if ($operator === 'range') {
			if (!isset($p['value2'])) {
				$this->acfBad("$label: with operator range, value is the lower end and params.value2 the upper end.");
			}
		}
		if (str_starts_with($operator, 'within_') && !isset($p['within_value'])) {
			$this->acfBad("$label: $operator needs params.within_value, a number.");
		}
		if ($rule['name'] === 'Cookie' && !in_array($operator, ['exists', 'not_exists', 'empty', 'not_empty'], true) && ($p['content'] ?? '') === '') {
			$this->acfBad("$label: operator $operator needs params.content, the text to compare with.");
		}
		if ($rule['name'] === 'URL' && ($p['regex'] ?? '0') === '1') {
			foreach ($rule['value'] as $v) {
				if (@preg_match('#' . str_replace('#', '\#', $v['value']) . '#siu', '') === false) {
					$this->acfBad("$label.value: " . $this->acfShow($v['value']) . ' is not a valid regular expression.');
				}
			}
		}
		if ($rule['name'] === 'IP') {
			foreach ($rule['value'] as $v) {
				if (!preg_match('/^\d{1,3}(-\d{1,3})?(\.\d{1,3}(-\d{1,3})?){0,3}$/D', $v['value'])) {
					$this->acfBad("$label.value takes IPv4 addresses, starts of addresses or ranges, such as 192.0.2.5, 192.0.2 or 192.0.2.10-20; got " . $this->acfShow($v['value']) . '.');
				}
			}
		}

		return $rule;
	}

	/** What a value looks like, for messages and for list_acf_condition_types. */
	protected function acfKindHint(array $def): string
	{
		return match ($def['kind']) {
			'operator', 'option' => 'one of ' . implode(', ', $def['options']),
			'options'   => $def['options'] === [] ? 'nothing: this site has none' : 'a list with one or more of ' . (count($def['options']) > 40 ? 'two-letter codes such as ' . implode(', ', array_slice($def['options'], 0, 3)) : implode(', ', $def['options'])),
			'ids'       => 'a list of ' . ($def['what'] ?? 'item') . ' ids',
			'menu'      => 'a list of menu item ids, or "type.<menutype>" for a whole menu',
			'language'  => 'a list of language tags such as en-GB',
			'words'     => 'a list of words',
			'users'     => 'a list of user ids',
			'texts'     => 'a list of texts',
			'products'  => 'a list of {"id", "operator" (any, equal, less_than, less_than_or_equal_to, greater_than, greater_than_or_equal_to, range), "value", "value2"}',
			'number'    => 'a number',
			'bool'      => 'true or false',
			'date'      => 'a date as YYYY-MM-DD HH:MM in the site\'s time zone',
			'time'      => 'a time as HH:MM',
			'php'       => 'PHP code that returns true or false (Super Users only)',
			default     => 'a text',
		};
	}

	protected function acfRuleValue(array $def, mixed $v, string $label): mixed
	{
		switch ($def['kind']) {
			case 'option':
				return $this->acfEnum(is_bool($v) ? (int) $v : $v, $label, $def['options']);
			case 'options':
				return array_map(fn ($x) => $this->acfEnum($x, $label, $def['options']), $this->acfValues($v, $label, $def));
			case 'bool':
				return $this->acfBool($v, $label) ? '1' : '0';
			case 'fixed':
				return $def['default'];
			case 'number':
				if ((!is_int($v) && !is_float($v) && !(is_string($v) && is_numeric($v))) || (float) $v < $def['min'] || (float) $v > 1e12) {
					$this->acfBad("$label must be a number of {$def['min']} or more; got " . $this->acfShow($v) . '.');
				}

				return (string) $v;
			case 'text':
				$v = trim($this->acfString($v, $label, 1000));
				if ($v === '') {
					$this->acfBad("$label cannot be empty.");
				}

				return $v;
			case 'texts':
				return array_map(function ($x) use ($label) {
					$x = trim($this->acfString($x, $label, 1000));
					if ($x === '') {
						$this->acfBad("$label holds an empty text.");
					}

					return ['value' => $x];
				}, $this->acfValues($v, $label, $def));
			case 'words':
				return array_map(function ($x) use ($label) {
					if (!is_string($x) || !preg_match('/^[A-Za-z0-9_.-]{1,60}$/D', $x)) {
						$this->acfBad("$label holds " . $this->acfShow($x) . '; it takes single words.');
					}

					return $x;
				}, $this->acfValues($v, $label, $def));
			case 'users':
				return array_map(static fn ($id) => ['value' => (string) $id], $this->acfExisting($this->acfValues($v, $label, $def), $label, '#__users', 'user'));
			case 'ids':
				$ids = $this->acfExisting($this->acfValues($v, $label, $def), $label, $def['table'] ?? '', $def['what'] ?? '');

				return array_map('strval', $ids);
			case 'menu':
				$types = $ids = [];
				foreach ($this->acfValues($v, $label, $def) as $x) {
					if (is_string($x) && str_starts_with($x, 'type.')) {
						$types[] = $x;
					} else {
						$ids[] = $x;
					}
				}
				$menus = $this->db->setQuery($this->db->getQuery(true)->select($this->db->quoteName('menutype'))->from($this->db->quoteName('#__menu_types'))
					->where($this->db->quoteName('client_id') . ' = 0'))->loadColumn() ?: [];
				foreach ($types as $x) {
					if (!in_array(substr($x, 5), $menus, true)) {
						$this->acfBad("$label: there is no menu " . $this->acfShow(substr($x, 5)) . '. Menus: ' . implode(', ', $menus) . '.');
					}
				}

				return [...$types, ...array_map('strval', $ids === [] ? [] : $this->acfExisting($ids, $label, '#__menu', 'menu item'))];
			case 'language':
				$known = $this->db->setQuery($this->db->getQuery(true)->select($this->db->quoteName('lang_code'))->from($this->db->quoteName('#__languages')))->loadColumn() ?: [];

				return array_map(fn ($x) => $this->acfEnum($x, $label, $known), $this->acfValues($v, $label, $def));
			case 'products':
				return array_map(fn ($x) => $this->acfProduct($x, $label), $this->acfValues($v, $label, $def));
			case 'date':
				return $v === '' ? '' : $this->acfDateIn($v, $label);
			case 'time':
				if (!is_string($v) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $v)) {
					$this->acfBad("$label must be a time as HH:MM; got " . $this->acfShow($v) . '.');
				}

				return $v;
			case 'php':
				if (!$this->acfActorIsSuper()) {
					throw new McpException(-32002, $this->acfNothing() . "$label is PHP code that runs on the site. Only a Super User may set it.");
				}

				return $this->acfPhp($v, $label);
		}
		throw new \LogicException('Unknown condition field ' . $def['kind']);
	}

	/** PHP code, as the framework runs it: inside a function, without <?php, and without some functions. */
	protected function acfPhp(mixed $v, string $label): string
	{
		$v = (string) preg_replace('/^\s*<\?(php)?\s/i', '', $this->acfString($v, $label));
		if (trim($v) === '') {
			$this->acfBad("$label cannot be empty.");
		}
		try {
			token_get_all("<?php function check() {\n" . $v . "\n;return true;}", TOKEN_PARSE);
		} catch (\ParseError $e) {
			$this->acfBad("$label is not valid PHP: " . $this->acfShow($e->getMessage()) . ' on line ' . max(1, $e->getLine() - 1) . '.');
		}
		if (preg_match('/(?<!curl_)\b(fopen|popen|unlink|rmdir|dl|escapeshellarg|escapeshellcmd|exec|passthru|proc_close|proc_open|shell_exec|symlink|system|pcntl_exec|eval|create_function)\b(\s*\(|\s+[\'"])/i', $v, $m) || preg_match('/(`).*?`/s', $v, $m)) {
			$this->acfBad("$label uses " . $this->acfShow($m[1]) . '. Advanced Custom Fields does not run code with that in it, and says nothing about it.');
		}

		return $v;
	}

	protected function acfProduct(mixed $x, string $label): array
	{
		if (is_int($x) || is_string($x)) {
			$x = ['id' => $x];
		}
		if (!is_array($x)) {
			$this->acfBad("$label holds " . $this->acfShow($x) . '; it takes ' . $this->acfKindHint(['kind' => 'products']) . '.');
		}
		$this->acfKeys($x, ['id', 'operator', 'value', 'value2'], $label);
		$operator = $this->acfEnum($x['operator'] ?? 'any', "$label operator", ['any', 'equal', 'less_than', 'less_than_or_equal_to', 'greater_than', 'greater_than_or_equal_to', 'range']);
		foreach (['value' => $operator !== 'any', 'value2' => $operator === 'range'] as $key => $needed) {
			if ($needed && !isset($x[$key])) {
				$this->acfBad("$label: operator $operator needs $key, a quantity.");
			}
		}

		return ['value' => (string) $this->acfInt($x['id'] ?? null, "$label id", 1), 'params' => [
			'operator' => $operator,
			'value'    => (string) $this->acfInt($x['value'] ?? 1, "$label value", 1, 1000000),
			'value2'   => (string) $this->acfInt($x['value2'] ?? 1, "$label value2", 1, 1000000),
		]];
	}

	protected function acfValues(mixed $v, string $label, array $def): array
	{
		if (!is_array($v) || $v === [] || !array_is_list($v) || count($v) > 500) {
			$this->acfBad("$label must be " . $this->acfKindHint($def) . '; got ' . $this->acfShow($v) . '.');
		}

		return array_values(array_unique($v, SORT_REGULAR));
	}

	/** @return int[] */
	protected function acfExisting(array $ids, string $label, string $table, string $what): array
	{
		$ids = array_map(fn ($id) => $this->acfInt($id, "$label (each id)", 1), $ids);
		if ($table !== '') {
			$db   = $this->db;
			$q    = $db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName($table))->whereIn($db->quoteName('id'), $ids);
			$also = ['#__menu' => ['client_id', 0], '#__categories' => ['extension', 'com_content']][$table] ?? null;
			if ($also !== null) {
				$q->where($db->quoteName($also[0]) . ' = :also')->bind(':also', $also[1], is_int($also[1]) ? ParameterType::INTEGER : ParameterType::STRING);
			}
			$missing = array_diff($ids, array_map('intval', $db->setQuery($q)->loadColumn() ?: []));
			if ($missing !== []) {
				$this->acfBad("$label: there is no $what with id " . implode(', ', $missing) . '.');
			}
		}

		return $ids;
	}

	// -------------------------------------------------------------------- dates

	protected function acfZone(): \DateTimeZone
	{
		return new \DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC') ?: 'UTC');
	}

	/** The site's local time → UTC, as Advanced Custom Fields stores it. */
	protected function acfDateIn(mixed $v, string $label): string
	{
		$d = is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/D', $v)
			? \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', match (strlen($v)) {
				10 => "$v 00:00:00",
				16 => "$v:00",
				default => $v,
			}, $this->acfZone()) : false;
		$bad = $d === false ? [] : (\DateTimeImmutable::getLastErrors() ?: ['warning_count' => 0]);
		if ($d === false || $bad['warning_count'] > 0) {
			$this->acfBad("$label must be a date as YYYY-MM-DD HH:MM; got " . $this->acfShow($v) . '.');
		}

		return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
	}

	protected function acfDateOut(mixed $v, string $format = 'Y-m-d H:i'): string
	{
		if (!is_string($v) || $v === '' || str_starts_with($v, '0000')) {
			return '';
		}
		try {
			$d = new Date($v, 'UTC');
			$d->setTimezone($this->acfZone());

			return $d->format($format, true);
		} catch (\Throwable) {
			return $v;
		}
	}

	// ------------------------------------------------------------------ reading

	/** Who sees the field, in the shape the tools take. */
	protected function acfReadRules(array $field): array
	{
		$catalog = $this->acfConditionCatalog();
		$groups  = [];
		$on      = 0;
		foreach ($this->acfGroups($field['params']['rules'] ?? '') as $group) {
			$g = ['match' => ($group['matching_method'] ?? 'all') === 'any' ? 'any' : 'all', 'rules' => []];
			if (!($live = (string) ($group['enabled'] ?? '1') === '1')) {
				$g['enabled'] = false;
			}
			foreach ((array) ($group['rules'] ?? []) as $rule) {
				if (!is_array($rule) || !is_string($rule['name'] ?? null) || $rule['name'] === '') {
					continue;
				}
				$g['rules'][] = $r = $this->acfReadRule($rule, $catalog);
				$on          += $live && ($r['enabled'] ?? true) && (isset($rule['value']) || isset($rule['params'])) ? 1 : 0;
			}
			if ($g['rules'] !== []) {
				$groups[] = $g;
			}
		}
		if ($groups === []) {
			return ['show' => 'always'];
		}
		$out = ['show' => 'rules', 'groups' => $groups];
		if ($on === 0) {
			$out['note'] = 'No rule is on, so Advanced Custom Fields shows this field to everyone.';
		}

		return $out;
	}

	/** Has the field a publishing rule with a date in it? */
	protected function acfHasDates(array $field): bool
	{
		foreach ($this->acfRuleList($field['params']['rules'] ?? []) as $rule) {
			if (($rule['name'] ?? '') === 'Date\\Date' && (($rule['params']['publish_up'] ?? '') !== '' || ($rule['params']['publish_down'] ?? '') !== '')) {
				return true;
			}
		}

		return false;
	}

	protected function acfDatesNote(string $which = 'this field'): string
	{
		return "To change the title, label, group, access or state of $which, use " . ($this->acfNeedsPro() ? 'update_acf_pro_field' : 'update_acf_field')
			. ', not MCP4J\'s update_custom_field: that one moves the dates of the rules by the time zone of the site.';
	}

	/** Stored rules → what the vendor's save expects. It turns dates into UTC; with the offset written out they are, and stay, the moment they were. */
	protected function acfRulesForSave(mixed $rules): mixed
	{
		$groups = is_string($rules) ? json_decode($rules, true) : $rules;
		$class  = '\\NRFramework\\Conditions\\Conditions\\Date\\Date';
		if (!is_array($groups) || !class_exists($class) || !method_exists($class, 'onBeforeSave')) {
			return $rules;
		}
		foreach ($groups as &$group) {
			if (!is_array($group) || !is_array($group['rules'] ?? null)) {
				continue;
			}
			foreach ($group['rules'] as &$rule) {
				if (!is_array($rule) || ($rule['name'] ?? '') !== 'Date\\Date') {
					continue;
				}
				foreach (['publish_up', 'publish_down'] as $key) {
					if (is_string($rule['params'][$key] ?? null) && $rule['params'][$key] !== '') {
						$rule['params'][$key] = preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/D', $rule['params'][$key])
							? $rule['params'][$key] . ' +00:00' : $this->acfDateOut($rule['params'][$key], 'Y-m-d H:i:s');
					}
				}
			}
			unset($rule);
		}
		unset($group);

		return $groups;
	}

	protected function acfReadRule(array $rule, array $catalog): array
	{
		$name = $rule['name'];
		$out  = ['type' => str_replace('\\', '/', $name), 'title' => $catalog[$name]['title'] ?? $name];
		if ((string) ($rule['enabled'] ?? '1') !== '1') {
			$out['enabled'] = false;
		}
		if (($rule['operator'] ?? '') !== '') {
			$out['operator'] = $rule['operator'];
		}
		if (strcasecmp($name, 'PHP') === 0) {
			$code         = (string) (is_scalar($rule['value'] ?? '') ? $rule['value'] ?? '' : '');
			$out['value'] = $this->acfActorIsSuper() ? $code : ($code === '' ? 'not set' : 'set (PHP code, shown to Super Users only)');

			return $out;
		}
		try {
			$form = isset($catalog[$name]) ? $this->acfConditionForm($name) : [];
		} catch (McpException) {
			$form = [];
		}
		if (isset($rule['value']) && ($form['value']['kind'] ?? '') !== 'fixed') {
			$out['value'] = $this->acfReadRuleValue($form['value'] ?? [], $rule['value']);
		}
		$params = [];
		foreach ((array) ($rule['params'] ?? []) as $key => $v) {
			if ($v !== '' && $v !== null) {
				$params[$key] = $this->acfReadRuleValue($form["params.$key"] ?? [], $v);
			}
		}
		if (isset($params['operator']) && !isset($out['operator'])) {
			$out['operator'] = $params['operator'];
		}
		unset($params['operator']);
		if ($params !== []) {
			$out['params'] = $params;
		}

		return $out;
	}

	protected function acfReadRuleValue(array $def, mixed $v): mixed
	{
		switch ($def['kind'] ?? '') {
			case 'bool':
				return (string) (is_scalar($v) ? $v : '') === '1';
			case 'date':
				return $this->acfDateOut($v);
			case 'number':
				return is_numeric($v) ? $v + 0 : $v;
			case 'products':
				return array_map(static fn ($x) => is_array($x) ? ['id' => (int) ($x['value'] ?? 0)] + (array) ($x['params'] ?? []) : $x, array_values((array) $v));
			case 'texts':
			case 'users':
			case 'ids':
			case 'menu':
				return array_values(array_map(static function ($x) {
					$x = is_array($x) ? ($x['value'] ?? '') : $x;

					return is_string($x) && preg_match('/^\d{1,18}$/D', $x) ? (int) $x : $x;
				}, is_array($v) ? $v : [$v]));
		}

		return is_array($v) && !array_is_list($v) && array_filter(array_keys($v), 'is_string') === [] ? array_values($v) : $v;
	}
}
