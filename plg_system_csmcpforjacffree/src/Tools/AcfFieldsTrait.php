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
use Joomla\CMS\Factory;
use Joomla\CMS\Fields\FieldsServiceInterface;
use Joomla\CMS\User\User;

/**
 * The fields themselves: who may see and change one, as Joomla's Fields screen has it.
 *
 * Seeing a field needs the administrator access of its component and the view level
 * of the field and its group. A field someone may not see gets the same answer as one
 * that does not exist.
 */
trait AcfFieldsTrait
{
	protected static array $acfStates = [1 => 'published', 0 => 'unpublished', 2 => 'archived', -2 => 'trashed'];

	/** Types with a layout that can be overridden in the site template. */
	protected static array $acfWidgets = ['acfaddress' => 'MapAddress', 'acfcountdown' => 'Countdown', 'acffaq' => 'FAQ', 'acfgallery' => 'Gallery', 'acfmap' => 'OpenStreetMap'];

	protected function acfFieldQuery(): \Joomla\Database\DatabaseQuery
	{
		$db = $this->db;

		return $db->getQuery(true)
			->select('f.*')
			->select($db->quoteName(['g.title', 'g.state', 'g.access'], ['group_title', 'group_state', 'group_access']))
			->from($db->quoteName('#__fields', 'f'))
			->join('LEFT', $db->quoteName('#__fields_groups', 'g') . ' ON ' . $db->quoteName('g.id') . ' = ' . $db->quoteName('f.group_id'));
	}

	protected function acfFieldDecode(array $row): array
	{
		foreach (['id', 'state', 'access', 'group_id', 'created_user_id', 'required', 'only_use_in_subform', 'checked_out', 'ordering'] as $key) {
			$row[$key] = (int) ($row[$key] ?? 0);
		}
		foreach (['params', 'fieldparams'] as $key) {
			$row[$key] = json_decode((string) $row[$key], true);
			$row[$key] = is_array($row[$key]) ? $row[$key] : [];
		}
		$row['component'] = explode('.', (string) $row['context'])[0];

		return $row;
	}

	protected function acfFieldRow(int $id): ?array
	{
		$row = $this->db->setQuery($this->acfFieldQuery()->where($this->db->quoteName('f.id') . ' = ' . $id))->loadAssoc();

		return is_array($row) ? $this->acfFieldDecode($row) : null;
	}

	/** @param string[] $types @return array[] the fields this account may see, by context and order */
	protected function acfFieldRows(User $actor, array $types = [], string $context = ''): array
	{
		$db = $this->db;
		$q  = $this->acfFieldQuery()->order($db->quoteName(['f.context', 'f.ordering', 'f.id']));
		if ($types !== []) {
			$q->whereIn($db->quoteName('f.type'), $types, \Joomla\Database\ParameterType::STRING);
		} else {
			$q->where($db->quoteName('f.type') . ' LIKE ' . $db->quote('acf%'));
		}
		if ($context !== '') {
			$q->where($db->quoteName('f.context') . ' = ' . $db->quote($context));
		}

		return array_values(array_filter(
			array_map(fn ($row) => $this->acfFieldDecode($row), $db->setQuery($q)->loadAssocList() ?: []),
			fn ($field) => $this->acfMaySeeField($actor, $field)
		));
	}

	protected function acfMaySeeField(User $actor, array $field): bool
	{
		return $actor->authorise('core.manage', $field['component']) && $this->acfFieldLevel($actor, $field);
	}

	/** View level of the field and its group; Super Users see all. */
	protected function acfFieldLevel(User $actor, array $field): bool
	{
		if ($this->acfIsSuperUser($actor)) {
			return true;
		}
		$levels = array_map('intval', $actor->getAuthorisedViewLevels());

		return in_array($field['access'], $levels, true)
			&& ($field['group_id'] === 0 || $field['group_access'] === null || in_array((int) $field['group_access'], $levels, true));
	}

	/** The levels somebody needs to see the field. @return int[] */
	protected function acfLevelsOf(array $field): array
	{
		return array_values(array_filter([(int) $field['access'], $field['group_id'] > 0 ? (int) $field['group_access'] : 0]));
	}

	/** Who has all of these access levels. @return array<int, string> user groups, id => title */
	protected function acfAudience(array $levels): array
	{
		$out = null;
		foreach ($levels as $level) {
			$out = $out === null ? $this->acfLevelGroups($level) : array_intersect_key($out, $this->acfLevelGroups($level));
		}

		return $out ?? $this->acfLevelGroups(0);
	}

	/** Can somebody see it with the new levels who cannot with the old ones? Also somebody who is in several user groups. */
	protected function acfOpensUp(array $old, array $new): bool
	{
		foreach ($old as $level) {
			$has = $this->acfLevelGroups($level);
			if (array_filter($new, fn ($one) => array_diff_key($this->acfLevelGroups($one), $has) === []) === []) {
				return true;
			}
		}

		return false;
	}

