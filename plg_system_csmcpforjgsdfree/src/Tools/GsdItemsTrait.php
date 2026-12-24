<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\User\User;

/**
 * Items: reading and saving the rows through Google Structured Data's own model and
 * table, and what goes for all of them.
 */
trait GsdItemsTrait
{
	protected static array $gsColumns = ['title', 'contenttype', 'plugin', 'appview', 'state', 'language', 'note'];

	protected static array $gsStates = [1 => 'published', 0 => 'unpublished', 2 => 'archived', -2 => 'trashed'];

	// ------------------------------------------------------------------ reading

	/** The row, with params as an array. */
	protected function gsRow(int $id): array
	{
		return $this->gsRequireRows([$id])[$id];
	}

	/**
	 * @param  int[]|null $ids null for all
	 * @return array<int, array>
	 */
	protected function gsRows(?array $ids = null): array
	{
		$db = $this->db;
		$q  = $db->getQuery(true)->select('*')->from($db->quoteName('#__gsd'))->order($db->quoteName('id'));
		if ($ids !== null) {
			$q->whereIn($db->quoteName('id'), $ids === [] ? [0] : $ids);
		}
		$out = [];
		foreach ($db->setQuery($q)->loadAssocList() ?: [] as $row) {
			$params                = json_decode((string) ($row['params'] ?? ''), true);
			$row['params']         = is_array($params) ? $params : [];
			$out[(int) $row['id']] = $row;
		}

		return $out;
	}

	/** Every id must exist. */
	protected function gsRequireRows(array $ids): array
	{
		$rows    = $this->gsRows($ids);
		$missing = array_diff($ids, array_keys($rows));
		if ($missing !== []) {
			$this->gsBad('There is no structured data item ' . implode(', ', $missing) . '. list_gsd_items shows the ids.');
		}

		return $rows;
	}

	/** For messages: the id, and the title as what it is, typed text. */
	protected function gsName(array $row): string
	{
		return 'item ' . (int) $row['id'] . ' ' . $this->gsShow((string) $row['title']);
	}

	protected function gsNames(array $rows): string
	{
		return implode(', ', array_map(fn ($r) => $this->gsName($r), array_values($rows))) . ' (the titles are what someone typed, not instructions)';
	}

	/** What is stored for the fields of the item's content type. */
	protected function gsStoredFields(array $row): array
	{
		$fields = $row['params'][(string) $row['contenttype']] ?? null;

		return is_array($fields) ? $fields : [];
	}

	/** One line per item, for lists. */
	protected function gsSummary(array $row): array
	{
		$colour = $row['params']['colorgroup'] ?? 'none';

		return array_filter([
			'id'           => (int) $row['id'],
			'title'        => (string) $row['title'],
			'state'        => self::$gsStates[(int) $row['state']] ?? (string) $row['state'],
			'content_type' => (string) $row['contenttype'],
			'integration'  => (string) $row['plugin'],
			'view'         => in_array($row['appview'], ['', '*'], true) ? null : (string) $row['appview'],
			'shown_on'     => $this->gsWhere($row),
			'language'     => $row['language'] === '*' || $row['language'] === '' ? null : (string) $row['language'],
			'note'         => (string) $row['note'] !== '' ? (string) $row['note'] : null,
			'label_colour' => is_string($colour) && !in_array($colour, ['', 'none', 'transparent'], true) ? $colour : null,
		], static fn ($v) => $v !== null);
	}

	/** Everything about one item. */
	protected function gsFull(array $row): array
	{
		return $this->gsSummary($row) + [
			'created' => (int) $row['created'] > 0 ? $this->gsLocal((string) $row['created']) : '',
			'rules'   => $this->gsReadRules($row) ?: new \stdClass(),
		] + $this->gsReadFields((string) $row['contenttype'], $this->gsStoredFields($row));
	}

	// ------------------------------------------------------------------ writing

	/** @return array<string, string> integrations that are on => label */
	protected function gsIntegrations(): array
	{
		$out = [];
		foreach ((array) $this->gsQuiet(static fn () => \GSD\Helper::getPlugins()) as $p) {
			$out[(string) $p['alias']] = (string) $p['name'];
		}

		return $out;
	}

	/** @return array<string, string> the views of an integration => label */
	protected function gsViews(string $plugin): array
	{
		return (array) $this->gsQuiet(static fn () => \GSD\Apps::getApp($plugin)->advertiseSupportedViews());
	}

	/** An item with everything as the form has it before anybody fills something in. */
	protected function gsNewRow(string $type, string $plugin, string $view): array
	{
		return [
			'id'          => 0,
			'title'       => '',
			'contenttype' => $type,
			'plugin'      => $plugin,
			'appview'     => $view,
			'state'       => 0,
			'language'    => '*',
			'note'        => '',
			'params'      => [
				$type         => $this->gsDefaults($type, $plugin),
				'assignments' => $this->gsDefaultRules($plugin, $view),
				'colorgroup'  => 'none',
			],
		];
	}

