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
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Writing the value of a field on an item, and rows of a subform. Stored with
 * Joomla's own field model, in the form the edit screen would store it.
 */
trait AcfValueFlowTrait
{
	protected function acfSetValue(array $a, User $actor): ToolResult
	{
		$field = $this->acfRequireValueField($actor, $a['field_id']);
		$type  = (string) $field['type'];
		$item  = $this->acfPrepareValueWrite($actor, $field, $a['item_id'], !($a['value'] === '' || $a['value'] === []));
		if ($type === 'acfphp') {
			$this->acfRequireSuperUser($actor, 'This is a PHP field: its value is code that runs on the server.');
		}
		$this->acfWritesTo($field, $item);
		$old    = $this->acfStoredRows($field['id'], $item['id']);
		$before = $this->acfFromRows($type, $old);
		if ($type === 'acfupload') {
			$this->acfBefore = $this->acfUploadFiles($field, $before);
		}
		$this->acfShownTo = $this->acfLevelsOf($field);
		$native = $this->acfValueIn($field, $a['value'], 'value');
		$new    = $this->acfToRows($type, $native);
		if ($new === [] && $field['required'] === 1) {
			$this->acfBad('This field is required, so it cannot be emptied.');
		}
		$this->acfAskAboutLoss($field, $before, $native, $this->acfShow($field['title']) . ' on this ' . $item['kind']);
		$this->acfAskAll($a);
		if ($type === 'acfupload') {
			$this->acfUploadNotes($field, $this->acfUploadFiles($field, $native));
		}

		return $this->acfStoreRows($actor, $field, $item, $old, $new, 'value');
	}

	/** Lists: what one entry is called. */
	protected static array $acfListed = [
		'acffaq' => ['question', 'questions'], 'acfmap' => ['marker', 'markers'], 'acfarticles' => ['article', 'articles'], 'acfupload' => ['file', 'files'],
		'acfgallery' => ['image', 'images'], 'acfcountry' => ['country', 'countries'],
	];

	/** The entries of a value that holds a list. @return array[] [name, parts] */
	protected function acfEntries(array $field, mixed $native): array
	{
		$type = (string) $field['type'];
		if ($native === '' || $native === [] || !isset(self::$acfListed[$type])) {
			return [];
		}
		$out = $this->acfValueOut($field, $native);
		if (!is_array($out) || ($type === 'acfcountry' && count($out) === 1 && (string) ($field['fieldparams']['multiple_selection'] ?? '0') !== '1')) {
			return [];
		}
		$titles = $type === 'acfarticles' ? $this->acfArticleTitles($out) : [];

		return array_map(static function ($one) use ($type, $titles): array {
			$parts = array_map(static fn ($v) => is_scalar($v) ? (string) $v : (string) json_encode($v), (array) $one);
			$name  = match ($type) {
				'acffaq'      => trim(strip_tags($parts['question'] ?? '')),
				'acfmap'      => ($parts['label'] ?? '') ?: (($parts['address'] ?? '') ?: ($parts['latitude'] ?? '') . ', ' . ($parts['longitude'] ?? '')),
				'acfupload', 'acfgallery' => basename($parts['file'] ?? ''),
				'acfarticles' => $titles[(int) $parts[0]] ?? 'id ' . $parts[0],
				default       => $parts[0],
			};

			return [$name, $parts];
		}, array_values($out));
	}

	/** @return array<int, string> titles this account may see */
	private function acfArticleTitles(array $ids): array
	{
		$ids = array_map('intval', array_filter($ids, 'is_scalar'));
		if ($ids === []) {
			return [];
		}
		$db = $this->db;
		$q  = $db->getQuery(true)->select($db->quoteName(['id', 'title']))->from($db->quoteName('#__content'))->whereIn($db->quoteName('id'), $ids);
		if (!$this->acfActorIsSuper()) {
			$q->whereIn($db->quoteName('access'), array_map('intval', $this->acfActor->getAuthorisedViewLevels()) ?: [0]);
		}

		return array_map('strval', $db->setQuery($q)->loadAssocList('id', 'title') ?: []);
	}