	/** @return array<int, string> the user groups that have an access level, id => title; 0 for all groups */
	private function acfLevelGroups(int $level): array
	{
		static $groups = null, $rules = null;
		$db = $this->db;
		if ($groups === null) {
			$groups = $db->setQuery($db->getQuery(true)->select($db->quoteName(['id', 'parent_id', 'title']))->from($db->quoteName('#__usergroups'))->order($db->quoteName('lft')))->loadAssocList('id') ?: [];
			$rules  = $db->setQuery($db->getQuery(true)->select($db->quoteName(['id', 'rules']))->from($db->quoteName('#__viewlevels')))->loadAssocList('id', 'rules') ?: [];
		}
		$out = [];
		foreach ($groups as $id => $group) {
			$line = [];
			for ($at = (int) $id; $at > 0 && !in_array($at, $line, true); $at = (int) ($groups[$at]['parent_id'] ?? 0)) {
				$line[] = $at;
			}
			if ($level === 0 || array_intersect($line, array_map('intval', (array) json_decode((string) ($rules[$level] ?? ''), true))) !== []) {
				$out[(int) $id] = (string) $group['title'];
			}
		}

		return $out;
	}

	protected function acfLevelTitle(int $id): string
	{
		return (string) $this->db->setQuery($this->db->getQuery(true)->select($this->db->quoteName('title'))->from($this->db->quoteName('#__viewlevels'))->where($this->db->quoteName('id') . ' = ' . $id))->loadResult();
	}

	/** The field, when this account may see it on the Fields screen. */
	protected function acfRequireField(User $actor, mixed $id, bool $acfOnly = true): array
	{
		$id    = $this->acfInt($id, 'field_id', 1);
		$field = $this->acfFieldRow($id);
		if ($field === null || !$this->acfMaySeeField($actor, $field)) {
			$this->acfBad("There is no field with id $id, or the account this AI app acts for may not see it. list_acf_fields lists the fields of Advanced Custom Fields.");
		}
		if ($acfOnly && !str_starts_with((string) $field['type'], 'acf')) {
			$this->acfBad("Field $id (" . $this->acfShow($field['title']) . ') is a ' . $field['type'] . ' field, not one of Advanced Custom Fields. MCP4J\'s own custom field tools work with it.');
		}

		return $field;
	}

	protected function acfRequireFieldEdit(User $actor, array $field): void
	{
		$asset = $field['component'] . '.field.' . $field['id'];
		if ($actor->authorise('core.edit', $asset) || ($actor->authorise('core.edit.own', $asset) && $field['created_user_id'] === (int) $actor->id)) {
			return;
		}
		$this->acfRefuse('core.edit', 'the custom field ' . $field['id'], 'Edit Own is enough for a field that account created.');
	}

	/** A field someone else has open in the administrator would be overwritten by their next save. */
	protected function acfRequireNotCheckedOut(User $actor, array $field): void
	{
		if ($field['checked_out'] !== 0 && $field['checked_out'] !== (int) $actor->id) {
			$this->acfBad('Field ' . $field['id'] . ' is being edited by someone else in the administrator. Ask them to close it, or check it in there (System, Global Check-in; checkin_items), then try again.');
		}
	}

	/** @return int[] [] = every category, [-1] = none */
	protected function acfFieldCategories(int $id): array
	{
		$db = $this->db;

		return array_map('intval', $db->setQuery($db->getQuery(true)->select($db->quoteName('category_id'))
			->from($db->quoteName('#__fields_categories'))->where($db->quoteName('field_id') . ' = ' . $id)
			->order($db->quoteName('category_id')))->loadColumn() ?: []);
	}

	protected function acfValueCount(int $id): int
	{
		$db = $this->db;

		return (int) $db->setQuery($db->getQuery(true)->select('COUNT(DISTINCT ' . $db->quoteName('item_id') . ')')
			->from($db->quoteName('#__fields_values'))->where($db->quoteName('field_id') . ' = ' . $id))->loadResult();
	}

	/** On how many items the field is filled in, also inside the rows of subforms, however deep. */
	protected function acfFilledCount(int $id): int
	{
		$db    = $this->db;
		$items = array_fill_keys(array_map('strval', $db->setQuery($db->getQuery(true)->select('DISTINCT ' . $db->quoteName('item_id'))
			->from($db->quoteName('#__fields_values'))->where($db->quoteName('field_id') . ' = ' . $id))->loadColumn() ?: []), true);
		$db->setQuery($db->getQuery(true)->select($db->quoteName(['v.item_id', 'v.value']))->from($db->quoteName('#__fields_values', 'v'))
			->join('INNER', $db->quoteName('#__fields', 'f') . ' ON ' . $db->quoteName('f.id') . ' = ' . $db->quoteName('v.field_id'))
			->where($db->quoteName('f.type') . ' = ' . $db->quote('subform'))
			->where($db->quoteName('v.value') . ' LIKE ' . $db->quote('%field' . $id . '%')));
		foreach ($db->getIterator() as $row) {
			if (!isset($items[(string) $row->item_id]) && $this->acfHolds((string) $row->value, "field$id")) {
				$items[(string) $row->item_id] = true;
			}
		}

		return count($items);
	}