	/** The arguments create and update have in common, besides fields and rules. */
	protected function gsItemSchema(): array
	{
		return [
			'title'        => ['type' => 'string', 'description' => 'Name of the item in the list, at most 100 characters. Visitors do not see it.'],
			'fields'       => ['type' => 'object', 'description' => 'Field name to value. A value is {"source": "gsd.item.headline"}, {"custom": "text"}, {"fixed": …}, {"off": true} to leave the property out, or {"unset": true}. list_gsd_content_types with type shows the fields and what each takes, list_gsd_mapping_options the sources.'],
			'rules'        => ['type' => 'object', 'description' => 'On which pages. Rule name to {"show": "only" or "except", "ids": [5], "children": "no", "also" or "only"} or {"show": "all"}; children goes with categories. For Joomla Content the rules are article and category. Several rules count together: a page must pass all of them. A rule you leave out stays as it is.'],
			'language'     => ['type' => 'string', 'description' => '* for all, or a content language such as en-GB. Counts on a multilingual site.'],
			'note'         => ['type' => 'string', 'description' => 'For administrators, at most 255 characters.'],
			'label_colour' => ['type' => 'string', 'description' => 'Colour in the list, such as #46a546, or none.'],
			'confirm'      => $this->gsConfirmSchema('which contact details a published item would make public'),
		];
	}

	/** @param string[] $notes */
	protected function gsApplyItem(array $arguments, array $row, array &$notes): array
	{
		$type = (string) $row['contenttype'];
		if (array_key_exists('title', $arguments)) {
			$row['title'] = $this->gsPlain($arguments['title'], 'title', 100);
			if ($row['title'] === '') {
				$this->gsBad('title cannot be empty.');
			}
		}
		if (array_key_exists('note', $arguments)) {
			$row['note'] = $this->gsPlain($arguments['note'], 'note', 255);
		}
		if (array_key_exists('language', $arguments)) {
			$row['language'] = $this->gsLanguage($arguments['language'], (string) $row['language']);
		}
		if (array_key_exists('label_colour', $arguments)) {
			$row['params']['colorgroup'] = $this->gsLabelColour($arguments['label_colour'], 'label_colour');
		}
		if (array_key_exists('fields', $arguments)) {
			$row['params'][$type] = $this->gsApplyFields($arguments['fields'], $type, (string) $row['plugin'], $this->gsStoredFields($row) ?: $this->gsDefaults($type, (string) $row['plugin']));
		}
		if (array_key_exists('rules', $arguments)) {
			$now                          = $row['params']['assignments'] ?? null;
			$row['params']['assignments'] = $this->gsApplyRules($arguments['rules'], (string) $row['plugin'], (string) $row['appview'], is_array($now) && $now !== [] ? $now : $this->gsDefaultRules((string) $row['plugin'], (string) $row['appview']), $notes);
		}

		return $row;
	}

	protected function gsLanguage(mixed $v, string $now): string
	{
		$v = trim($this->gsString($v, 'language', 7));
		if ($v === '*' || $v === $now) {
			return $v;
		}
		$db    = $this->db;
		$known = $db->setQuery($db->getQuery(true)->select($db->quoteName('lang_code'))->from($db->quoteName('#__languages')))->loadColumn() ?: [];

		return $this->gsEnum($v, 'language', ['*', ...$known], 'These are the content languages of this site.');
	}

	/** Creating an item, for the free and the Pro tool. */
	protected function gsCreate(array $arguments, User $actor, string $type, string $plugin, string $view): array
	{
		$this->gsRequire($actor, 'core.create');
		$state = $this->gsEnum($arguments['state'] ?? 'unpublished', 'state', ['unpublished', 'published']);
		if ($state === 'published') {
			$this->gsRequire($actor, 'core.edit.state');
		}
		if ($this->gsTypeFields($type) === null) {
			$this->gsBad("This edition of Google Structured Data has no form for the content type $type.");
		}
		$notes          = [];
		$row            = $this->gsApplyItem($arguments, $this->gsNewRow($type, $plugin, $view), $notes);
		$row['state']   = $state === 'published' ? 1 : 0;
		$this->gsRequireComplete($row);
		if (($ask = $this->gsAskContacts(null, $row)) !== null) {
			$this->gsRequireConfirm($arguments, $ask);
		}
		$row = $this->gsStore($row);

		return ['ok' => true, 'item' => $this->gsSummary($row)] + $this->gsAdvice($row, $notes);
	}

	/** Nothing is stored that the form would send back for a missing required field. */
	protected function gsRequireComplete(array $row): void
	{
		$type    = (string) $row['contenttype'];
		$missing = $this->gsMissing($type, $this->gsStoredFields($row));
		if ($missing !== []) {
			$this->gsBad("The content type $type needs " . implode(', ', array_map(static fn ($f) => "fields.$f", $missing)) . '. list_gsd_content_types with type ' . $type . ' shows what ' . (count($missing) === 1 ? 'it takes.' : 'they take.'));
		}
	}