	/** Asks when entries of a list go or change. Adding, and a new order, takes nothing away. */
	protected function acfAskAboutLoss(array $field, mixed $old, mixed $new, string $where): void
	{
		$had  = $this->acfEntries($field, $old);
		$left = array_column($this->acfEntries($field, $new), 1);
		$gone = [];
		foreach ($had as [$name, $parts]) {
			$filled = array_filter($parts, static fn ($v) => $v !== '');
			foreach ($left as $i => $other) {
				if (array_intersect_assoc($filled, $other) === $filled) {
					unset($left[$i]);
					continue 2;
				}
			}
			$gone[] = $name;
		}
		if ($gone === []) {
			return;
		}
		[$one, $many] = self::$acfListed[(string) $field['type']];
		$this->acfAsk("The field $where has " . $this->acfCount(count($had), $one, $many) . ' now, and ' . (count($gone) === count($had) ? (count($had) === 1 ? 'it goes or is' : 'all of them go or are') : count($gone) . ' of them ' . (count($gone) === 1 ? 'goes or is' : 'go or are')) . ' changed: ' . $this->acfNames($gone) . '.'
			. (in_array($field['type'], ['acfupload', 'acfgallery'], true) ? ' The files themselves stay on the site.' : ''));
	}

	/** The rights and reasons a value can be written; returns the item. */
	protected function acfPrepareValueWrite(User $actor, array $field, mixed $itemId, bool $filling): array
	{
		$type = (string) $field['type'];
		if (str_starts_with($type, 'acf')) {
			if ($this->acfIsProType($type) && !$this->acfNeedsPro()) {
				$this->acfRequirePro('The field type ' . $type);
			}
			if ($filling) {
				$this->acfRequireUsableType($type);
			}
		}
		$item = $this->acfRequireItem($actor, (string) $field['context'], $itemId, true);
		$this->acfRequireValueEdit($actor, $field);
		if ($filling && ($why = $this->acfWhyNotOnItem($field, $item)) !== '') {
			$this->acfBad('Field ' . $field['id'] . " is not on the edit screen of this $item[kind]: $why.");
		}

		return $item;
	}

	/** Writes the rows, reads them back and answers. */
	protected function acfStoreRows(User $actor, array $field, array $item, array $old, array $new, string $what): ToolResult
	{
		$type = (string) $field['type'];
		$base = ['field_id' => $field['id'], 'title' => (string) $field['title'], 'type' => $type, 'item_id' => $item['id'], 'item' => $item['title']];
		if ($old === $new) {
			return ToolResult::json(['ok' => true, 'changed' => false, 'note' => 'The value already was as asked; nothing was saved.'] + $base);
		}
		$model  = $this->getModel('com_fields', 'Field');
		$copies = $this->acfMakeCopies();
		try {
			$saved = $this->acfQuiet(static fn () => $model->setFieldValue($field['id'], (string) $item['id'], count($new) === 1 ? $new[0] : ($new === [] && count($old) === 1 ? '' : $new)));
		} catch (\Throwable $e) {
			$this->acfDropCopies($copies);
			throw $e;
		}
		$now = $this->acfStoredRows($field['id'], $item['id']);
		$this->acfCleanCache('com_fields', 'com_content', 'com_contact', 'com_users', 'com_modules');
		if (!$saved || $now !== $new) {
			$this->acfDropCopies($now === $old ? $copies : []);
			throw new McpException(-32603, 'Joomla did not store the value as sent. Stored now: ' . (in_array($type, ['acfphp'], true) ? 'see the edit screen' : $this->acfShow($now)) . '.');
		}
		$out = ['ok' => true, 'changed' => true] + $base;
		if ($type !== 'subform') {
			$out[$what] = $type === 'acfphp' && $new !== [] ? 'PHP code, ' . strlen($new[0]) . ' characters' : $this->acfShowValue($actor, $field, $this->acfFromRows($type, $new), true);
		}
		$notes = array_values(array_unique($this->acfNotes));
		if ($new === [] && (string) $field['default_value'] !== '') {
			$notes[] = 'The field has a default value, which now shows on this item.';
		}
		if ($item['checked_out'] !== 0 && $item['checked_out'] !== (int) $actor->id) {
			$notes[] = "Someone else has this $item[kind] open in the administrator. When they save it, the value of their form replaces this one.";
		}
		return ToolResult::json($notes === [] ? $out : $out + ['notes' => $notes]);
	}

