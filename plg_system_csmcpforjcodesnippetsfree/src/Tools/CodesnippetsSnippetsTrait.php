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
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\MVC\Model\AdminModel;

/**
 * Snippet rows: reading, saving through Code Snippets' own model, its places,
 * categories and access levels, and who uses whom.
 */
trait CodesnippetsSnippetsTrait
{
	/** The columns a save sends, besides id, params and publishing_rules. */
	private static array $csColumns = ['title', 'alias', 'code', 'code_type', 'insertion_method', 'location', 'state', 'catid', 'access', 'language', 'note'];

	protected static array $csStates = [1 => 'published', 0 => 'unpublished', 2 => 'archived', -2 => 'trashed', -3 => 'auto-disabled'];

	protected static array $csTypes = [
		'html'     => 'HTML',
		'text'     => 'Text',
		'css'      => 'CSS',
		'css_file' => 'CSS files',
		'js'       => 'JavaScript',
		'js_file'  => 'JavaScript files',
		'php'      => 'PHP',
	];

	/** Types with a shortcode; the others only go to a place. */
	protected static array $csShortcodeTypes = ['html', 'text', 'php'];

	/** Where a snippet can run; %d is the paragraph. */
	protected static array $csPlaceNames = [
		'site_header'              => 'in the head of the pages of the site',
		'site_body'                => 'at the start of the body of the pages of the site',
		'site_footer'              => 'at the end of the body of the pages of the site',
		'admin_header'             => 'in the head of the pages of the administrator',
		'admin_body'               => 'at the start of the body of the pages of the administrator',
		'admin_footer'             => 'at the end of the body of the pages of the administrator',
		'after_article_title'      => 'after the title of articles',
		'before_article_content'   => 'before the text of articles',
		'after_article_content'    => 'after the text of articles',
		'before_article_paragraph' => 'before paragraph %d of articles (in shorter ones at the start)',
		'after_article_paragraph'  => 'after paragraph %d of articles (in shorter ones at the end)',
		'pageload'                 => 'each time a page of the site loads',
		'admin_pageload'           => 'each time a page of the administrator loads',
		'all_pageload'             => 'each time a page of the site or of the administrator loads',
	];

	// ------------------------------------------------------------------ reading

	/** The row, with params and publishing_rules decoded. */
	protected function csRow(int $id): array
	{
		$rows = $this->csRows([$id]);
		if ($rows === []) {
			$this->csBad("There is no snippet $id. list_code_snippets shows the ids.");
		}

		return $rows[$id];
	}

	/**
	 * All snippets, read once per call; csStore() and csSetState() keep them up to date.
	 *
	 * @return array<int, array>
	 */
	protected function csAll(): array
	{
		return $this->csMemo['all'] ??= $this->csRows();
	}

	/**
	 * Snippets as they are in the database now.
	 *
	 * @param  int[]|null $ids null for all
	 * @return array<int, array>
	 */
	protected function csRows(?array $ids = null): array
	{
		$db = $this->db;
		$q  = $db->getQuery(true)->select('*')->from($db->quoteName('#__tassos_codesnippets'))->order($db->quoteName('id'));
		if ($ids !== null) {
			$q->whereIn($db->quoteName('id'), $ids === [] ? [0] : $ids);
		}
		$out = [];
		foreach ($db->setQuery($q)->loadAssocList() ?: [] as $row) {
			$params        = json_decode((string) ($row['params'] ?? ''), true);
			$rules         = json_decode((string) ($row['publishing_rules'] ?? ''), true);
			$row['params'] = is_array($params) ? $params : [];
			$row['publishing_rules'] = is_array($rules) && $rules !== [] ? $rules : '';
			foreach (['id', 'asset_id', 'state', 'catid', 'access', 'ordering', 'checked_out'] as $key) {
				$row[$key] = (int) $row[$key];
			}
			$row['code'] = (string) $row['code'];
			$out[$row['id']] = $row;
		}

		return $out;
	}

	/** Every id must exist. */
	protected function csRequireRows(array $ids): array
	{
		$rows    = $this->csRows($ids);
		$missing = array_diff($ids, array_keys($rows));
		if ($missing !== []) {
			$this->csBad('There is no snippet ' . implode(', ', $missing) . '. list_code_snippets shows the ids.');
		}

		return $rows;
	}

