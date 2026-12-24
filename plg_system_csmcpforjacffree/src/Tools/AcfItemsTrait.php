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
use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\User\User;

/**
 * The items values belong to: articles, contacts, users and categories.
 *
 * Changing a value asks what the item's own edit screen asks. Reading one asks for
 * the item's administrator list (with its access levels), or the right to edit it;
 * for a user always the right to edit, because only that screen shows the values.
 * Other components' items can only be used by a Super User, because their rules are
 * not known here.
 */
trait AcfItemsTrait
{
	/** context => [table, title column, creator column, what it is called] */
	protected static array $acfItemTables = [
		'com_content.article' => ['#__content', 'title', 'created_by', 'article'],
		'com_contact.contact' => ['#__contact_details', 'name', 'created_by', 'contact'],
		'com_users.user'      => ['#__users', 'name', 'id', 'user'],
	];

	protected function acfItemKind(string $context): ?array
	{
		return self::$acfItemTables[$context] ?? (str_ends_with($context, '.categories') ? ['#__categories', 'title', 'created_user_id', 'category'] : null);
	}

	/** @return array|null id, title, creator, catid, language, access, checked_out; null when there is no such item */
	protected function acfItemRow(string $context, int $id): ?array
	{
		$kind = $this->acfItemKind($context);
		if ($kind === null) {
			return ['id' => $id, 'title' => null, 'creator' => 0, 'catid' => null, 'language' => '*', 'access' => null, 'cat_access' => null, 'checked_out' => 0, 'kind' => 'item'];
		}
		[$table, $title, $creator, $called] = $kind;
		$db = $this->db;
		$q  = $db->getQuery(true)
			->select([$db->quoteName('i.id'), $db->quoteName("i.$title", 'title'), $db->quoteName("i.$creator", 'creator')])
			->from($db->quoteName($table, 'i'))
			->where($db->quoteName('i.id') . ' = ' . $id);
		if ($called !== 'user') {
			$q->select($db->quoteName(['i.language', 'i.access', 'i.checked_out']));
		}
		if ($called === 'category') {
			$q->select($db->quoteName('i.id', 'catid'))->where($db->quoteName('i.extension') . ' = ' . $db->quote(explode('.', $context)[0]));
		} elseif ($called !== 'user') {
			$q->select($db->quoteName('i.catid'))->select($db->quoteName('c.access', 'cat_access'))
				->join('LEFT', $db->quoteName('#__categories', 'c') . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('i.catid'));
		}
		$row = $db->setQuery($q)->loadAssoc();
		if (!is_array($row)) {
			return null;
		}

		return [
			'id' => $id, 'title' => (string) $row['title'], 'creator' => (int) $row['creator'], 'catid' => isset($row['catid']) ? (int) $row['catid'] : null, 'language' => (string) ($row['language'] ?? '*'),
			'access' => isset($row['access']) ? (int) $row['access'] : null, 'cat_access' => isset($row['cat_access']) ? (int) $row['cat_access'] : null, 'checked_out' => (int) ($row['checked_out'] ?? 0), 'kind' => $called,
		];
	}

	protected function acfMayEditItem(User $actor, string $context, array $item): bool
	{
		if ($this->acfIsSuperUser($actor)) {
			return true;
		}
		$component = explode('.', $context)[0];
		if ($item['kind'] === 'item') {
			return false;
		}
		if ($item['kind'] === 'user') {
			return $item['id'] === (int) $actor->id
				|| ($actor->authorise('core.manage', 'com_users') && $actor->authorise('core.edit', 'com_users') && !(new User($item['id']))->authorise('core.admin'));
		}
		if ($item['kind'] === 'category' && !$actor->authorise('core.manage', $component)) {
			return false;
		}
		// Contacts have no rights of their own; those of their category count.
		$asset = $item['kind'] === 'contact' ? $component . '.category.' . (int) $item['catid'] : $component . '.' . $item['kind'] . '.' . $item['id'];

		return $actor->authorise('core.edit', $asset) || ($actor->authorise('core.edit.own', $asset) && $item['creator'] === (int) $actor->id);
	}