	// ----------------------------------------------------------------- subforms

	protected function acfSubformArguments(): array
	{
		return [
			'field_id'   => ['type' => 'integer', 'description' => 'Id of the subform field.'],
			'item_id'    => ['type' => 'integer', 'description' => 'Id of the article, contact, user or category.'],
			'row'        => ['type' => 'integer', 'description' => 'Which row, counted from 1. One more than there are adds a row.'],
			'values'     => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Values by the name (or id) of the field inside the subform, in the format of set_acf_value. "" empties one. What is left out stays as it is.'],
			'remove_row' => ['type' => 'boolean', 'description' => 'true removes the row instead. Needs confirm.'],
			'confirm'    => $this->acfConfirmSchema('what would be removed or replaced'),
		];
	}

	protected function acfSetSubformValue(array $a, User $actor): ToolResult
	{
		$field = $this->acfRequireValueField($actor, $a['field_id'], false);
		if ($field['type'] !== 'subform') {
			$this->acfBad('Field ' . $field['id'] . ' is not a subform field. set_acf_value sets the value of the other ones.');
		}
		$item    = $this->acfPrepareValueWrite($actor, $field, $a['item_id'], true);
		$this->acfWritesTo($field, $item);
		$subs    = $this->acfSubfields($field);
		$repeat  = (string) ($field['fieldparams']['repeat'] ?? '1') !== '0';
		$old     = $this->acfStoredRows($field['id'], $item['id']);
		$rows    = $this->acfSubformRows($field, $old);
		$remove  = isset($a['remove_row']) && $this->acfBool($a['remove_row'], 'remove_row');
		$row     = $this->acfInt($a['row'] ?? 1, 'row', 1);
		if (isset($a['confirm'])) {
			$this->acfBool($a['confirm'], 'confirm');
		}
		if ($row > count($rows) + ($remove ? 0 : 1) || (!$repeat && $row > 1)) {
			$this->acfBad('row: this subform has ' . count($rows) . ' row' . (count($rows) === 1 ? '' : 's') . ' on this item' . ($repeat ? '' : ' and does not repeat') . '; got ' . $row . '.');
		}
		if ($remove) {
			if (isset($a['values'])) {
				$this->acfBad('Give values or remove_row, not both.');
			}
			if (count($rows) === 1 && $field['required'] === 1) {
				$this->acfBad('This subform is required, so its last row cannot be removed.');
			}
			foreach ($subs as $id => $sub) {
				if (in_array($rows[$row - 1]["field$id"] ?? '', ['', [], null], true)) {
					continue;
				}
				if (!$this->acfFieldLevel($actor, $sub)) {
					throw new McpException(-32002, $this->acfNothing() . "Row $row also holds something the account this AI app acts for may not see, so it cannot remove the row.");
				}
				$this->acfRequireValueEdit($actor, $sub);
				if ($sub['type'] === 'acfphp') {
					$this->acfRequireSuperUser($actor, "Row $row holds PHP code.");
				}
			}
			$this->acfRequireConfirm($a, 'This removes row ' . $row . ' of ' . count($rows) . ' of the subform ' . $this->acfShow($field['title']) . ' on ' . $this->acfShow($item['title'] ?? $item['id']) . ', with everything filled in there.');
			array_splice($rows, $row - 1, 1);
		} else {
			$max = (int) ($field['fieldparams']['max_rows'] ?? 0);
			if ($row > count($rows) && $repeat && $max > 0 && $row > $max) {
				$this->acfBad("row: this subform takes $max rows at most.");
			}
			if (!isset($a['values']) || !is_array($a['values']) || $a['values'] === [] || array_is_list($a['values'])) {
				$this->acfBad('values must be an object with the names of fields inside the subform: ' . ($this->acfSubNames($actor, $subs) ?: '(none for this account)') . '.');
			}
			$one = $rows[$row - 1] ?? [];
			foreach ($a['values'] as $name => $v) {
				$rest = $rows;
				$rest[$row - 1] = $one;
				$one = array_replace($one, $this->acfSubValueIn($actor, $field, $subs, (string) $name, $v, $rest, $row - 1));
			}
			foreach ($subs as $id => $sub) {
				if ($sub['required'] === 1 && ($one["field$id"] ?? '') === '') {
					$this->acfBad('values: ' . ($this->acfFieldLevel($actor, $sub) ? $sub['name'] : 'a field that the account this AI app acts for may not see') . ' is required in every row.');
				}
			}
			$this->acfAskAll($a);
			$rows[$row - 1] = $one;
		}
		$store = [];
		foreach (array_values($rows) as $i => $one) {
			$store["row$i"] = $one;
		}
		$new    = $rows === [] ? [] : [(string) json_encode($repeat ? $store : $rows[0])];
		$result = $this->acfStoreRows($actor, $field, $item, $old, $new, 'rows');

		return $result;
	}