	/** For messages: the id, and the title as what it is, typed text. */
	protected function csName(array $row): string
	{
		return ((int) $row['id'] > 0 ? 'snippet ' . (int) $row['id'] : 'the new snippet') . ' ' . $this->csShow((string) $row['title']);
	}

	protected function csNames(array $rows): string
	{
		return implode(', ', array_map(fn ($r) => $this->csName($r), array_values($rows)));
	}

	/** What identifies a code without showing it. */
	protected function csPrint(string $code): array
	{
		return ['characters' => mb_strlen($code), 'lines' => $code === '' ? 0 : substr_count($code, "\n") + 1, 'sha256' => hash('sha256', $code)];
	}

	/** @return array<int, string> access level titles by id */
	protected function csLevels(): array
	{
		return $this->csMemo['levels'] ??= $this->db->setQuery($this->db->getQuery(true)->select($this->db->quoteName(['id', 'title']))->from($this->db->quoteName('#__viewlevels')))->loadAssocList('id', 'title') ?: [];
	}

	/** @return array<int, array> Code Snippets' categories in the order of their titles, with "rank" (the same for the same title) */
	protected function csCategories(): array
	{
		if (isset($this->csMemo['categories'])) {
			return $this->csMemo['categories'];
		}
		$db   = $this->db;
		$out  = [];
		$rank = 0;
		$last = null;
		foreach ($db->setQuery($db->getQuery(true)->select($db->quoteName(['id', 'title', 'alias', 'published']))->from($db->quoteName('#__categories'))
			->where($db->quoteName('extension') . ' = ' . $db->quote('com_tassoscodesnippets'))->order($db->quoteName('title')))->loadAssocList() ?: [] as $c) {
			$rank               += $last === $c['title'] ? 0 : 1;
			$last                = $c['title'];
			$out[(int) $c['id']] = $c + ['rank' => $rank];
		}

		return $this->csMemo['categories'] = $out;
	}

	/** One line per snippet, for lists. Never the code. */
	protected function csSummary(array $row, array $levels, array $categories): array
	{
		$conditions = (string) ($row['params']['display_conditions_type'] ?? '');

		return array_filter([
			'id'         => (int) $row['id'],
			'title'      => (string) $row['title'],
			'state'      => self::$csStates[$row['state']] ?? (string) $row['state'],
			'type'       => (string) $row['code_type'],
			'insertion'  => (string) $row['insertion_method'],
			'location'   => $row['insertion_method'] === 'shortcode' ? null : (string) $row['location'],
			'shortcode'  => $row['insertion_method'] === 'shortcode' ? '{tcs snippet.' . $row['alias'] . '}' : null,
			'shown_on'   => ['' => 'all pages', 'custom' => 'display conditions', 'mirror' => 'as snippet ' . (int) ($row['params']['mirror_snippet'] ?? 0)][$conditions] ?? 'unknown',
			'access'     => $levels[$row['access']] ?? 'missing access level ' . $row['access'],
			'language'   => $row['language'] === '*' ? null : (string) $row['language'],
			'category'   => $categories[$row['catid']]['title'] ?? 'missing category ' . $row['catid'],
			'ordering'   => (int) $row['ordering'],
			'characters' => $this->csMayTell($row) ? mb_strlen($row['code']) : null,
			'modified'   => $this->csDateOut($row['modified'] ?: $row['created']) ?: null,
			'note'       => (string) ($row['note'] ?? '') ?: null,
			'last_error' => (string) ($row['last_error_date'] ?? '') === '' ? null : 'yes, on ' . $this->csDateOut($row['last_error_date']),
		], static fn ($v) => $v !== null);
	}

	/** @return int[] ids of the Joomla tags on a snippet */
	protected function csTagIds(int $id): array
	{
		$db = $this->db;

		return $id === 0 ? [] : array_map('intval', $db->setQuery($db->getQuery(true)->select($db->quoteName('tag_id'))->from($db->quoteName('#__contentitem_tag_map'))
			->where($db->quoteName('type_alias') . ' = ' . $db->quote('com_tassoscodesnippets.snippet'))->where($db->quoteName('content_item_id') . ' = ' . $id)->order($db->quoteName('tag_id')))->loadColumn() ?: []);
	}

	// ------------------------------------------------------------------- places