	/** Is something filled in under this key, at any depth? */
	private function acfHolds(mixed $value, string $key): bool
	{
		if (is_string($value) && $value !== '' && ($value[0] === '{' || $value[0] === '[')) {
			$value = json_decode($value, true);
		}
		foreach (is_array($value) ? $value : [] as $name => $one) {
			if (((string) $name === $key && trim($this->acfTextsOf($one)) !== '') || $this->acfHolds($one, $key)) {
				return true;
			}
		}

		return false;
	}

	/** Do pages show the field at all? It must be published, and so must its group. */
	protected function acfIsShown(array $field): bool
	{
		return ($field['state'] ?? 0) === 1 && ($field['group_id'] === 0 || (int) ($field['group_state'] ?? 0) === 1);
	}

	/** @return int[]|null the categories of an assignment with all below them; null for every category */
	protected function acfCategorySpan(array $ids): ?array
	{
		if ($ids === []) {
			return null;
		}
		$db = $this->db;

		return array_map('intval', $db->setQuery($db->getQuery(true)->select('DISTINCT ' . $db->quoteName('c.id'))
			->from($db->quoteName('#__categories', 'p'))
			->join('INNER', $db->quoteName('#__categories', 'c') . ' ON ' . $db->quoteName('c.lft') . ' >= ' . $db->quoteName('p.lft') . ' AND ' . $db->quoteName('c.rgt') . ' <= ' . $db->quoteName('p.rgt'))
			->whereIn($db->quoteName('p.id'), array_values($ids)))->loadColumn() ?: []);
	}

	/** @return string[] the contexts of a component that have custom fields */
	protected function acfContexts(string $component): array
	{
		if (!preg_match('/^com_[a-z0-9_]+$/D', $component) || !ComponentHelper::isEnabled($component)) {
			return [];
		}
		try {
			$booted = Factory::getApplication()->bootComponent($component);

			return $booted instanceof FieldsServiceInterface ? array_map('strval', array_keys($booted->getContexts())) : [];
		} catch (\Throwable) {
			return [];
		}
	}

	protected function acfContext(mixed $v): string
	{
		if (!is_string($v) || !preg_match('/^(com_[a-z0-9_]+)\.[a-z0-9_]+$/D', $v, $m)) {
			$this->acfBad('context must look like com_content.article, com_users.user, com_contact.contact or com_content.categories; got ' . $this->acfShow($v) . '.');
		}
		$all = $this->acfContexts($m[1]);
		if (!in_array($v, $all, true)) {
			$this->acfBad('context: ' . $this->acfShow($v) . ' has no custom fields on this site.' . ($all !== [] ? ' ' . $m[1] . ' has ' . implode(', ', $all) . '.' : ''));
		}

		return $v;
	}

	// ------------------------------------------------------------------ output

	/** What a list shows of a field. */
	protected function acfFieldShort(array $field): array
	{
		return array_filter([
			'id'       => $field['id'],
			'title'    => (string) $field['title'],
			'name'     => (string) $field['name'],
			'type'     => (string) $field['type'],
			'context'  => (string) $field['context'],
			'state'    => self::$acfStates[$field['state']] ?? (string) $field['state'],
			'group'    => $field['group_id'] > 0 ? ['id' => $field['group_id'], 'title' => (string) $field['group_title']] : null,
			'only_in_subform' => $field['only_use_in_subform'] === 1 ?: null,
		], static fn ($v) => $v !== null);
	}

	/** The options as the tools take them; what this version has no form for is named, not shown. */
	protected function acfOptionsOut(string $type, array $stored): array
	{
		$out = [];
		foreach ($this->acfOptions($type) as $name => $def) {
			$v = $this->acfOptionOut($def, $this->acfGet($stored, $def['path']));
			if ($v !== null) {
				$out[$name] = $v;
			}
		}

		return $out;
	}

	/** Options stored in a field that this edition does not act on. */
	protected function acfIgnoredOptions(array $field): array
	{
		if ($this->acfIsPro()) {
			return [];
		}
		$type = (string) $field['type'];
		$out  = [];
		foreach (self::$acfProOptions[$type] ?? [] as $name) {
			$v = $field['fieldparams'][$name] ?? null;
			if ($v !== null && $v !== '' && $v !== [] && $v !== '0' && !in_array($name, ['limit', 'min_articles', 'max_articles', 'youtube_color', 'openstreetmap_maptype', 'googlemap_maptype', 'bingmap_maptype', 'coverImageType', 'default_country_option', 'fs', 'controls'], true)) {
				$out[] = $name;
			}
		}
		foreach (self::$acfProChoices as $key => $choices) {
			[$of, $name] = explode('.', $key, 2);
			if ($of === $type && in_array($field['fieldparams'][$name] ?? '', $choices, true)) {
				$out[] = "$name = " . $field['fieldparams'][$name];
			}
		}

		return $out;
	}
}