	/** The fields inside a subform this account may know about, by name. */
	private function acfSubNames(User $actor, array $subs): string
	{
		return implode(', ', array_map(static fn ($s) => (string) $s['name'], array_filter($subs, fn ($s) => $this->acfFieldLevel($actor, $s))));
	}

	/** @return array{string: mixed} the key and value inside the row */
	protected function acfSubValueIn(User $actor, array $field, array $subs, string $name, mixed $v, array $rows, int $row): array
	{
		$sub = null;
		foreach ($subs as $id => $one) {
			if ($name === (string) $one['name'] || $name === (string) $id) {
				$sub = $one;
			}
		}
		if ($sub === null || !$this->acfFieldLevel($actor, $sub)) {
			$this->acfBad('values: this subform has no field ' . $this->acfShow($name) . '. Fields: ' . ($this->acfSubNames($actor, $subs) ?: '(none for this account)') . '.');
		}
		$type = (string) $sub['type'];
		if (!str_starts_with($type, 'acf')) {
			$this->acfBad("values.$name is a $type field, not one of Advanced Custom Fields. MCP4J's set_custom_field_value sets a whole subform value.");
		}
		$this->acfRequireValueEdit($actor, $sub);
		$this->acfRequireUsableType($type);
		if ($type === 'acfphp') {
			$this->acfRequireSuperUser($actor, "values.$name is PHP code that runs on the server.");
		}
		if ($v === null) {
			$this->acfBad("values.$name is null. Send \"\" to empty it.");
		}

		$key    = 'field' . $sub['id'];
		$before = $this->acfFromSub($type, $rows[$row][$key] ?? '');
		if ($type === 'acfupload') {
			unset($rows[$row][$key]);
			$this->acfBefore    = $this->acfUploadFiles($sub, $before);
			$this->acfKept      = [];
			$this->acfElsewhere = array_map(static fn ($line) => ltrim($line, '/'), explode("\n", $this->acfTextsOf($rows)));
			$this->acfElsewhere = array_values(array_filter($this->acfElsewhere, static fn ($line) => $line !== ''));
		}
		$this->acfShownTo = array_values(array_unique([...$this->acfLevelsOf($field), ...$this->acfLevelsOf($sub)]));
		$native           = $this->acfValueIn($sub, $v, "values.$name");
		$this->acfAskAboutLoss($sub, $before, $native, $this->acfShow($sub['title']) . ' in row ' . ($row + 1) . ' of ' . $this->acfShow($field['title']));
		if ($type === 'acfupload') {
			$this->acfUploadNotes($sub, $this->acfUploadFiles($sub, $native));
		}

		return [$key => $this->acfToSub($type, $native)];
	}
}