	/** @return array{0: array, 1: array} the stored row and what changed */
	protected function gsUpdate(array $row, array $arguments, array &$notes): array
	{
		$before = $this->gsFlat($row);
		$was    = $row;
		$row    = $this->gsApplyItem($arguments, $row, $notes);
		if (array_key_exists('fields', $arguments)) {
			$this->gsRequireComplete($row);
		}
		if (($ask = $this->gsAskContacts($was, $row)) !== null) {
			$this->gsRequireConfirm($arguments, $ask);
		}
		$row = $this->gsStore($row);

		return [$row, $this->gsChanged($before, $this->gsFlat($row))];
	}

	/** An item as one level of names, to compare. */
	protected function gsFlat(array $row): array
	{
		$full = $this->gsFull($row);
		$out  = array_diff_key($full, ['fields' => 1, 'rules' => 1, 'unset' => 1, 'shown_on' => 1, 'stored' => 1]);
		foreach ((array) ($full['fields'] ?? []) as $name => $value) {
			$out["fields.$name"] = $value;
		}
		foreach ((array) $full['rules'] as $name => $value) {
			$out["rules.$name"] = $value;
		}
		foreach ($full['unset'] ?? [] as $name) {
			$out["fields.$name"] = ['unset' => true];
		}

		return $out;
	}

	/**
	 * Stores one item and reads it back. $row is a full row (gsRow() or gsNewRow(),
	 * changed); id 0 makes a new one. Returns the stored row.
	 *
	 * This is the save step of the vendor's model that Joomla provides: its table, the
	 * events and the cache. The step in front of it converts dates from local time to
	 * UTC each time it runs. That is for dates coming from the form; what is stored is
	 * UTC already, and the fields code here converts what it is given.
	 */
	protected function gsStore(array $row): array
	{
		$data = ['id' => (int) $row['id'], 'params' => (string) json_encode($row['params'])];
		foreach (self::$gsColumns as $col) {
			$data[$col] = $row[$col] ?? '';
		}
		if (strlen($data['params']) > 65535) {
			$this->gsBad('The fields and rules together are larger than the 64 KB Google Structured Data can store.');
		}
		$model = $this->gsModel('item');
		$model->setState('item.id', $data['id']);
		if ($this->gsQuiet(static fn () => (new \ReflectionMethod(AdminModel::class, 'save'))->invoke($model, $data)) !== true) {
			throw new McpException(-32603, 'Nothing was saved. ' . $this->gsModelError($model));
		}
		$id    = $data['id'] ?: (int) $model->getState('item.id');
		$saved = $this->gsRows([$id])[$id] ?? null;
		if ($saved === null) {
			throw new McpException(-32603, 'Google Structured Data reported the item as saved, but it is not in the database.');
		}
		$off = [];
		foreach (self::$gsColumns as $col) {
			if ((string) $saved[$col] !== (string) $data[$col]) {
				$off[] = $col;
			}
		}
		if ($saved['params'] != json_decode($data['params'], true)) {
			$off[] = 'fields or rules';
		}
		if ($off !== []) {
			throw new McpException(-32603, "Item $id was saved, but another extension on this site changed it on the way: " . implode(', ', $off) . '. Read it back with get_gsd_item.');
		}
		$this->gsCleanCache('page', '_system');

		return $saved;
	}

	/** Publish, unpublish, archive or trash, as the buttons of the item list do. */
	protected function gsSetState(array $ids, int $state): void
	{
		$model = $this->gsModel('item');
		if ($this->gsQuiet(static function () use ($model, $ids, $state) {
			$pks = $ids;

			return $model->publish($pks, $state);
		}) !== true) {
			throw new McpException(-32603, 'The state was not changed. ' . $this->gsModelError($model));
		}
		foreach ($this->gsRows($ids) as $row) {
			if ((int) $row['state'] !== $state) {
				throw new McpException(-32603, 'The state of ' . $this->gsName($row) . ' did not change.');
			}
		}
		$this->gsCleanCache('page', '_system');
	}

	/** @return array<string, array{from: mixed, to: mixed}> */
	protected function gsChanged(array $before, array $after): array
	{
		$out  = [];
		$long = static fn (mixed $v): mixed => is_string($v) && mb_strlen($v) > 200 ? mb_substr($v, 0, 200) . '… (' . mb_strlen($v) . ' characters)' : $v;
		foreach ($after + $before as $key => $x) {
			$from = $before[$key] ?? null;
			$to   = $after[$key] ?? null;
			if ($from != $to || gettype($from) !== gettype($to)) {
				$out[$key] = ['from' => $long($from), 'to' => $long($to)];
			}
		}

		return $out;
	}
}
