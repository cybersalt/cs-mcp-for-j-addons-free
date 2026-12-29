<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\Database\ParameterType;

/**
 * Display conditions: for whom a snippet runs, and where.
 *
 * Stored as groups of rules: {enabled, matching_method all|any, rules: [{name,
 * enabled, operator, value, params}]}. One matching group is enough. What a rule
 * may hold comes from the framework's own form files (xml/conditions), read when
 * the tool runs, so new conditions of a later version work too.
 *
 * A rule without a value is skipped by the framework, and a snippet whose rules are
 * all skipped runs everywhere, so an incomplete rule is refused here.
 */
trait CodesnippetsConditionsTrait
{
	/** The conditions the free edition offers. */
	protected static array $csFreeConditions = ['Joomla\\Menu', 'URL', 'Homepage', 'Date\\Date', 'Date\\Time'];

	private ?array $csCatalog = null;

	/** Every rule of every group, whichever way it is stored. */
	protected function csRuleList(mixed $rules): array
	{
		$out = [];
		foreach ($this->csGroups($rules) as $group) {
			foreach ((array) ($group['rules'] ?? []) as $rule) {
				if (is_array($rule)) {
					$out[] = $rule;
				}
			}
		}

		return $out;
	}

	private function csGroups(mixed $rules): array
	{
		$rules = is_string($rules) ? json_decode($rules, true) : $rules;

		return is_array($rules) ? array_values(array_filter($rules, 'is_array')) : [];
	}

	// ------------------------------------------------------------------ catalog