	/** @return string[] the places this edition of Code Snippets offers for a type, from its own form */
	protected function csPlaces(string $type): array
	{
		if (isset($this->csMemo['places'][$type])) {
			return $this->csMemo['places'][$type];
		}
		$file = $this->csAdminPath() . '/forms/snippet_' . $type . '.xml';
		$xml  = isset(self::$csTypes[$type]) && is_file($file) ? simplexml_load_string((string) file_get_contents($file)) : false;
		if ($xml === false) {
			$this->csBad('This version of Code Snippets has no form for the type ' . $this->csShow($type) . '.');
		}

		return $this->csMemo['places'][$type] = array_values(array_filter(array_map(static fn ($o) => (string) $o['value'], $xml->xpath('//field[@name="location"]//option[@value]') ?: [])));
	}

	/** Does the installed edition have the code for this place? Without it the snippet never runs. */
	protected function csPlaceWorks(string $place): bool
	{
		return $this->csMemo['works'][$place] ??= preg_match('/^[a-z]+(_[a-z]+)*\z/', $place) === 1
			&& is_file($this->csAdminPath() . '/src/Location/' . str_replace(' ', '', ucwords(str_replace('_', ' ', $place))) . '.php');
	}

	protected function csPlaceText(array $row): string
	{
		if ($row['insertion_method'] === 'shortcode') {
			return 'wherever {tcs snippet.' . $row['alias'] . '} stands on a page of the site';
		}

		return sprintf(self::$csPlaceNames[$row['location']] ?? 'at the place ' . $this->csShow($row['location']), max(1, (int) ($row['params']['paragraph_number'] ?? 1)));
	}

	protected function csInAdmin(array $row): bool
	{
		return $row['insertion_method'] !== 'shortcode' && preg_match('/^(admin_|all_)/', (string) $row['location']) === 1;
	}

	// ------------------------------------------------------------- new snippets

	/** What Code Snippets' own form stores for a snippet nobody changed anything on, but not published. */
	protected function csNewRow(string $type): array
	{
		$places = $this->csPlaces($type);
		$params = ['display_conditions_type' => ''];
		if (in_array($type, ['html', 'text'], true)) {
			$params += ['content_prepare' => '0'] + ($this->csIsPro() ? ['paragraph_number' => '1'] : []);
		}
		$first = array_key_first($this->csCategories());

		return [
			'id'               => 0,
			'asset_id'         => 0,
			'title'            => '',
			'alias'            => '',
			'code'             => '',
			'code_type'        => $type,
			'insertion_method' => 'auto',
			'location'         => ['text' => 'site_body', 'php' => 'pageload'][$type] ?? $places[0],
			'params'           => $params,
			'publishing_rules' => '',
			'state'            => 0,
			'catid'            => $first ?? 0,
			'access'           => 1,
			'language'         => '*',
			'note'             => '',
			'ordering'         => 0,
			'checked_out'      => 0,
			'tags'             => [],
		];
	}

	/** The category a snippet goes to: an existing one of Code Snippets. */
	protected function csCategoryId(mixed $v, string $label): int
	{
		$id = $this->csInt($v, $label, 1);
		if (!isset(($all = $this->csCategories())[$id])) {
			$this->csBad("$label: Code Snippets has no category $id. Categories: " . implode(', ', array_map(fn ($c) => $c['id'] . ' ' . $this->csShow($c['title']), $all)) . '.');
		}

		return $id;
	}

	protected function csAccess(mixed $v, string $label): int
	{
		$id = $this->csInt($v, $label, 1);
		if (!isset(($all = $this->csLevels())[$id])) {
			$this->csBad("$label: there is no access level $id. Access levels: " . implode(', ', array_map(fn ($k, $t) => $k . ' ' . $this->csShow($t), array_keys($all), $all)) . '.');
		}

		return $id;
	}

	protected function csLanguage(mixed $v, string $label): string
	{
		$this->csMemo['languages'] ??= $this->db->setQuery($this->db->getQuery(true)->select($this->db->quoteName('lang_code'))->from($this->db->quoteName('#__languages')))->loadColumn() ?: [];

		return $this->csEnum($v, $label, ['*', ...$this->csMemo['languages']], '* means all languages.');
	}

