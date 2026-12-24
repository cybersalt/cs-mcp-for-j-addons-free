<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\User\User;

/**
 * Creating and changing a field. Saved with Joomla's own field model, so other
 * plugins hear about it as they do from the Fields screen.
 */
trait AcfFieldFlowTrait
{
	/** Types whose default value is a plain value, as the form offers it. */
	protected static array $acfDefaults = [
		'acfcountry', 'acfcurrency', 'acfemail', 'acffacebook', 'acfgravatar', 'acfhtml5audio', 'acfiframe', 'acfprogressbar', 'acfqrcode',
		'acftelephone', 'acftimepicker', 'acftruefalse', 'acftwitter', 'acfvideo', 'acfwhatsappctc', 'acfphp',
	];

	/** What every custom field has, as opposed to what its type adds. */
	protected static array $acfGeneral = ['title', 'label', 'description', 'group_id', 'category_ids', 'access', 'state', 'required'];

	/** The arguments of a tool that creates or changes a field. */
	protected function acfFieldArguments(bool $create): array
	{
		return [
			'title'           => ['type' => 'string', 'description' => 'What the Fields screen calls it.'],
			'label'           => ['type' => 'string', 'description' => 'What visitors and editors read.' . ($create ? ' Default: the title.' : '')],
			'description'     => ['type' => 'string', 'description' => 'Help text for editors. Plain text.'],
			'group_id'        => ['type' => 'integer', 'description' => 'Field group, a tab on the edit screen (list_field_groups). 0 for none.'],
			'category_ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Only for items in these categories and below. ' . ($create ? 'Default: all.' : '[] for all.')],
			'access'          => ['type' => 'integer', 'description' => 'Viewing access level (list_access_levels).' . ($create ? ' Default 1, Public.' : '')],
			'state'           => ['type' => 'string', 'enum' => ['published', 'unpublished'], 'description' => 'Needs the permission to change the state of fields.' . ($create ? ' Default published, for accounts that have it.' : '')],
			'required'        => ['type' => 'boolean'],
			'options'         => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Options of the field type, by the names ' . ($this->acfNeedsPro() ? 'list_acf_pro_field_types' : 'list_acf_field_types') . ' gives, for example {"provider": "Vimeo", "width": "640px"}. An option for screen sizes takes one value, or {"desktop", "tablet", "mobile"}. ' . ($create ? 'What is left out starts as in Joomla\'s form.' : 'What is left out stays as it is.')],
			'default_value'   => ['description' => 'Value for items without their own, in the format of set_acf_value. Joomla shows it on every item that has no value. "" for none.'],
			'custom_css'      => ['type' => 'string', 'description' => 'CSS that is added to pages showing this field. Needs an account whose text filters allow raw HTML. "" removes it.'],
			'layout_override' => ['type' => 'string', 'description' => 'For the types ' . implode(', ', array_keys(self::$acfWidgets)) . ' and acfvideo: name of a layout file in the site template (html/tassos/widgets), or "default".'],
			'confirm'         => $this->acfConfirmSchema($create ? 'what an option such as the PayPal account opens up' : 'what the change opens up or takes away'),
		];
	}

	protected function acfCreateField(array $a, User $actor): ToolResult
	{
		$type = $this->acfType($a['type']);
		$this->acfRequireUsableType($type);
		$context   = $this->acfContext($a['context'] ?? 'com_content.article');
		$component = explode('.', $context)[0];
		foreach (['core.manage', 'core.create'] as $action) {
			if (!$actor->authorise($action, $component)) {
				$this->acfRefuse($action, $component);
			}
		}
		if ($type === 'acfphp') {
			$this->acfRequireSuperUser($actor, 'A PHP field runs the code that editors type into it.');
		}
		$mayState = $actor->authorise('core.edit.state', $component);
		$state    = isset($a['state']) ? $this->acfEnum($a['state'], 'state', ['published', 'unpublished']) : ($mayState ? 'published' : 'unpublished');
		if ($state === 'published' && !$mayState) {
			$this->acfRefuse('core.edit.state', $component, 'Without it a new field can only be unpublished.');
		}

		$title = $this->acfTitleIn($a['title']);
		$name  = $this->acfFreeName($context, isset($a['name']) ? $this->acfPlain($a['name'], 'name') : '', $title);
		$group = isset($a['group_id']) ? $this->acfInt($a['group_id'], 'group_id') : 0;
		$level = $group > 0 ? $this->acfRequireGroup($actor, $group, $context) : null;
		$subform = isset($a['only_in_subform']) && $this->acfBool($a['only_in_subform'], 'only_in_subform');
		$cats    = $subform ? [-1] : (isset($a['category_ids']) && $a['category_ids'] !== [] ? $this->acfCategoryIds($a['category_ids'], $component) : []);

		$field = [
			'id' => 0, 'type' => $type, 'context' => $context, 'component' => $component, 'fieldparams' => $this->acfDefaults($type), 'params' => $this->acfDisplayDefaults(),
			'default_value' => '', 'title' => $title, 'access' => isset($a['access']) ? $this->acfAccessLevel($a['access'], $actor) : 1, 'group_id' => $group, 'group_access' => $level['access'] ?? null, 'group_state' => $level['state'] ?? null,
		];
		$label       = isset($a['label']) && $a['label'] !== '' ? $this->acfLabel($a['label'], 'label') : $title;
		$description = isset($a['description']) ? $this->acfLines($a['description'], 'description') : '';
		$required    = isset($a['required']) && $this->acfBool($a['required'], 'required') ? 1 : 0;
		$empty       = $field;
		$field       = $this->acfChangeField($field, $a);
		$this->acfWarnBeforeSave($empty, $field, $a);

		$id = $this->acfSaveField([
			'id' => 0, 'title' => $title, 'name' => $name, 'label' => $label, 'type' => $type, 'context' => $context,
			'description' => $description, 'note' => '', 'state' => $state === 'published' ? 1 : 0, 'required' => $required, 'group_id' => $group,
			'access' => $field['access'], 'language' => '*', 'only_use_in_subform' => $subform ? 1 : 0,
			'default_value' => $field['default_value'], 'fieldparams' => $field['fieldparams'], 'params' => $field['params'], 'assigned_cat_ids' => $cats,
		], $context);

		return ToolResult::json(['ok' => true, 'created' => $this->acfFieldShort($this->acfFieldRow($id))] + $this->acfAfterSave($id, $field, array_diff_key($a, array_flip(self::$acfGeneral))));
	}

	protected function acfTitleIn(mixed $v): string
	{
		$title = $this->acfLabel($v, 'title');
		if ($title === '') {
			$this->acfBad('title cannot be empty.');
		}

		return $title;
	}

	protected function acfUpdateField(array $a, User $actor): ToolResult
	{
		$field = $this->acfRequireField($actor, $a['field_id'], false);
		$type  = (string) $field['type'];
		$acf   = str_starts_with($type, 'acf');
		$sent  = array_keys(array_diff_key($a, ['field_id' => 1, 'confirm' => 1]));
		$own   = array_diff($sent, self::$acfGeneral);
		if (!$acf && $this->acfRuleList($field['params']['rules'] ?? []) === []) {
			$this->acfRequireField($actor, $a['field_id']);
		}
		if (!$acf && $own !== []) {
			$this->acfBad('Field ' . $field['id'] . " is a $type field, not one of Advanced Custom Fields. It has publishing rules, so its " . implode(', ', self::$acfGeneral) . ' can be changed here, but not ' . implode(', ', $own) . '. The Fields screen in the administrator has its other settings.');
		}
		if ($sent === []) {
			$this->acfBad('Say what to change: ' . implode(', ', array_diff(array_keys($this->acfFieldArguments(false)), ['confirm'])) . '.');
		}
		if ($sent !== ['state']) {
			$this->acfRequireFieldEdit($actor, $field);
		}
		if (isset($a['state']) && !$actor->authorise('core.edit.state', $field['component'] . '.field.' . $field['id'])) {
			$this->acfRefuse('core.edit.state', 'the custom field ' . $field['id']);
		}
		$this->acfRequireNotCheckedOut($actor, $field);
		if ($own !== []) {
			$this->acfRequireUsableType($type);
		}
		if ($type === 'acfphp') {
			$this->acfRequireSuperUser($actor, 'This is a PHP field.');
		}
		$new = $this->acfChangeField($this->acfChangeGeneral($field, $a, $actor), $a);
		if ($new === $field) {
			$this->acfAskAll($a);

			return ToolResult::json(['ok' => true, 'changed' => false, 'note' => 'Everything already was as asked; nothing was saved.', 'field' => $this->acfFieldShort($field)]);
		}
		$this->acfWarnBeforeSave($field, $new, $a);
		$this->acfResaveField($new);

		return ToolResult::json(['ok' => true, 'changed' => true, 'field' => $this->acfFieldShort($this->acfFieldRow($field['id']))] + $this->acfAfterSave($field['id'], $new, $a));
	}

	/** Title, label, group and the like: what the Fields screen has for every field. */
	protected function acfChangeGeneral(array $field, array $a, User $actor): array
	{
		if (isset($a['title'])) {
			$field['title'] = $this->acfTitleIn($a['title']);
		}
		if (isset($a['label'])) {
			$field['label'] = $this->acfLabel($a['label'], 'label') ?: (string) $field['title'];
		}
		if (isset($a['description'])) {
			$field['description'] = $this->acfLines($a['description'], 'description');
		}
		if (isset($a['group_id']) && ($id = $this->acfInt($a['group_id'], 'group_id')) !== $field['group_id']) {
			$group                 = $id > 0 ? $this->acfRequireGroup($actor, $id, (string) $field['context']) : null;
			$field['group_access'] = $group['access'] ?? null;
			$field['group_state']  = $group['state'] ?? null;
			$field['group_id']     = $id;
		}
		if (isset($a['access']) && $a['access'] !== $field['access']) {
			$field['access'] = $this->acfAccessLevel($a['access'], $actor);
		}
		if (isset($a['state'])) {
			$field['state'] = $this->acfEnum($a['state'], 'state', ['published', 'unpublished']) === 'published' ? 1 : 0;
		}
		if (isset($a['required'])) {
			$field['required'] = $this->acfBool($a['required'], 'required') ? 1 : 0;
		}
		if (isset($a['category_ids'])) {
			if ($field['only_use_in_subform'] === 1) {
				$this->acfBad('category_ids: this field is only for use inside a subform, so it has no categories.');
			}
			$had    = $this->acfFieldCategories($field['id']);
			$hidden = array_values(array_diff($this->acfCategoriesFor((string) $field['component'], $had, false), $this->acfCategoriesFor((string) $field['component'], $had)));
			$ids    = $a['category_ids'] === [] ? [] : $this->acfCategoryIds($a['category_ids'], (string) $field['component']);
			if ($hidden !== [] && $ids === []) {
				$this->acfBad('category_ids: the field is also for a category that the account this AI app acts for may not see, so it cannot open the field to all of them.');
			}
			$ids = array_values(array_unique([...$ids, ...$hidden]));
			if (array_diff($ids, $had) !== [] || array_diff($had, $ids) !== []) {
				$field['assigned_cat_ids'] = $ids;
			}
		}

		return $field;
	}

	/** Puts the arguments into the field; checks all of them before anything is saved. */
	protected function acfChangeField(array $field, array $a): array
	{
		$type = (string) $field['type'];

		$this->acfShownTo = $this->acfLevelsOf($field);
		if (array_key_exists('options', $a)) {
			$field['fieldparams'] = $this->acfApplyOptions($type, $field['fieldparams'], $a['options']);
		}
		if (array_key_exists('custom_css', $a)) {
			$css = $this->acfCode($a['custom_css'], 'custom_css', true);
			if (stripos($css . "\n" . $this->acfAllowedOut($css), '</style') !== false) {
				$this->acfBad('custom_css is CSS only; it cannot hold </style>.');
			}
			$field['params']['acf_custom_css'] = $css;
		}
		if (array_key_exists('layout_override', $a)) {
			$allowed = $this->acfLayouts($type, $field['fieldparams']);
			if ($allowed === null) {
				$this->acfBad("layout_override: fields of the type $type have no layout that can be overridden.");
			}
			$field['params']['acf_layout_override'] = $this->acfEnum($a['layout_override'], 'layout_override', ['default', ...$allowed], $allowed === [] ? 'The site template has no override for it.' : '');
		}
		if (array_key_exists('default_value', $a)) {
			$field['default_value'] = $this->acfDefaultIn($field, $a['default_value']);
		}

		return $field;
	}

	protected function acfDefaultIn(array $field, mixed $v): string
	{
		if ($v === '') {
			return '';
		}
		$type = (string) $field['type'];
		if (!in_array($type, self::$acfDefaults, true)) {
			$this->acfBad("default_value: fields of the type $type have no default value. Give the items their own value.");
		}
		$native = $this->acfValueIn($field, $v, 'default_value');
		if (is_array($native)) {
			if (count($native) !== 1 || !is_string(reset($native))) {
				$this->acfBad('default_value must be one value.');
			}
			$native = reset($native);
		}

		return $native;
	}

	/** @return string[]|null override names; null when the type has none */
	protected function acfLayouts(string $type, array $options): ?array
	{
		$widget = self::$acfWidgets[$type] ?? null;
		if ($type === 'acfvideo' || $type === 'acfmap') {
			$widget = (string) ($options['provider'] ?? '');
			$widget = in_array($widget, ['YouTube', 'Vimeo', 'Dailymotion', 'FacebookVideo'], true) ? 'video' : $widget;
		} elseif ($type === 'acfgallery' && ($options['provider'] ?? '') === 'slideshow') {
			$widget = 'Slideshow';
		}
		if ($widget === null || !preg_match('/^\w+$/D', $widget)) {
			return null;
		}
		$db       = $this->db;
		$template = (string) $db->setQuery($db->getQuery(true)->select($db->quoteName('template'))->from($db->quoteName('#__template_styles'))
			->where($db->quoteName('client_id') . ' = 0')->where($db->quoteName('home') . " = '1'"))->loadResult();
		$names    = [];
		foreach (glob(JPATH_ROOT . '/templates/' . basename($template) . '/html/tassos/widgets/' . strtolower($widget) . '/*.php') ?: [] as $file) {
			$names[] = basename($file, '.php');
		}

		return $names;
	}

	/** The Options tab of a new field, as the form leaves it. */
	protected function acfDisplayDefaults(): array
	{
		return [
			'hint' => '', 'class' => '', 'label_class' => '', 'show_on' => '', 'showon' => '', 'render_class' => '', 'value_render_class' => '', 'showlabel' => '1', 'label_render_class' => '',
			'display' => '2', 'prefix' => '', 'suffix' => '', 'layout' => '', 'display_readonly' => '2', 'searchindex' => '0', 'acf_custom_css' => '',
		];
	}

	// ----------------------------------------------------- checks for a new field

	protected function acfFreeName(string $context, string $asked, string $title): string
	{
		$name = ApplicationHelper::stringURLSafe($asked !== '' ? $asked : $title);
		$name = trim(str_replace('-', '', $name)) === '' ? 'field-' . strtolower(bin2hex(random_bytes(3))) : $name;
		if ($asked !== '' && $name !== $asked) {
			$this->acfBad('name must be lower case letters, digits and hyphens, such as ' . $this->acfShow($name) . '; got ' . $this->acfShow($asked) . '.');
		}
		$db    = $this->db;
		$taken = $db->setQuery($db->getQuery(true)->select($db->quoteName('name'))->from($db->quoteName('#__fields')))->loadColumn() ?: [];
		if (!in_array($name, $taken, true)) {
			return $name;
		}
		if ($asked !== '') {
			$this->acfBad('There already is a custom field named ' . $this->acfShow($name) . '. Names are used once per site.');
		}
		for ($n = 2; in_array("$name-$n", $taken, true); $n++) {
		}

		return "$name-$n";
	}

	/** @return array{access: int, state: int} */
	protected function acfRequireGroup(User $actor, int $id, string $context): array
	{
		$db  = $this->db;
		$row = $db->setQuery($db->getQuery(true)->select($db->quoteName(['id', 'context', 'access', 'state']))->from($db->quoteName('#__fields_groups'))
			->where($db->quoteName('id') . ' = ' . $id))->loadAssoc();
		$see = is_array($row) && ($this->acfIsSuperUser($actor) || in_array((int) $row['access'], array_map('intval', $actor->getAuthorisedViewLevels()), true));
		if (!$see || $row['context'] !== $context) {
			$this->acfBad("group_id: there is no field group with id $id for $context. list_field_groups lists them.");
		}

		return ['access' => (int) $row['access'], 'state' => (int) $row['state']];
	}

	protected function acfCategoryIds(mixed $v, string $component): array
	{
		$ids     = $this->acfIds($v, 'category_ids');
		$found   = $this->acfCategoriesFor($component, $ids);
		$missing = array_diff($ids, $found);
		if ($missing !== []) {
			$this->acfBad("category_ids: $component has no category with id " . implode(', ', $missing) . ' that the account this AI app acts for may see.');
		}

		return $ids;
	}

	/** @return int[] those of the ids that are categories of the component; with $mine only those on a level this account has */
	protected function acfCategoriesFor(string $component, array $ids, bool $mine = true): array
	{
		if ($ids === []) {
			return [];
		}
		$db = $this->db;
		$q  = $db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__categories'))
			->whereIn($db->quoteName('id'), $ids)->where($db->quoteName('extension') . ' = ' . $db->quote($component));
		if ($mine) {
			$this->acfOnlyMyLevels($q, 'access');
		}

		return array_map('intval', $db->setQuery($q)->loadColumn() ?: []);
	}

	/** Leaves out what is on an access level the account does not have; Super Users see all. */
	protected function acfOnlyMyLevels(\Joomla\Database\DatabaseQuery $q, string $column): void
	{
		if (!$this->acfActorIsSuper()) {
			$q->whereIn($this->db->quoteName($column), array_map('intval', $this->acfActor->getAuthorisedViewLevels()) ?: [0]);
		}
	}

	protected function acfAccessLevel(mixed $v, User $actor): int
	{
		$id     = $this->acfInt($v, 'access', 1);
		$db     = $this->db;
		$exists = (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__viewlevels'))->where($db->quoteName('id') . ' = ' . $id))->loadResult() > 0;
		if (!$exists || (!$this->acfIsSuperUser($actor) && !in_array($id, array_map('intval', $actor->getAuthorisedViewLevels()), true))) {
			$this->acfBad("access: there is no viewing access level with id $id that the account this AI app acts for has. list_access_levels lists them.");
		}

		return $id;
	}

	// -------------------------------------------------------------------- saving

	/** Saves a stored field again with changed options; everything else is handed back as it is. */
	protected function acfResaveField(array $field): void
	{
		$this->acfSaveField([
			'id' => $field['id'], 'title' => $field['title'], 'name' => $field['name'], 'label' => $field['label'], 'type' => $field['type'], 'context' => $field['context'],
			'description' => (string) $field['description'], 'note' => (string) $field['note'], 'state' => $field['state'], 'required' => $field['required'], 'group_id' => $field['group_id'],
			'access' => $field['access'], 'language' => $field['language'], 'only_use_in_subform' => $field['only_use_in_subform'], 'default_value' => (string) $field['default_value'],
			'fieldparams' => $field['fieldparams'], 'params' => $field['params'], 'assigned_cat_ids' => $field['assigned_cat_ids'] ?? $this->acfFieldCategories($field['id']),
		], (string) $field['context']);
	}

	protected function acfSaveField(array $data, string $context): int
	{
		if (isset($data['params']['rules'])) {
			$data['params']['rules'] = $this->acfRulesForSave($data['params']['rules']);
		}
		$model = $this->getModel('com_fields', 'Field');
		$model->setState($model->getName() . '.context', $context);
		$result = $this->acfQuiet(fn () => $this->saveAdminModel($model, $data));
		if (($result['id'] ?? 0) <= 0 || (!$result['ok'] && $data['id'] > 0 && $result['error'] !== '')) {
			throw new \Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException(-32603, 'Joomla did not save the field: ' . (trim(strip_tags((string) ($result['error'] ?? ''))) ?: 'no reason given') . '.');
		}
		$this->acfCleanCache('com_fields', 'com_content', 'com_contact', 'com_users', 'com_modules');

		return (int) $result['id'];
	}

	/** What is stored now, compared with what was meant, and what to know about it. */
	protected function acfAfterSave(int $id, array $meant, array $a): array
	{
		$now   = $this->acfFieldRow($id);
		$type  = (string) $now['type'];
		$wrong = [];
		$json  = static fn ($v): string => (string) json_encode($v);
		foreach (array_keys((array) ($a['options'] ?? [])) as $name) {
			$path = $this->acfOptions($type)[$name]['path'];
			if ($json($this->acfGet($now['fieldparams'], $path)) !== $json($this->acfGet($meant['fieldparams'], $path))) {
				$wrong[] = "options.$name";
			}
		}
		foreach (['custom_css' => 'acf_custom_css', 'layout_override' => 'acf_layout_override'] as $arg => $key) {
			if (array_key_exists($arg, $a) && (string) ($now['params'][$key] ?? '') !== (string) $meant['params'][$key]) {
				$wrong[] = $arg;
			}
		}
		foreach (array_intersect(['title', 'label', 'description', 'group_id', 'access', 'state', 'required'], array_keys($a)) as $arg) {
			if ((string) $now[$arg] !== (string) $meant[$arg]) {
				$wrong[] = $arg;
			}
		}
		if (isset($meant['assigned_cat_ids'])) {
			$cats = $this->acfFieldCategories($id);
			if (array_diff($cats, $meant['assigned_cat_ids']) !== [] || array_diff($meant['assigned_cat_ids'], $cats) !== []) {
				$wrong[] = 'category_ids';
			}
		}
		if (array_key_exists('default_value', $a) && (string) $now['default_value'] !== $meant['default_value']) {
			$wrong[] = 'default_value';
		}
		$out = !str_starts_with($type, 'acf') ? [] : ['options' => array_intersect_key($this->acfOptionsOut($type, $now['fieldparams']), (array) ($a['options'] ?? [])) ?: new \stdClass()];
		$now_is = ['label' => (string) $now['label'], 'description' => (string) $now['description'], 'access' => $now['access'], 'required' => $now['required'] === 1, 'category_ids' => $this->acfFieldCategories($id) ?: 'all'];
		$out   += array_intersect_key($now_is, $a);
		if ($json($now['params']['rules'] ?? null) !== $json($meant['params']['rules'] ?? null)) {
			$wrong[] = 'publishing rules';
		}
		if ($wrong !== []) {
			$out['not_saved_as_sent'] = $wrong;
		}
		$notes = $this->acfFieldNotes($now, $a);
		if (isset($a['title']) && !isset($a['label']) && $now['label'] !== $now['title']) {
			$notes[] = 'The label, which visitors read, is still ' . $this->acfShow($now['label']) . '.';
		}

		return $notes === [] ? $out : $out + ['notes' => $notes];
	}

	/** @return string[] things about a field its owner should know */
	protected function acfFieldNotes(array $field, array $a = []): array
	{
		$p     = $field['fieldparams'];
		$type  = (string) $field['type'];
		$notes = [];
		$set   = static fn (string $name): bool => ($p[$name] ?? '') !== '' && ($p[$name] ?? '0') !== '0';
		if ($type === 'acfmap' && in_array($p['provider'] ?? '', ['GoogleMap', 'BingMap'], true)) {
			if (!$this->acfMaySeeOptions()) {
				$notes[] = 'The map provider ' . $p['provider'] . ' needs a key. Whether one is set was not checked: only an account that may edit plugins can see that.';
			} elseif ($this->acfMapKey((string) $p['provider']) === '') {
				$notes[] = 'The map provider ' . $p['provider'] . ' needs a key, and none is set (set_acf_options).';
			}
		}
		if ($type === 'acfpaypal' && (string) ($p['paypal_account'] ?? '') === '') {
			$notes[] = 'No PayPal account is set, so payments cannot reach anyone.';
		}
		if ($type === 'acfpaypal' && $set('sandbox_mode')) {
			$notes[] = 'The PayPal button is in test mode: no real payment is made.';
		}
		if ($type === 'acfqrcode') {
			$notes[] = 'The QR code picture comes from api.qrserver.com: visitors\' browsers send the content of the code there.';
		}
		if ($type === 'acfupload' && $set('allow_unsafe')) {
			$notes[] = 'Uploaded files are not checked for dangerous content (allow_unsafe).';
		}
		if (array_key_exists('default_value', $a) && $a['default_value'] !== '') {
			$notes[] = 'The default value now shows on every item this field applies to that has no value of its own.';
		}
		if (array_key_exists('generate_faq', (array) ($a['options'] ?? []))) {
			$notes[] = 'generate_faq only has an effect with Google Structured Data Pro installed.';
		}

		return $notes;
	}

	/** The plugin options are for accounts that may open them. */
	protected function acfMaySeeOptions(): bool
	{
		return $this->acfActor !== null && $this->acfActor->authorise('core.manage', 'com_plugins') && $this->acfActor->authorise('core.edit', 'com_plugins');
	}

	/** What needs a yes first, for a new field and a changed one: who gets the money, uploads without a check, and who sees what is filled in. */
	protected function acfWarnBeforeSave(array $old, array $new, array $a): void
	{
		$o = static fn (string $key): string => (string) ($old['fieldparams'][$key] ?? '');
		$n = static fn (string $key): string => (string) ($new['fieldparams'][$key] ?? '');
		$items  = $old['id'] > 0 ? $this->acfFilledCount($old['id']) : 0;
		$filled = $items > 0 || (string) $old['default_value'] !== '';
		$on     = $items > 0 ? ' It is filled in on ' . $this->acfCount($items, 'item') . '.' : '';
		if ($new['type'] === 'acfpaypal') {
			$from = $o('paypal_account');
			$to   = $n('paypal_account');
			if ($from !== $to) {
				$this->acfAsk($to === '' ? 'Without a PayPal account the payments of this field reach nobody. Now they go to ' . $this->acfShow($from) . '.' . $on
					: 'Payments of this field will go to the PayPal account ' . $this->acfShow($to) . ($from !== '' ? ' instead of ' . $this->acfShow($from) : '') . '.' . $on);
			}
			if ($o('sandbox_mode') === '1' && $n('sandbox_mode') !== '1' && $to !== '') {
				$this->acfAsk('This switches test mode off: the button then takes real payments, for ' . $this->acfShow($to) . '.');
			}
		}
		if ($new['type'] === 'acfupload' && $n('allow_unsafe') === '1' && $o('allow_unsafe') !== '1') {
			$this->acfAsk('allow_unsafe takes away the check for dangerous files: whoever may fill in this field can then upload files with code in them.');
		}
		if ($filled && $this->acfIsShown($new)) {
			$this->acfAskWhoSees($old, $new, $items > 0 ? 'what is filled in on ' . $this->acfCount($items, 'item') : 'its default value');
		}
		$this->acfAskAll($a);
	}

	/** Compares where a field shows before and after a change: its state and access, those of its group, its categories and its publishing rules. */
	private function acfAskWhoSees(array $old, array $new, string $what): void
	{
		if (!$this->acfIsShown($old)) {
			$this->acfAsk($old['state'] !== 1 ? "Publishing the field shows $what." : "The field group the field is in now is not published, so nobody sees it. The change shows $what.");

			return;
		}
		$from = $this->acfLevelsOf($old);
		$to   = $this->acfLevelsOf($new);
		if ($this->acfOpensUp($from, $to)) {
			$more = array_diff_key($this->acfAudience($to), $this->acfAudience($from));
			$this->acfAsk(($more !== [] ? 'The user groups ' . $this->acfNames($more) : 'More people, those in several user groups,') . " will see the field too, with $what.");
		}
		$had  = $this->acfFieldCategories($old['id']);
		$cats = $new['assigned_cat_ids'] ?? $had;
		if ($cats !== $had) {
			$had  = $this->acfCategorySpan($had);
			$cats = $this->acfCategorySpan($cats);
			if ($had !== null && ($cats === null || array_diff($cats, $had) !== [])) {
				$this->acfAsk("The field will show in more categories than now, with $what.");
			}
		}
		$rules = static fn (array $field): string => (string) json_encode($field['params']['rules'] ?? []);
		if ($this->acfRuleList($old['params']['rules'] ?? []) !== [] && $rules($old) !== $rules($new)) {
			$this->acfAsk(ucfirst($what) . ' can then show to people, on pages or at times where the rules hide it now.');
		}
	}
}