	/** @return array<string, array> stored name => title, about, section, needs (components) */
	protected function csConditionCatalog(): array
	{
		if ($this->csCatalog !== null) {
			return $this->csCatalog;
		}
		$out = [];
		foreach (\NRFramework\Conditions\ConditionsHelper::getConditionsList('Code Snippets') as $section) {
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

		return $this->csCatalog = $out;
	}

	/** "Joomla/Menu", "joomla\menu" or "Menu" → the stored name. */
	protected function csConditionName(mixed $v, string $label): string
	{
		if (!is_string($v) || $v === '') {
			$this->csBad("$label needs a type, for example \"Joomla/Menu\" or \"URL\".");
		}
		$want  = strtolower(str_replace('/', '\\', trim($v)));
		$short = [];
		foreach (array_keys($this->csConditionCatalog()) as $name) {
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
		$this->csBad("$label: there is no condition type " . $this->csShow($v) . '. Types: ' . str_replace('\\', '/', implode(', ', array_keys($this->csConditionCatalog()))) . '.');
	}

	protected function csConditionInstalled(string $name): bool
	{
		$needs = $this->csConditionCatalog()[$name]['needs'] ?? [];
		foreach ($needs as $component) {
			if ((int) ($this->csExtensionRow('component', $component)['enabled'] ?? 0) === 1) {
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
	protected function csConditionForm(string $name): array
	{
		$file = JPATH_PLUGINS . '/system/nrframework/xml/conditions/' . strtolower(str_replace('\\', '/', $name)) . '.xml';
		$xml  = preg_match('/^[A-Za-z0-9\\\\]+\z/', $name) && is_file($file) ? simplexml_load_string((string) file_get_contents($file)) : false;
		if ($xml === false) {
			$this->csBad('The framework on this site has no form for the condition ' . $this->csShow($name) . '.');
		}
		$out = [];
		foreach ($xml->xpath('//field[not(ancestor::field)]') as $field) {
			$in  = $field->xpath('ancestor::fields[@name="params"]') ? 'params.' : '';
			$def = $this->csConditionField($field);
			if ($def !== null) {
				$out[$in . $field['name']] = $def;
			}
		}

		return $out;
	}

	private function csConditionField(\SimpleXMLElement $f): ?array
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
				return ['kind' => 'options', 'options' => $this->csFrontComponents()];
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

	/** The components the framework's own list offers: switched on, with pages of their own. */
	private function csFrontComponents(): array
	{
		$q   = $this->db->getQuery(true)->select($this->db->quoteName('element'))->from($this->db->quoteName('#__extensions'))
			->where($this->db->quoteName('type') . ' = ' . $this->db->quote('component'))->where($this->db->quoteName('enabled') . ' = 1')->order($this->db->quoteName('element'));
		$out = [];
		foreach ($this->db->setQuery($q)->loadColumn() ?: [] as $name) {
			$dir = JPATH_SITE . '/components/' . $name;
			if (preg_match('/^com_[a-z0-9_]+\z/', (string) $name) && (is_dir("$dir/views") || is_dir("$dir/View") || is_dir("$dir/view"))) {
				$out[] = $name;
			}
		}

		return $out;
	}

	// ------------------------------------------------------------------ writing

	protected function csGroupsSchema(string $types): array
	{
		return [
			'type'        => 'array',
			'items'       => ['type' => 'object'],
			'description' => 'Groups of rules; one matching group is enough. Each: {"match": "all" or "any", "rules": [{"type", "operator", "value", "params"}]}. ' . $types,
		];
	}

	/** The groups as sent → as Code Snippets stores them. Never returns a list without a working rule. */
	protected function csBuildGroups(mixed $groups, array $allowed): array
	{
		if (!is_array($groups) || $groups === [] || !array_is_list($groups)) {
			$this->csBad('groups must be a list with at least one group: [{"match": "all", "rules": […]}]. To run the snippet on every page use show all_pages.');
		}
		$out = [];
		$on  = 0;
		foreach ($groups as $i => $group) {
			$label = 'groups[' . $i . ']';
			if (!is_array($group) || !is_array($group['rules'] ?? null) || $group['rules'] === [] || !array_is_list($group['rules'])) {
				$this->csBad("$label needs rules, a list with at least one rule.");
			}
			$this->csKeys($group, ['match', 'enabled', 'rules'], $label);
			$enabled = !array_key_exists('enabled', $group) || $this->csBool($group['enabled'], "$label.enabled");
			$rules   = [];
			foreach ($group['rules'] as $j => $rule) {
				$built   = $this->csBuildRule($rule, "{$label}.rules[$j]", $allowed);
				$rules[] = $built;
				$on     += $enabled && $built['enabled'] === '1' ? 1 : 0;
			}
			$out[] = [
				'enabled'         => $enabled ? '1' : '0',
				'matching_method' => $this->csEnum($group['match'] ?? 'all', "$label.match", ['all', 'any']),
				'rules'           => $rules,
			];
		}
		if ($on === 0) {
			$this->csBad('Every rule or group is switched off, and Code Snippets would then run the snippet on every page. Leave at least one on, or use show all_pages.');
		}

		return $out;
	}

	private function csKeys(array $v, array $known, string $label): void
	{
		if (($unknown = array_diff(array_map('strval', array_keys($v)), $known)) !== []) {
			$this->csBad("$label cannot hold " . $this->csShow(implode(', ', $unknown)) . '. It takes: ' . implode(', ', $known) . '.');
		}
	}

	private function csBuildRule(mixed $rule, string $label, array $allowed): array
	{
		if (!is_array($rule)) {
			$this->csBad("$label must be an object with at least a type.");
		}
		$this->csKeys($rule, ['type', 'title', 'enabled', 'operator', 'value', 'params'], $label);
		$name = $this->csConditionName($rule['type'] ?? null, $label);
		if ($allowed !== [] && !in_array($name, $allowed, true)) {
			$this->csBad("$label: this tool sets the conditions of the free edition: " . str_replace('\\', '/', implode(', ', $allowed)) . '. ' . str_replace('\\', '/', $name) . ' needs Code Snippets Pro and is set with set_code_snippet_advanced_conditions of MCP for Code Snippets Pro.');
		}
		if (!$this->csConditionInstalled($name)) {
			$this->csBad("$label: " . str_replace('\\', '/', $name) . ' needs ' . implode(' or ', $this->csConditionCatalog()[$name]['needs']) . ', which is not installed and on.');
		}
		$form   = $this->csConditionForm($name);
		$params = $rule['params'] ?? [];
		if (!is_array($params) || ($params !== [] && array_is_list($params))) {
			$this->csBad("$label.params must be an object.");
		}
		$this->csKeys($params, array_values(array_map(static fn ($k) => substr($k, 7), array_filter(array_keys($form), static fn ($k) => str_starts_with($k, 'params.')))), "$label.params");
		foreach (['operator', 'value'] as $key) {
			if (array_key_exists($key, $rule) && !isset($form[$key]) && !($key === 'operator' && isset($form['params.operator']))) {
				$this->csBad("$label: " . str_replace('\\', '/', $name) . " takes no $key.");
			}
		}

		$out = ['name' => $name, 'enabled' => !array_key_exists('enabled', $rule) || $this->csBool($rule['enabled'], "$label.enabled") ? '1' : '0'];
		if (isset($form['operator'])) {
			$out['operator'] = $this->csOperator($rule['operator'] ?? null, $form['operator']['options'], "$label.operator");
		} elseif (isset($form['params.operator']) && array_key_exists('operator', $rule)) {
			// Same thing for the person asking, stored in another place.
			if (array_key_exists('operator', $params)) {
				$this->csBad("$label has the operator twice; send it once.");
			}
			$params['operator'] = $rule['operator'];
		}
		$operator = '';
		if (isset($form['params.operator'])) {
			$operator = $form['params.operator']['kind'] === 'operator'
				? $this->csOperator($params['operator'] ?? null, $form['params.operator']['options'], "$label.operator")
				: $this->csEnum($params['operator'] ?? $form['params.operator']['default'], "$label.params.operator", $form['params.operator']['options']);
			$out['params']['operator'] = $operator;
		}
		if (isset($form['value'])) {
			$optional = $name === 'Joomla\\Menu' && ($params['noitem'] ?? false) !== false
				|| str_starts_with($operator, 'within_');
			if (!array_key_exists('value', $rule) && $form['value']['kind'] !== 'fixed') {
				if (!$optional) {
					$this->csBad("$label needs a value: " . $this->csKindHint($form['value']) . '.');
				}
			} else {
				$out['value'] = $this->csRuleValue($form['value'], $rule['value'] ?? null, "$label.value");
			}
		}
		foreach ($form as $key => $def) {
			if ($key === 'params.operator' || !str_starts_with($key, 'params.')) {
				continue;
			}
			$key = substr($key, 7);
			if (array_key_exists($key, $params)) {
				$out['params'][$key] = $this->csRuleValue($def, $params[$key], "$label.params.$key");
			} elseif (in_array($def['kind'], ['option', 'bool'], true)) {
				$out['params'][$key] = $def['default'] ?? '0';
			} elseif ($def['kind'] === 'options') {
				$out['params'][$key] = [$def['default']];
			}
		}

		return $this->csCheckRule($out, $label, $operator);
	}

	private function csOperator(mixed $v, array $options, string $label): string
	{
		if ($v === null) {
			$this->csBad("$label is required: " . implode(', ', $options) . '.');
		}

		return $this->csEnum($v, $label, $options);
	}

	/** What one field alone cannot tell. */
	private function csCheckRule(array $rule, string $label, string $operator): array
	{
		$p = $rule['params'] ?? [];
		if ($rule['name'] === 'Date\\Date') {
			// Both ends are needed: Code Snippets's form has no empty end, it starts from the current time.
			if (empty($p['publish_up']) || empty($p['publish_down'])) {
				$this->csBad("$label needs params.publish_up and params.publish_down, the start and the end (YYYY-MM-DD HH:MM in the site's time zone). For no end give a date far away, such as 2099-12-31 23:59.");
			}
			if ($p['publish_down'] <= $p['publish_up']) {
				$this->csBad("$label ends before it starts.");
			}
		}
		if ($rule['name'] === 'Date\\Time' && (empty($p['publish_up']) || empty($p['publish_down']))) {
			$this->csBad("$label needs params.publish_up and params.publish_down, both as HH:MM.");
		}
		if ($rule['name'] === 'Date\\Time' && $p['publish_down'] <= $p['publish_up']) {
			$this->csBad("$label ends before it starts. For a time across midnight use two rules with match any: from the start to 23:59, and from 00:00 to the end.");
		}
		if ($operator === 'range') {
			if (!isset($p['value2'])) {
				$this->csBad("$label: with operator range, value is the lower end and params.value2 the upper end.");
			}
		}
		if (str_starts_with($operator, 'within_') && !isset($p['within_value'])) {
			$this->csBad("$label: $operator needs params.within_value, a number.");
		}
		if ($rule['name'] === 'Cookie' && !in_array($operator, ['exists', 'not_exists', 'empty', 'not_empty'], true) && ($p['content'] ?? '') === '') {
			$this->csBad("$label: operator $operator needs params.content, the text to compare with.");
		}
		if ($rule['name'] === 'URL' && ($p['regex'] ?? '0') === '1') {
			foreach ($rule['value'] as $v) {
				if (@preg_match('#' . str_replace('#', '\#', $v['value']) . '#siu', '') === false) {
					$this->csBad("$label.value: " . $this->csShow($v['value']) . ' is not a valid regular expression.');
				}
			}
		}
		if ($rule['name'] === 'IP') {
			foreach ($rule['value'] as $v) {
				if (!preg_match('/^\d{1,3}(-\d{1,3})?(\.\d{1,3}(-\d{1,3})?){0,3}\z/', $v['value'])) {
					$this->csBad("$label.value takes IPv4 addresses, starts of addresses or ranges, such as 192.0.2.5, 192.0.2 or 192.0.2.10-20; got " . $this->csShow($v['value']) . '.');
				}
			}
		}

		return $rule;
	}

	/** What a value looks like, for messages and for list_code_snippet_condition_types. */
	protected function csKindHint(array $def): string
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

	private function csRuleValue(array $def, mixed $v, string $label): mixed
	{
		switch ($def['kind']) {
			case 'option':
				return $this->csEnum(is_bool($v) ? (int) $v : $v, $label, $def['options']);
			case 'options':
				return array_map(fn ($x) => $this->csEnum($x, $label, $def['options']), $this->csValues($v, $label, $def));
			case 'bool':
				return $this->csBool($v, $label) ? '1' : '0';
			case 'fixed':
				return $def['default'];
			case 'number':
				if ((!is_int($v) && !is_float($v) && !(is_string($v) && is_numeric($v))) || (float) $v < $def['min'] || (float) $v > 1e12) {
					$this->csBad("$label must be a number of {$def['min']} or more; got " . $this->csShow($v) . '.');
				}

				return (string) $v;
			case 'text':
				$v = trim($this->csString($v, $label, 1000));
				if ($v === '') {
					$this->csBad("$label cannot be empty.");
				}

				return $v;
			case 'texts':
				return array_map(function ($x) use ($label) {
					$x = trim($this->csString($x, $label, 1000));
					if ($x === '') {
						$this->csBad("$label holds an empty text.");
					}

					return ['value' => $x];
				}, $this->csValues($v, $label, $def));
			case 'words':
				return array_map(function ($x) use ($label) {
					if (!is_string($x) || !preg_match('/^[A-Za-z0-9_.-]{1,60}\z/', $x)) {
						$this->csBad("$label holds " . $this->csShow($x) . '; it takes single words.');
					}

					return $x;
				}, $this->csValues($v, $label, $def));
			case 'users':
				return array_map(static fn ($id) => ['value' => (string) $id], $this->csExisting($this->csValues($v, $label, $def), $label, '#__users', 'user'));
			case 'ids':
				return array_map('strval', $this->csExisting($this->csValues($v, $label, $def), $label, $def['table'] ?? '', $def['what'] ?? ''));
			case 'menu':
				$types = $ids = [];
				foreach ($this->csValues($v, $label, $def) as $x) {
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
						$this->csBad("$label: there is no menu " . $this->csShow(substr($x, 5)) . '. Menus: ' . implode(', ', $menus) . '.');
					}
				}

				return [...$types, ...array_map('strval', $ids === [] ? [] : $this->csExisting($ids, $label, '#__menu', 'menu item'))];
			case 'language':
				$known = $this->db->setQuery($this->db->getQuery(true)->select($this->db->quoteName('lang_code'))->from($this->db->quoteName('#__languages')))->loadColumn() ?: [];

				return array_map(fn ($x) => $this->csEnum($x, $label, $known), $this->csValues($v, $label, $def));
			case 'products':
				return array_map(fn ($x) => $this->csProduct($x, $label), $this->csValues($v, $label, $def));
			case 'date':
				return $v === '' ? '' : $this->csDateIn($v, $label);
			case 'time':
				if (!is_string($v) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d\z/', $v)) {
					$this->csBad("$label must be a time as HH:MM; got " . $this->csShow($v) . '.');
				}

				return $v;
			case 'php':
				if (!$this->csActorIsSuper()) {
					throw new McpException(-32002, $this->csNothing() . "$label is PHP code that runs on the site. Only a Super User may set it.");
				}

				return $this->csPhp($v, $label);
		}
		throw new \LogicException('Unknown condition field ' . $def['kind']);
	}

	/** PHP code, as the framework runs it: inside a function, without <?php, and without some functions. */
	protected function csPhp(mixed $v, string $label): string
	{
		$v = (string) preg_replace('/^\s*<\?(php)?\s/i', '', $this->csString($v, $label));
		if (trim($v) === '') {
			$this->csBad("$label cannot be empty.");
		}
		try {
			token_get_all("<?php function check() {\n" . $v . "\n;return true;}", TOKEN_PARSE);
		} catch (\ParseError $e) {
			$this->csBad("$label is not valid PHP: " . $this->csShow($e->getMessage()) . ' on line ' . max(1, $e->getLine() - 1) . '.');
		}
		if (preg_match('/(?<!curl_)\b(fopen|popen|unlink|rmdir|dl|escapeshellarg|escapeshellcmd|exec|passthru|proc_close|proc_open|shell_exec|symlink|system|pcntl_exec|eval|create_function)\b(\s*\(|\s+[\'"])/i', $v, $m) || preg_match('/(`).*?`/s', $v, $m)) {
			$this->csBad("$label uses " . $this->csShow($m[1]) . '. Code Snippets does not run code with that in it, and says nothing about it.');
		}

		return $v;
	}

	private function csProduct(mixed $x, string $label): array
	{
		if (is_int($x) || is_string($x)) {
			$x = ['id' => $x];
		}
		if (!is_array($x)) {
			$this->csBad("$label holds " . $this->csShow($x) . '; it takes ' . $this->csKindHint(['kind' => 'products']) . '.');
		}
		$this->csKeys($x, ['id', 'operator', 'value', 'value2'], $label);
		$operator = $this->csEnum($x['operator'] ?? 'any', "$label operator", ['any', 'equal', 'less_than', 'less_than_or_equal_to', 'greater_than', 'greater_than_or_equal_to', 'range']);
		foreach (['value' => $operator !== 'any', 'value2' => $operator === 'range'] as $key => $needed) {
			if ($needed && !isset($x[$key])) {
				$this->csBad("$label: operator $operator needs $key, a quantity.");
			}
		}

		return ['value' => (string) $this->csInt($x['id'] ?? null, "$label id", 1), 'params' => [
			'operator' => $operator,
			'value'    => (string) $this->csInt($x['value'] ?? 1, "$label value", 1, 1000000),
			'value2'   => (string) $this->csInt($x['value2'] ?? 1, "$label value2", 1, 1000000),
		]];
	}

	private function csValues(mixed $v, string $label, array $def): array
	{
		if (!is_array($v) || $v === [] || !array_is_list($v) || count($v) > 500) {
			$this->csBad("$label must be " . $this->csKindHint($def) . '; got ' . $this->csShow($v) . '.');
		}

		return array_values(array_unique($v, SORT_REGULAR));
	}

	/** @return int[] */
	protected function csExisting(array $ids, string $label, string $table, string $what): array
	{
		$ids = array_map(fn ($id) => $this->csInt($id, "$label (each id)", 1), $ids);
		if ($table !== '') {
			$db   = $this->db;
			$q    = $db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName($table))->whereIn($db->quoteName('id'), $ids);
			$also = ['#__menu' => ['client_id', 0], '#__categories' => ['extension', 'com_content']][$table] ?? null;
			if ($also !== null) {
				$q->where($db->quoteName($also[0]) . ' = :also')->bind(':also', $also[1], is_int($also[1]) ? ParameterType::INTEGER : ParameterType::STRING);
			}
			$missing = array_diff($ids, array_map('intval', $db->setQuery($q)->loadColumn() ?: []));
			if ($missing !== []) {
				$this->csBad("$label: there is no $what with id " . implode(', ', $missing) . '.');
			}
		}

		return $ids;
	}

	// -------------------------------------------------------------------- dates

	private function csZone(): \DateTimeZone
	{
		return new \DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC') ?: 'UTC');
	}

	/** The site's local time → UTC, as Code Snippets stores it. */
	private function csDateIn(mixed $v, string $label): string
	{
		$d = is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?\z/', $v)
			? \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', match (strlen($v)) {
				10 => "$v 00:00:00",
				16 => "$v:00",
				default => $v,
			}, $this->csZone()) : false;
		$bad = $d === false ? [] : (\DateTimeImmutable::getLastErrors() ?: ['warning_count' => 0]);
		if ($d === false || $bad['warning_count'] > 0) {
			$this->csBad("$label must be a date as YYYY-MM-DD HH:MM; got " . $this->csShow($v) . '.');
		}

		return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
	}

	protected function csDateOut(mixed $v): string
	{
		if (!is_string($v) || $v === '' || str_starts_with($v, '0000')) {
			return '';
		}
		try {
			$d = new Date($v, 'UTC');
			$d->setTimezone($this->csZone());

			return $d->format('Y-m-d H:i', true);
		} catch (\Throwable) {
			return $v;
		}
	}

	// ------------------------------------------------------------------ reading

	/** Where the snippet runs, in the shape the tools take. */
	protected function csReadConditions(array $row, ?array $rows = null): array
	{
		$p    = $row['params'];
		$type = (string) ($p['display_conditions_type'] ?? '');
		if ($type === 'mirror') {
			$id     = (int) ($p['mirror_snippet'] ?? 0);
			$out    = ['show' => 'as_snippet', 'snippet_id' => $id];
			$source = $id > 0 ? (($rows ?? $this->csRows([$id]))[$id] ?? null) : null;
			$why    = match (true) {
				$source === null              => 'which does not exist on this site',
				(int) $source['state'] !== 1  => 'which is not published',
				default                       => null,
			};
			if ($why !== null) {
				$out['note'] = "It takes its display conditions from snippet $id, $why, so it counts as having none: every page.";
			}

			return $out;
		}
		if ($type === '') {
			return ['show' => 'all_pages'];
		}
		$out = ['show' => 'conditions', 'groups' => $this->csReadGroups($row['publishing_rules'])];
		if ($this->csWorkingRules($row['publishing_rules']) === 0) {
			$out['note'] = 'No rule is on, so Code Snippets runs this snippet on every page.';
		} elseif (!$this->csGeoReady() && array_filter($this->csRuleList($row['publishing_rules']), static fn ($r) => is_string($r['name'] ?? null) && str_starts_with(str_replace('/', '\\', $r['name']), 'Geo\\')) !== []) {
			$out['note'] = 'It has a condition on the place of the visitor, and there is no location database (plugin system/tgeoip, db/GeoLite2-City.mmdb) on this site, so the place of every visitor is unknown.';
		}

		return $out;
	}

	/** The Tassos GeoIP plugin and its location database; only its files count, not whether it is on. */
	protected function csGeoReady(): bool
	{
		return is_file(JPATH_PLUGINS . '/system/tgeoip/helper/tgeoip.php') && is_file(JPATH_PLUGINS . '/system/tgeoip/db/GeoLite2-City.mmdb');
	}

	/** Rules Code Snippets acts on: named, on, in a group that is on, with a value or settings. */
	protected function csWorkingRules(mixed $rules): int
	{
		$n = 0;
		foreach ($this->csGroups($rules) as $group) {
			foreach ((string) ($group['enabled'] ?? '1') === '1' ? (array) ($group['rules'] ?? []) : [] as $rule) {
				$n += is_array($rule) && is_string($rule['name'] ?? null) && $rule['name'] !== '' && (string) ($rule['enabled'] ?? '1') === '1' && (isset($rule['value']) || isset($rule['params'])) ? 1 : 0;
			}
		}

		return $n;
	}

	private function csReadGroups(mixed $rules): array
	{
		$catalog = $this->csConditionCatalog();
		$groups  = [];
		foreach ($this->csGroups($rules) as $group) {
			$g = ['match' => ($group['matching_method'] ?? 'all') === 'any' ? 'any' : 'all', 'rules' => []];
			if ((string) ($group['enabled'] ?? '1') !== '1') {
				$g['enabled'] = false;
			}
			foreach ((array) ($group['rules'] ?? []) as $rule) {
				if (!is_array($rule) || !is_string($rule['name'] ?? null) || $rule['name'] === '') {
					continue;
				}
				$r = $this->csReadRule($rule, $catalog);
				$g['rules'][] = $r;
			}
			$groups[] = $g;
		}

		return $groups;
	}

	private function csReadRule(array $rule, array $catalog): array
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
			$out['value'] = $this->csActorIsSuper() ? $code : ($code === '' ? 'not set' : 'set (PHP code, shown to Super Users only)');

			return $out;
		}
		try {
			$form = isset($catalog[$name]) ? $this->csConditionForm($name) : [];
		} catch (McpException) {
			$form = [];
		}
		if (isset($rule['value']) && ($form['value']['kind'] ?? '') !== 'fixed') {
			$out['value'] = $this->csReadRuleValue($form['value'] ?? [], $rule['value']);
		}
		$params = [];
		foreach ((array) ($rule['params'] ?? []) as $key => $v) {
			if ($v !== '' && $v !== null) {
				$params[$key] = $this->csReadRuleValue($form["params.$key"] ?? [], $v);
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

	private function csReadRuleValue(array $def, mixed $v): mixed
	{
		switch ($def['kind'] ?? '') {
			case 'bool':
				return (string) (is_scalar($v) ? $v : '') === '1';
			case 'date':
				return $this->csDateOut($v);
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

					return is_string($x) && preg_match('/^\d{1,18}\z/', $x) ? (int) $x : $x;
				}, is_array($v) ? $v : [$v]));
		}