	protected function acfMayReadItem(User $actor, string $context, array $item): bool
	{
		if ($this->acfMayEditItem($actor, $context, $item)) {
			return true;
		}
		if (in_array($item['kind'], ['item', 'user'], true) || !$actor->authorise('core.manage', explode('.', $context)[0])) {
			return false;
		}
		$levels = array_map('intval', $actor->getAuthorisedViewLevels());

		return ($item['access'] === null || in_array($item['access'], $levels, true)) && ($item['cat_access'] === null || in_array($item['cat_access'], $levels, true));
	}

	protected function acfRequireItem(User $actor, string $context, mixed $id, bool $edit): array
	{
		$id   = $this->acfInt($id, 'item_id', 1);
		$item = $this->acfItemRow($context, $id);
		if ($item === null || !$this->acfMayReadItem($actor, $context, $item)) {
			if ($this->acfItemKind($context) === null) {
				throw new McpException(-32002, $this->acfNothing() . "Values of $context need a Super User account here, because this add-on does not know who may edit those items.");
			}
			$this->acfBad('There is no ' . $this->acfItemKind($context)[3] . " with id $id, or the account this AI app acts for may not see it.");
		}
		if ($edit && !$this->acfMayEditItem($actor, $context, $item)) {
			$this->acfRefuse('core.edit', "this $item[kind] ($id)", $item['kind'] === 'user' ? 'Only a Super User can change a Super User.' : 'Edit Own is enough for its author.');
		}

		return $item;
	}

	/** Is the field on this item's edit screen? '' = yes, otherwise why not. */
	protected function acfWhyNotOnItem(array $field, array $item): string
	{
		if ($field['only_use_in_subform'] === 1) {
			return 'it is only for use inside a subform field (set_acf_subform_value)';
		}
		if ($field['state'] !== 1) {
			return 'the field is ' . (self::$acfStates[$field['state']] ?? 'not published');
		}
		if ($field['group_id'] > 0 && $field['group_state'] !== null && (int) $field['group_state'] !== 1) {
			return 'its field group is not published';
		}
		if (Multilanguage::isEnabled() && !in_array($field['language'], ['', '*'], true) && !in_array($item['language'], ['', '*', $field['language']], true)) {
			return 'the field is for another language';
		}
		$cats = $this->acfFieldCategories($field['id']);
		if ($cats === [] || $item['catid'] === null) {
			return '';
		}
		$db   = $this->db;
		$line = array_map('intval', $db->setQuery($db->getQuery(true)->select($db->quoteName('p.id'))
			->from($db->quoteName('#__categories', 'c'))
			->join('INNER', $db->quoteName('#__categories', 'p') . ' ON ' . $db->quoteName('p.lft') . ' <= ' . $db->quoteName('c.lft') . ' AND ' . $db->quoteName('p.rgt') . ' >= ' . $db->quoteName('c.rgt'))
			->where($db->quoteName('c.id') . ' = ' . $item['catid'])->where($db->quoteName('p.id') . ' > 1'))->loadColumn() ?: []);

		return array_intersect($cats, $line) !== [] ? '' : 'the field is not for this category';
	}

	/** A field whose value goes on an item: seen, allowed to be filled in, and on the item's screen. */
	protected function acfRequireValueField(User $actor, mixed $id, bool $acfOnly = true): array
	{
		$id    = $this->acfInt($id, 'field_id', 1);
		$field = $this->acfFieldRow($id);
		if ($field === null || !$this->acfFieldLevel($actor, $field)) {
			$this->acfBad("There is no field with id $id, or the account this AI app acts for may not see it.");
		}
		if ($acfOnly && !str_starts_with((string) $field['type'], 'acf')) {
			$this->acfBad("Field $id is a " . $field['type'] . ' field, not one of Advanced Custom Fields. ' . ($field['type'] === 'subform' ? 'set_acf_subform_value fills in subform fields.' : 'MCP4J\'s set_custom_field_value sets its value.'));
		}

		return $field;
	}

	protected function acfRequireValueEdit(User $actor, array $field): void
	{
		if (!$actor->authorise('core.edit.value', $field['component'] . '.field.' . $field['id'])) {
			$this->acfRefuse('core.edit.value', 'the custom field ' . $field['id']);
		}
	}
}