	/** @return int[] */
	protected function csTagList(mixed $v, string $label): array
	{
		if ($v === []) {
			return [];
		}
		if (!is_array($v) || !array_is_list($v) || count($v) > 100) {
			$this->csBad("$label must be a list of Joomla tag ids, or [] for none.");
		}

		return $this->csExisting(array_values(array_unique($v, SORT_REGULAR)), $label, '#__tags', 'tag');
	}

	protected function csTitle(mixed $v, string $label): string
	{
		$v = $this->csPlain($v, $label);
		if ($v === '') {
			$this->csBad("$label cannot be empty.");
		}

		return $v;
	}

	/**
	 * An alias is the name in the shortcode, and the first snippet with it is the one
	 * that shows. Code Snippets keeps it unique per category only, so here it has to be
	 * unique on the whole site.
	 */
	protected function csAlias(mixed $v, string $label, int $id, array $rows): string
	{
		$v = $this->csPlain($v, $label);
		if ($v === '' || OutputFilter::stringURLSafe($v) !== $v || str_contains($v, '--')) {
			$this->csBad("$label takes small letters a to z, digits and single hyphens; got " . $this->csShow($v) . '.');
		}
		foreach ($rows as $row) {
			if ($row['id'] !== $id && strcasecmp((string) $row['alias'], $v) === 0) {
				$this->csBad("$label " . $this->csShow($v) . ' is taken by ' . $this->csName($row) . ' (' . (self::$csStates[$row['state']] ?? $row['state']) . '). Two snippets with one alias would share a shortcode.');
			}
		}

		return $v;
	}

	/** An alias nobody has yet, made from a title or another alias. */
	protected function csFreeAlias(string $from, array $rows): string
	{
		// Two hyphens would start the options in a shortcode.
		$base  = trim((string) preg_replace('/-{2,}/', '-', OutputFilter::stringURLSafe($from)), '-') ?: 'snippet';
		$base  = rtrim(mb_substr($base, 0, 240), '-');
		$taken = array_flip(array_map(static fn ($r) => strtolower((string) $r['alias']), $rows));
		$stem  = (string) preg_replace('/-\d+\z/', '', $base) ?: $base;
		for ($alias = $base, $n = 2; isset($taken[$alias]); $n++) {
			$alias = "$stem-$n";
		}

		return $alias;
	}

	// ------------------------------------------------------------------ writing

	protected function csModel(): AdminModel
	{
		return Factory::getApplication()->bootComponent('com_tassoscodesnippets')->getMVCFactory()->createModel('Snippet', 'Administrator', ['ignore_request' => true]);
	}

	/** Not while somebody has it open in the administrator. */
	protected function csCheckedOut(array $row): void
	{
		if ($row['checked_out'] !== 0 && $row['checked_out'] !== (int) ($this->csActor->id ?? 0)) {
			$this->csBad($this->csName($row) . ' is open for editing by user ' . $row['checked_out'] . '. Wait until that is closed, or check it in with checkin_items of MCP4J.');
		}
	}

	/**
	 * Stores one snippet and reads it back. $row is a full row (csRow() or csNewRow(),
	 * changed); id 0 makes a new one. "tags" is a list of tag ids; without it a snippet
	 * keeps the tags it has. Returns the stored row. csAskFirst() has to come before.
	 */
	protected function csStore(array $row): array
	{
		$this->csMustBeJudged();
		$this->csCheckedOut($row);
		$params = $row['params'];
		$params['display_conditions_type'] ??= '';
		$data = [
			'id'               => (int) $row['id'],
			'params'           => (string) json_encode($params),
			'publishing_rules' => $row['publishing_rules'] === '' ? '' : (string) json_encode($row['publishing_rules']),
			'tags'             => array_map('strval', $row['tags'] ?? $this->csTagIds((int) $row['id'])),
		];
		foreach (self::$csColumns as $col) {
			$data[$col] = $row[$col] ?? '';
		}
		foreach (['params' => 'The settings of the snippet', 'publishing_rules' => 'The display conditions'] as $col => $what) {
			if (strlen($data[$col]) > 65535) {
				$this->csBad("$what are larger than the 64 KB Code Snippets can store.");
			}
		}

		$model = $this->csModel();
		$ok    = $this->csQuiet(static fn () => $model->save($data));
		if ($ok !== true) {
			throw new McpException(-32603, 'Nothing was saved. ' . $this->csModelError($model));
		}
		$id = $data['id'] ?: (int) $model->getState($model->getName() . '.id');

		$saved = $this->csRows([$id])[$id] ?? null;
		if ($saved === null) {
			throw new McpException(-32603, 'Code Snippets reported the snippet as saved, but it is not in the database.');
		}
		$off = [];
		foreach (self::$csColumns as $col) {
			if ((string) $saved[$col] !== (string) $data[$col]) {
				$off[] = $col;
			}
		}
		foreach (['params' => $params, 'publishing_rules' => $row['publishing_rules']] as $col => $want) {
			if (json_encode($saved[$col]) !== json_encode($want === [] ? '' : $want) && $saved[$col] != $want) {
				$off[] = $col;
			}
		}
		$want = array_map('intval', $data['tags']);
		sort($want);
		if ($this->csTagIds($id) !== $want) {
			$off[] = 'tags';
		}
		if (isset($this->csMemo['all'])) {
			$this->csMemo['all'][$id] = $saved;
		}
		if ($off !== []) {
			throw new McpException(-32603, "Snippet $id was saved, but Code Snippets or another extension on this site changed it on the way: " . implode(', ', $off) . '. Read it back with get_code_snippet.');
		}

		return $saved;
	}