		return is_array($v) && !array_is_list($v) && array_filter(array_keys($v), 'is_string') === [] ? array_values($v) : $v;
	}

	/**
	 * Rules that come from outside as a whole: known shape, and ids that are ids.
	 * They are stored as they are, so what this lets through has to be safe as it is.
	 */
	protected function csCheckRuleShape(mixed $rules, string $what): void
	{
		if ($rules === '' || $rules === null || $rules === []) {
			return;
		}
		$groups = is_string($rules) ? json_decode($rules, true) : $rules;
		if (!is_array($groups)) {
			$this->csBad("$what: its display conditions cannot be read.");
		}
		foreach ($groups as $group) {
			if (!is_array($group) || !is_array($group['rules'] ?? [])) {
				$this->csBad("$what: its display conditions cannot be read.");
			}
			foreach ($group['rules'] ?? [] as $rule) {
				$name = is_array($rule) ? ($rule['name'] ?? '') : null;
				if (!is_string($name) || !preg_match('/^[A-Za-z0-9\\\\]*\z/', $name)) {
					$this->csBad("$what holds a display condition with an unknown name " . $this->csShow($name) . '.');
				}
				if ($name === '') {
					continue;
				}
				$known = null;
				foreach (array_keys($this->csConditionCatalog()) as $one) {
					$known = strcasecmp($one, $name) === 0 ? $one : $known;
				}
				if ($known !== $name) {
					$this->csBad("$what holds the display condition " . $this->csShow($name) . ', which this version of Code Snippets does not have.');
				}
				$kind = $this->csConditionForm($name)['value']['kind'] ?? '';
				if (in_array($kind, ['ids', 'users'], true)) {
					foreach (is_array($rule['value'] ?? []) ? $rule['value'] ?? [] : [$rule['value']] as $id) {
						$id = is_array($id) ? ($id['value'] ?? '') : $id;
						if ($id !== '' && !preg_match('/^\d{1,18}\z/', (string) (is_scalar($id) ? $id : 'x'))) {
							$this->csBad("$what: the condition " . $this->csShow($name) . ' holds ' . $this->csShow($id) . ' where an id belongs.');
						}
					}
				}
			}
		}
	}
}
