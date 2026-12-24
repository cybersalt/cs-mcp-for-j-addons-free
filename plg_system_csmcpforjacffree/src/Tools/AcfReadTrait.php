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
use Joomla\CMS\Event\CustomFields\PrepareFieldEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\Component\Fields\Administrator\Helper\FieldsHelper;
use Joomla\Event\DispatcherInterface;

/** Reading: one field in full, and the values of one item. */
trait AcfReadTrait
{
	protected function acfFieldFull(User $actor, array $field): array
	{
		$type  = (string) $field['type'];
		$rules = $this->acfRuleList($field['params']['rules'] ?? []);
		$cats  = $this->acfFieldCategories($field['id']);
		$css   = (string) ($field['params']['acf_custom_css'] ?? '');

		return $this->acfFieldShort($field) + array_filter([
			'type_title'       => $this->acfTypeTitle($type),
			'type_switched_on' => ($this->acfAllTypes()[$type] ?? null) === true,
			'label'            => (string) $field['label'],
			'required'         => $field['required'] === 1,
			'access'           => $field['access'],
			'language'         => (string) $field['language'],
			'category_ids'     => $cats === [] ? 'all' : ($cats === [-1] ? 'none' : $cats),
			'items_with_value' => $this->acfValueCount($field['id']),
			'default_value'    => (string) $field['default_value'] === '' ? null
				: ($this->acfMayReadValue($actor, $type) ? $this->acfValueOut($field, $field['default_value']) : 'hidden: PHP code is shown to Super Users only'),
			'options'          => $this->acfOptionsOut($type, $field['fieldparams']) ?: new \stdClass(),
			'custom_css'       => $css !== '' ? $css : null,
			'layout_override'  => ($field['params']['acf_layout_override'] ?? '') !== '' ? (string) $field['params']['acf_layout_override'] : null,
			'publishing_rules' => $rules === [] ? null : count($rules) . ' (get_acf_publishing_rules, in MCP for Advanced Custom Fields Pro, shows them)',
			'not_used_by_this_edition' => $this->acfIgnoredOptions($field) ?: null,
			'notes'            => $this->acfFieldNotes($field) ?: null,
		], static fn ($v) => $v !== null);
	}

	/** @return string[] */
	protected function acfStoredRows(int $fieldId, int $itemId): array
	{
		$db = $this->db;

		return array_map('strval', $db->setQuery($db->getQuery(true)->select($db->quoteName('value'))->from($db->quoteName('#__fields_values'))
			->where($db->quoteName('field_id') . ' = ' . $fieldId)->where($db->quoteName('item_id') . ' = ' . $db->quote((string) $itemId)))->loadColumn() ?: []);
	}

	/** A value for an answer; hidden where this account should not or did not ask to see it. */
	protected function acfShowValue(User $actor, array $field, mixed $native, bool $personal): mixed
	{
		$type = (string) $field['type'];
		if ($native === '' || $native === []) {
			return null;
		}
		if (!$this->acfMayReadValue($actor, $type)) {
			return 'hidden: PHP code is shown to Super Users only';
		}
		if (!$personal && $this->acfIsPersonal($type, (string) $field['context'])) {
			return 'hidden: personal data, ask with include_personal: true';
		}

		return $this->acfValueOut($field, $native);
	}