	protected function csModelError(object $model): string
	{
		$message = method_exists($model, 'getError') ? trim(strip_tags((string) $model->getError())) : '';

		return $message !== '' ? 'Joomla said: ' . $this->csShow($this->csShortPath($message)) : 'Code Snippets or another extension on this site refused it without a reason.';
	}

	/** Publish, unpublish, archive or trash, as the buttons of the snippet list do. */
	protected function csSetState(array $ids, int $state): void
	{
		$this->csMustBeJudged();
		$model = $this->csModel();
		if ($this->csQuiet(static function () use ($model, $ids, $state) {
			$pks = $ids;

			return $model->publish($pks, $state);
		}) !== true) {
			throw new McpException(-32603, 'The state was not changed for all of them. ' . $this->csModelError($model));
		}
		foreach ($this->csRows($ids) as $id => $row) {
			if (isset($this->csMemo['all'])) {
				$this->csMemo['all'][$id] = $row;
			}
			if ($row['state'] !== $state) {
				throw new McpException(-32603, 'The state of ' . $this->csName($row) . ' did not change.');
			}
		}
	}

	// -------------------------------------------------------------- who uses whom

	/** Snippets that call this one, or take their display conditions from it. */
	protected function csUsedBy(array $row, array $rows): array
	{
		$out = [];
		foreach ($rows as $other) {
			if ($other['id'] === $row['id'] || $other['state'] === -2) {
				continue;
			}
			if ($row['insertion_method'] === 'shortcode' && in_array(strtolower((string) $row['alias']), $this->csCalls($other['code']), true)) {
				$out[] = $this->csMayTell($other) ? $this->csName($other) . ' calls it with its shortcode' : 'a snippet with PHP code calls it with its shortcode (which one is shown to Super Users only)';
			}
			if (($other['params']['display_conditions_type'] ?? '') === 'mirror' && (int) ($other['params']['mirror_snippet'] ?? 0) === $row['id']) {
				$out[] = $this->csName($other) . ' uses its display conditions';
			}
		}

		return $out;
	}

	/** Parts of a snippet that only Code Snippets Pro has. */
	protected function csProOnly(array $row): array
	{
		$out = [];
		if ($row['insertion_method'] !== 'shortcode' && isset(self::$csPlaceNames[$row['location']]) && !in_array($row['location'], ['site_header', 'site_body', 'site_footer', 'pageload'], true)) {
			$out[] = 'the place ' . $row['location'];
		}
		$type = (string) ($row['params']['display_conditions_type'] ?? '');
		if ($type === 'mirror') {
			$out[] = 'display conditions taken from another snippet';
		} elseif ($type === 'custom') {
			foreach ($this->csRuleList($row['publishing_rules']) as $rule) {
				$name = (string) (is_scalar($rule['name'] ?? '') ? $rule['name'] ?? '' : '');
				if ($name !== '' && !in_array($name, self::$csFreeConditions, true)) {
					$out[] = 'the display condition ' . str_replace('\\', '/', $name);
				}
			}
		}
		foreach ($this->csMayTell($row) ? $this->csProTags((string) $row['code']) : [] as $tag) {
			$out[] = 'the smart tag ' . $tag;
		}

		return array_values(array_unique($out));
	}
}