	/** Every ACF field, and subform with ACF fields in it, that is on the item or has a value there. */
	protected function acfItemValues(User $actor, string $context, array $item, bool $personal): array
	{
		$out = [];
		$db  = $this->db;
		$ids = array_map('intval', $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__fields'))
			->where($db->quoteName('context') . ' = ' . $db->quote($context))->where($db->quoteName('state') . ' <> -2')
			->where('(' . $db->quoteName('type') . ' LIKE ' . $db->quote('acf%') . ' OR ' . $db->quoteName('type') . " = 'subform')")
			->order($db->quoteName(['ordering', 'id'])))->loadColumn() ?: []);
		foreach ($ids as $id) {
			$field = $this->acfFieldRow($id);
			if ($field === null || !$this->acfFieldLevel($actor, $field)) {
				continue;
			}
			$rows = $this->acfStoredRows($id, $item['id']);
			$why  = $this->acfWhyNotOnItem($field, $item);
			if ($rows === [] && $why !== '') {
				continue;
			}
			$entry = ['field_id' => $id, 'name' => (string) $field['name'], 'title' => (string) $field['title'], 'type' => (string) $field['type']];
			if ($field['type'] === 'subform') {
				$subs = $this->acfSubfields($field);
				if (array_filter($subs, static fn ($s) => str_starts_with((string) $s['type'], 'acf')) === []) {
					continue;
				}
				$entry['rows'] = $this->acfSubformOut($actor, $field, $subs, $rows, $personal);
			} else {
				$entry['value'] = $this->acfShowValue($actor, $field, $this->acfFromRows((string) $field['type'], $rows), $personal);
				if ($rows === [] && (string) $field['default_value'] !== '') {
					$entry['shows_default'] = $this->acfShowValue($actor, $field, $field['default_value'], true);
				}
			}
			if ($why !== '') {
				$entry['not_shown'] = $why;
			}
			$out[] = $entry;
		}

		return $out;
	}

	// ----------------------------------------------------------------- subforms

	/** @return array<int, array> the fields inside a subform, by id */
	protected function acfSubfields(array $field): array
	{
		$out = [];
		foreach ((array) ($field['fieldparams']['options'] ?? []) as $option) {
			$id  = (int) (((array) $option)['customfield'] ?? 0);
			$sub = $id > 0 ? $this->acfFieldRow($id) : null;
			if ($sub !== null) {
				$out[$id] = $sub;
			}
		}

		return $out;
	}

	/** @return array[] the rows as they are stored; a subform that does not repeat has one */
	protected function acfSubformRows(array $field, array $stored): array
	{
		$all = json_decode($stored[0] ?? '', true);
		if (!is_array($all) || $all === []) {
			return [];
		}

		return (string) ($field['fieldparams']['repeat'] ?? '1') === '0' ? [$all] : array_values(array_filter($all, 'is_array'));
	}

	protected function acfSubformOut(User $actor, array $field, array $subs, array $stored, bool $personal): array
	{
		$out = [];
		foreach ($this->acfSubformRows($field, $stored) as $i => $row) {
			$one = [];
			foreach ($subs as $id => $sub) {
				$type = (string) $sub['type'];
				if (!$this->acfFieldLevel($actor, $sub)) {
					continue;
				}
				$v = $row["field$id"] ?? '';
				$one[(string) $sub['name']] = str_starts_with($type, 'acf') ? $this->acfShowValue($actor, $sub, $this->acfFromSub($type, $v), $personal) : $v;
			}
			$out[] = ['row' => $i + 1, 'values' => $one ?: new \stdClass()];
		}

		return $out;
	}

	// ------------------------------------------------------------------ preview

	/** What the type's own plugin makes of the stored value. Publishing rules are not asked. */
	protected function acfRender(array $field, array $item): string
	{
		$app   = Factory::getApplication();
		$table = $this->acfItemKind((string) $field['context'])[0] ?? null;
		$row   = $table === null ? null : $this->db->setQuery($this->db->getQuery(true)->select('*')->from($this->db->quoteName($table))->where($this->db->quoteName('id') . ' = ' . $item['id']))->loadObject();
		if ($row === null) {
			$this->acfBad('Only values of articles, contacts, users and categories can be previewed.');
		}
		unset($row->password, $row->otpKey, $row->otep, $row->activation);
		FieldsHelper::clearFieldsCache();
		$found = null;
		foreach (FieldsHelper::getFields((string) $field['context'], $row, false) as $one) {
			$found = (int) $one->id === $field['id'] ? $one : $found;
		}
		if ($found === null) {
			$this->acfBad('This field is not on this item, so there is nothing to show.');
		}
		$dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
		PluginHelper::importPlugin('fields', null, true, $dispatcher);
		$html = $this->acfQuiet(static fn () => $dispatcher->dispatch('onCustomFieldsPrepareField', new PrepareFieldEvent('onCustomFieldsPrepareField', [
			'context' => (string) $field['context'], 'item' => $row, 'subject' => $found,
		]))->getArgument('result', []));

		return trim(is_array($html) ? implode(' ', array_filter($html, static fn ($v) => is_string($v) && $v !== '')) : (string) $html);
	}
}
