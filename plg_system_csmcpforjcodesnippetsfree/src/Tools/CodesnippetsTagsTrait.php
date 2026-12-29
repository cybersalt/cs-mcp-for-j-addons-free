<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;

/**
 * {tcs …} tags in a text: what each one calls, and whether it stands in the text of a
 * page or inside its markup.
 *
 * csTags() is the only place that takes a tag apart. It gives the name Code Snippets
 * itself arrives at, whatever stands around it (options, other white space, capitals).
 * Everything that has to know who calls whom asks it: the rights, the comparison of
 * what runs, the look for circles, health and the lists of uses.
 */
trait CodesnippetsTagsTrait
{
	/** So many shortcodes in snippets are followed for one answer. When there are more, all of them count as PHP code. */
	private static int $csFollow = 300000;

	/** So many tags in one text are taken apart, and from this length on so many braces. A text with more cannot be judged. */
	private static int $csTagLimit = 50000;
	private static int $csLongText = 500000;
	private static int $csBraceLimit = 100000;

	/** Where shortcodes in texts of the site are looked for. */
	protected static string $csSearched = 'articles, modules, categories, contacts, custom fields, news feeds, tags, menu items, banners, items of other extensions that have tags, and the settings of extensions, template styles and the site';
	protected static string $csNotSearched = 'template files, language files and overrides, and what other extensions store in tables of their own';

	/** Texts in the settings of a menu item that Joomla shows as HTML. */
	private static array $csTextKeys = ['categories_description', 'tag_list_description'];

	/** Elements whose content is not text of the page, or not only. */
	private static array $csRawElements = ['script', 'style', 'textarea', 'title', 'iframe', 'noembed', 'noframes', 'noscript', 'xmp', 'plaintext', 'svg', 'math'];

	/** The start of a tag, or a part of one that is whole once the {…} behind it is filled in or taken out. */
	private static string $csTagStart = '/\{tcs|\{(?:tc?)?(?=\{tcs)|\{(?=(?:\{[^{}]*+\})++t)|\{t(?=(?:\{[^{}]*+\})++c)|\{tc(?=(?:\{[^{}]*+\})++s)/i';

	/**
	 * Every {tcs in a text, and every start of one that is put together on the page.
	 *
	 * - raw: the tag as typed, up to its closing brace
	 * - at: where it starts
	 * - alias: the snippet it calls, or null
	 * - open: what is known so far of a name that is put together on the page, such as
	 *   {tcs snippet.{tcs …}}, when that can turn out to be a snippet; otherwise null
	 *
	 * @return array<int, array{raw: string, at: int, alias: ?string, open: ?string}>|null null when the text cannot be judged
	 */
	protected function csTags(string $text): ?array
	{
		if (!str_contains($text, '{')) {
			return [];
		}
		if (substr_count(strtolower($text), '{tcs') > self::$csTagLimit || (strlen($text) > self::$csLongText && substr_count($text, '{') > self::$csBraceLimit)
			|| preg_match_all(self::$csTagStart, $text, $m, PREG_OFFSET_CAPTURE) === false) {
			return null;
		}
		$out = [];
		foreach ($m[0] as [$start, $at]) {
			if (strlen($start) < 4) {
				$out[] = ['raw' => $start, 'at' => $at, 'alias' => null, 'open' => ''];
				continue;
			}
			$length = strcspn($text, '{}', $at + 4);
			$body   = substr($text, $at + 4, $length);
			$closed = ($text[$at + 4 + $length] ?? '') === '}';
			$tag    = ['raw' => $start . $body . ($closed ? '}' : ''), 'at' => $at, 'alias' => null, 'open' => null];
			// One character of any kind but a line feed, and then a letter; anything else is no tag.
			if (preg_match($closed ? '/^[^\n][a-z]/i' : '/^([^\n]([a-z]|\z)|\z)/i', $body) === 1) {
				$name = ltrim(ltrim('{tcs' . $body, '{tcs'));
				$name = $closed ? rtrim($name) : $name;
				// Options start at the first --, and the character in front of it belongs to them.
				$cut = strpos($name, '--');
				if ($cut !== false) {
					$name   = substr($name, 0, $cut - 1);
					$closed = true;
				}
				if ($closed) {
					$parts        = explode('.', strtolower($name), 2);
					$tag['alias'] = $parts[0] === 'snippet' ? $parts[1] ?? $parts[0] : null;
				} else {
					$name        = strtolower(rtrim($name));
					$tag['open'] = str_starts_with('snippet.', $name) || preg_match('/^snippet\.[a-z0-9_\x80-\xff-]*\z/', $name) === 1 ? $name : null;
				}
			}
			$out[] = $tag;
		}

		return $out;
	}

	/**
	 * Which tags stand inside a name that is put together: everything from an open name
	 * up to the brace that closes it, with whatever is between.
	 *
	 * @return bool[] for each tag
	 */
	private function csNested(string $text, array $tags): array
	{
		$out   = [];
		$until = -1;
		foreach ($tags as $n => $tag) {
			$out[$n] = $tag['at'] < $until;
			if ($tag['open'] === null || $out[$n]) {
				continue;
			}
			$until = $tag['at'] + strlen($tag['raw']);
			for ($deep = 1; $deep > 0; $until++) {
				$until += strcspn($text, '{}', $until);
				if (!isset($text[$until])) {
					break;
				}
				$deep += $text[$until] === '{' ? 1 : -1;
			}
		}

		return $out;
	}

	/**
	 * What a code calls, worked out once per call.
	 *
	 * @return array{calls: string[], open: bool, nested: string[], lost: bool} aliases it calls; is there a tag that may call one nobody can name before the page is made; aliases that become part of a name; can it not be judged
	 */
	private function csCallInfo(string $code): array
	{
		$key = md5($code);
		if (!isset($this->csMemo['calls'][$key])) {
			$tags = $this->csTags($code);
			$info = ['calls' => [], 'open' => $tags === null, 'nested' => [], 'lost' => $tags === null];
			$in   = $this->csNested($code, $tags ?? []);
			foreach ($tags ?? [] as $n => $tag) {
				$info['open'] = $info['open'] || $tag['open'] !== null;
				if ($tag['alias'] !== null) {
					$info['calls'][$tag['alias']] = true;
					if ($in[$n]) {
						$info['nested'][$tag['alias']] = true;
					}
				}
			}
			foreach (['calls', 'nested'] as $k) {
				$info[$k] = array_map('strval', array_keys($info[$k]));
			}
			$this->csMemo['calls'][$key] = $info;
		}

		return $this->csMemo['calls'][$key];
	}

	/** @return string[] aliases a code calls with {tcs snippet.alias}, options or not */
	protected function csCalls(string $code): array
	{
		return $this->csCallInfo($code)['calls'];
	}

	/** Is there a tag that may call a snippet nobody can name before the page is made? */
	protected function csCallsUnknown(string $code): bool
	{
		return $this->csCallInfo($code)['open'];
	}

	/**
	 * Why an alias leads to PHP code, also through other snippets, or null. What cannot
	 * be told for certain counts as PHP code.
	 */
	protected function csPhpBehind(string $alias, array $rows): ?string
	{
		foreach ($this->csMemo['php'] ?? [] as [$of, $found]) {
			if ($of === $rows) {
				return $found === null ? 'there are too many shortcodes in snippets to follow them all, which counts as PHP code' : $found[$alias] ?? null;
			}
		}
		// All of them in one go: first the ones that hold PHP, then whoever calls those.
		$found   = [];
		$callers = [];
		$steps   = 0;
		foreach ($rows as $row) {
			if ($row['insertion_method'] !== 'shortcode') {
				continue;
			}
			$own = strtolower((string) $row['alias']);
			if ($this->csHasPhp($row) || $this->csHasPhpRule($this->csResolved($row, $rows))) {
				$found[$own] ??= $this->csName($row) . ' holds PHP code';
			}
			$info = $this->csCallInfo($row['code']);
			if ($info['open']) {
				$found[$own] ??= $this->csName($row) . ' has a {tcs …} tag whose name is only known on the page, which counts as PHP code';
			}
			$steps += count($info['calls']);
			if ($steps > self::$csFollow) {
				$found = null;
				break;
			}
			foreach ($info['calls'] as $next) {
				$callers[$next][$own] = true;
			}
		}
		if ($found !== null) {
			$todo = array_keys($found);
			for ($i = 0; $i < count($todo); $i++) {
				foreach ($callers[$todo[$i]] ?? [] as $caller => $x) {
					if (!isset($found[$caller])) {
						$found[$caller] = $found[$todo[$i]];
						$todo[]         = $caller;
					}
				}
			}
		}
		$this->csMemo['php'] = [...array_slice($this->csMemo['php'] ?? [], -3), [$rows, $found]];

		return $this->csPhpBehind($alias, $rows);
	}

	/**
	 * Aliases whose text becomes part of the name another tag calls, in texts of the site
	 * or in snippets that run, also by way of other snippets. '*' when a text cannot be judged.
	 *
	 * @return array<string, true>
	 */
	protected function csNameParts(array $rows): array
	{
		$out  = $this->csUseIndex()['nested'] + ($this->csTextsLost() > 0 ? ['*' => true] : []);
		$next = [];
		foreach ($rows as $row) {
			if ($this->csRuns($row)) {
				$info = $this->csCallInfo($row['code']);
				$out += array_fill_keys($info['nested'], true) + ($info['lost'] ? ['*' => true] : []);
				if ($row['insertion_method'] === 'shortcode') {
					$next[strtolower((string) $row['alias'])][] = $info['calls'];
				}
			}
		}
		$todo = array_keys($out);
		for ($i = 0; $i < count($todo); $i++) {
			foreach ($next[$todo[$i]] ?? [] as $calls) {
				foreach ($calls as $alias) {
					if (!isset($out[$alias])) {
						$out[$alias] = true;
						$todo[]      = $alias;
					}
				}
			}
		}

		return $out;
	}

	// ------------------------------------------------------------ texts of the site

	/**
	 * Texts and settings of the site with the shortcode of an alias, by kind. They are
	 * named only for accounts that manage that kind of item and may see it; the others
	 * are only counted.
	 *
	 * @return array articles, modules and the other kinds that have some => number; in_markup; not_judged; items
	 */
	protected function csUses(string $alias, ?User $actor = null): array
	{
		$index = $this->csUseIndex();
		$found = $index['by'][strtolower($alias)] ?? [];
		$items = [];
		foreach ($actor === null ? [] : $found['items'] ?? [] as [$component, $access, $text]) {
			if ($component === null ? $this->csIsSuperUser($actor) : $actor->authorise('core.manage', $component) && ($access === null || $this->csIsSuperUser($actor) || in_array((int) $access, $actor->getAuthorisedViewLevels(), true))) {
				$items[] = $text;
			}
		}

		return array_merge(['articles' => 0, 'modules' => 0], $found['kinds'] ?? [], ['in_markup' => $found['in_markup'] ?? 0], $index['lost'] > 0 ? ['not_judged' => $index['lost']] : [], ['items' => array_slice($items, 0, 50)]);
	}

	/** "2 articles, 0 modules and 1 contacts" */
	protected function csUsesText(array $uses): string
	{
		unset($uses['in_markup'], $uses['items'], $uses['not_judged']);
		$parts = array_map(static fn ($k, $n) => $n . ' ' . str_replace('_', ' ', (string) $k), array_keys($uses), $uses);
		$last  = array_pop($parts);

		return implode(', ', $parts) . ' and ' . $last . ($this->csTextsLost() > 0 ? '; ' . $this->csTextsLost() . ' texts have too many tags or braces to judge' : '');
	}

	/** Does the shortcode stand anywhere but in plain text, or could it? */
	protected function csInMarkup(string $alias): bool
	{
		$alias = strtolower($alias);
		$index = $this->csUseIndex();
		foreach ($index['open'] as $open => $x) {
			if (str_starts_with("snippet.$alias", (string) $open) || str_starts_with((string) $open, "snippet.$alias")) {
				return true;
			}
		}

		return $index['lost'] > 0 || ($index['by'][$alias]['in_markup'] ?? 0) > 0;
	}

	/** Does the shortcode stand inside another {tcs …} tag of a text, so that it decides what that one calls, or could it? */
	protected function csInName(string $alias): bool
	{
		$index = $this->csUseIndex();

		return $index['lost'] > 0 || isset($index['nested'][strtolower($alias)]);
	}

	/** Texts of the site that are too long, or have too many braces, to judge the tags in them. */
	protected function csTextsLost(): int
	{
		return $this->csUseIndex()['lost'];
	}

	/**
	 * Where texts that end up on a page are stored: kind => table, id, title, component
	 * that manages it (a column when it starts with @), view level, columns with HTML,
	 * and columns that land in a title, an attribute or a script. Code Snippets fills in
	 * shortcodes in the texts Joomla hands to content plugins and in the finished page,
	 * so a title or a setting counts too.
	 */
	private static array $csTables = [
		'articles'      => ['article', '#__content', 'id', 'title', 'com_content', 'access', ['introtext', 'fulltext'], ['title', 'metadesc', 'metakey', 'created_by_alias', 'images', 'urls', 'attribs', 'metadata']],
		'modules'       => ['module', '#__modules', 'id', 'title', 'com_modules', 'access', ['content'], ['title', 'params']],
		'categories'    => ['category', '#__categories', 'id', 'title', '@extension', 'access', ['description'], ['title', 'metadesc', 'metakey', 'params', 'metadata']],
		'contacts'      => ['contact', '#__contact_details', 'id', 'name', 'com_contact', 'access', ['misc'], ['name', 'con_position', 'address', 'suburb', 'state', 'country', 'postcode', 'telephone', 'fax', 'mobile', 'webpage', 'image', 'metadesc', 'metakey', 'params', 'metadata']],
		'news_feeds'    => ['news feed', '#__newsfeeds', 'id', 'name', 'com_newsfeeds', 'access', ['description'], ['name', 'link', 'images', 'metadesc', 'metakey', 'params', 'metadata']],
		'tags'          => ['tag', '#__tags', 'id', 'title', 'com_tags', 'access', ['description'], ['title', 'images', 'urls', 'metadesc', 'metakey', 'params', 'metadata']],
		'menu_items'    => ['menu item', '#__menu', 'id', 'title', 'com_menus', 'access', [], ['title', 'link', 'img', 'params']],
		'banners'       => ['banner', '#__banners', 'id', 'name', 'com_banners', null, ['custombannercode', 'description'], ['name', 'clickurl', 'params']],
		'custom_fields' => ['custom field', '#__fields', 'id', 'title', '@context', 'access', ['default_value'], ['label', 'description', 'params', 'fieldparams']],
		'field_values'  => ['custom field', '#__fields_values', 'field_id', 'title', '@context', 'access', ['value'], []],
		'other_items'   => ['item', '#__ucm_content', 'core_content_id', 'core_title', '@core_type_alias', 'core_access', ['core_body'], ['core_title', 'core_images', 'core_urls', 'core_metadesc', 'core_metakey', 'core_metadata', 'core_params']],
		'extensions'    => ['settings of', '#__extensions', 'extension_id', 'name', null, null, [], ['params']],
		'template_styles' => ['template style', '#__template_styles', 'id', 'title', null, null, [], ['params']],
	];

	/** All shortcodes in texts of the site, looked up once per call. */
	private function csUseIndex(): array
	{
		if (isset($this->csMemo['uses'])) {
			return $this->csMemo['uses'];
		}
		$db  = $this->db;
		$out = ['by' => [], 'open' => [], 'nested' => [], 'lost' => 0];
		foreach (self::$csTables as $kind => [$word, $table, $id, $title, $component, $access, $html, $strict]) {
			$values = $kind === 'field_values';
			$like   = [];
			foreach ([...$html, ...$strict] as $column) {
				foreach (['{tcs', '{{', '{t{', '{tc{'] as $part) {
					$like[] = $db->quoteName("a.$column") . ' LIKE ' . $db->quote("%$part%");
				}
			}
			$from = str_starts_with((string) $component, '@') ? substr((string) $component, 1) : null;
			$get  = [...array_map(static fn ($c) => "a.$c", array_unique([...$html, ...$strict])), "a.$id AS cs_id", ($values ? 'f' : 'a') . ".$title AS cs_title"];
			$get  = [...$get, ...($access !== null ? [($values ? 'f' : 'a') . ".$access AS cs_access"] : []), ...($from !== null ? [($values ? 'f' : 'a') . ".$from AS cs_from"] : []), ...($values ? ['a.item_id AS cs_item'] : [])];
			$q    = $db->getQuery(true)->from($db->quoteName($table, 'a'))->where('(' . implode(' OR ', $like) . ')')->order($db->quoteName("a.$id"));
			foreach ($get as $column) {
				[$name, $as] = [...explode(' AS ', $column), null];
				$q->select($db->quoteName($name, $as));
			}
			if ($values) {
				$q->join('INNER', $db->quoteName('#__fields', 'f'), $db->quoteName('f.id') . ' = ' . $db->quoteName('a.field_id'));
			}
			if ($kind === 'other_items') {
				// What is a copy of something above, and the snippets themselves.
				$q->whereNotIn($db->quoteName('a.core_type_alias'), ['com_content.article', 'com_content.category', 'com_contact.contact', 'com_contact.category', 'com_newsfeeds.newsfeed', 'com_newsfeeds.category', 'com_banners.category', 'com_tags.tag', 'com_tassoscodesnippets.snippet'], \Joomla\Database\ParameterType::STRING);
			}
			foreach ($db->setQuery($q)->loadAssocList() ?: [] as $item) {
				$texts = [];
				foreach ([...$html, ...$strict] as $column) {
					$this->csTextsIn((string) $item[$column], !in_array($column, $html, true), $texts);
				}
				if ($kind === 'articles') {
					// Both parts stand on a page together, and the second one can also stand there alone.
					$texts[] = [$item['introtext'] . "\n" . $item['fulltext'], false];
				}
				$name = $kind === 'extensions' || $kind === 'template_styles' ? "$word " : "$word " . (int) $item['cs_id'] . ' ';
				$this->csIndexTexts($out, $values ? 'custom_fields' : $kind, $texts, [
					$component === null ? null : ($from === null ? $component : explode('.', (string) $item['cs_from'])[0]),
					$access === null ? null : $item['cs_access'],
					$name . $this->csShow((string) $item['cs_title']) . ($values ? ' of item ' . $this->csShow((string) $item['cs_item']) : ''),
				]);
			}
		}
		$app   = \Joomla\CMS\Factory::getApplication();
		$texts = [[(string) $app->get('offline_message', ''), false]];
		foreach (['sitename', 'MetaDesc', 'MetaAuthor', 'MetaRights'] as $key) {
			$texts[] = [(string) $app->get($key, ''), true];
		}
		$this->csIndexTexts($out, 'site_settings', $texts, [null, null, 'Global Configuration']);

		return $this->csMemo['uses'] = $out;
	}

	/** The texts in a stored value; JSON holds several, and there quotes would look different. */
	private function csTextsIn(string $value, bool $strict, array &$texts): void
	{
		if (!str_contains($value, '{')) {
			return;
		}
		$json = in_array($value[0], ['{', '['], true) ? json_decode($value, true) : null;
		if (!is_array($json)) {
			$texts[] = [$value, $strict];

			return;
		}
		array_walk_recursive($json, static function ($text, $key) use (&$texts, $strict) {
			if (is_string($text) && str_contains($text, '{')) {
				$texts[] = [$text, $strict && !in_array($key, self::$csTextKeys, true)];
			}
		});
	}

	/** Puts the shortcodes in the texts of one item into the index. */
	private function csIndexTexts(array &$out, string $kind, array $texts, array $item): void
	{
		$here = [];
		$lost = false;
		foreach ($texts as [$text, $strict]) {
			$tags = $this->csTags($text);
			if ($tags === null) {
				$lost = true;
				continue;
			}
			if ($tags === []) {
				continue;
			}
			$in   = $this->csNested($text, $tags);
			$free = $strict ? [] : $this->csInText($this->csScan($text), $tags);
			foreach ($tags as $n => $tag) {
				$inside = $strict || !$free[$n];
				if ($tag['alias'] !== null) {
					$here[$tag['alias']] = ($here[$tag['alias']] ?? false) || $inside;
					if ($in[$n]) {
						$out['nested'][$tag['alias']] = true;
					}
				} elseif ($tag['open'] !== null && $inside) {
					$out['open'][$tag['open']] = true;
				}
			}
		}
		$out['lost'] += $lost ? 1 : 0;
		foreach ($here as $alias => $inside) {
			$one = $out['by'][$alias] ?? ['kinds' => [], 'in_markup' => 0, 'items' => []];
			$one['kinds'][$kind] = ($one['kinds'][$kind] ?? 0) + 1;
			$one['in_markup']   += $inside ? 1 : 0;
			if ($one['kinds'][$kind] <= 50) {
				$one['items'][] = $item;
			}
			$out['by'][$alias] = $one;
		}
	}

	// --------------------------------------------------------------------- markup

	/**
	 * Which tags stand in text as a whole? Tags and parts are both in their order.
	 *
	 * @return bool[] for each tag
	 */
	private function csInText(array $scan, array $tags): array
	{
		$out = [];
		$n   = 0;
		foreach ($tags as $key => $tag) {
			$end = $tag['at'] + strlen($tag['raw']);
			while (isset($scan['text'][$n]) && $scan['text'][$n][1] < $end) {
				$n++;
			}
			$out[$key] = isset($scan['text'][$n]) && $scan['text'][$n][0] <= $tag['at'];
		}

		return $out;
	}

	/**
	 * Reads HTML the way a browser splits it: elements with their quoted attributes,
	 * comments, and content that is not text, such as in script and style. Whatever is
	 * left open, or could become an element, counts as markup.
	 *
	 * @return array{text: array<int, array{int, int}>, elements: string[]} the text parts as from and to, and every start and end tag
	 */
	private function csScan(string $html): array
	{
		$size = strlen($html);
		$out  = ['text' => [], 'elements' => []];
		$from = $at = 0;
		$ends = [];
		while (($lt = strpos($html, '<', $at)) !== false) {
			$next = $html[$lt + 1] ?? '';
			$end  = $next === '/';
			$char = $end ? $html[$lt + 2] ?? '' : $next;
			$to   = null;
			if ($next === '!' || $next === '?' || ($end && $char !== '' && preg_match('/[a-z{>]/i', $char) !== 1)) {
				$close = substr($html, $lt, 4) === '<!--' ? '/--!?>/' : '/>/';
				$to    = preg_match($close, $html, $m, PREG_OFFSET_CAPTURE, $lt + 2) === 1 ? $m[0][1] + strlen($m[0][0]) : $size;
			} elseif (preg_match('/[a-z{]/i', $char) === 1) {
				$to                = $this->csElementEnd($html, $lt + ($end ? 2 : 1));
				$element           = substr($html, $lt, $to - $lt);
				$out['elements'][] = $element;
				$name              = $end ? '' : strtolower(substr($element, 1, strcspn($element, " \t\n\r\f/>", 1)));
				if (in_array($name, self::$csRawElements, true)) {
					$to = $this->csRawEnd($html, $name, $to, $ends);
				}
			}
			if ($to === null) {
				$at = $lt + 1;
				continue;
			}
			$out['text'][] = [$from, $lt];
			$from          = $at = max($to, $lt + 1);
		}
		$out['text'][] = [$from, max($from, $size)];

		return $out;
	}

	/** The end of a start or end tag; $at is where its name starts. */
	private function csElementEnd(string $html, int $at): int
	{
		$size  = strlen($html);
		$space = " \t\n\r\f";
		$at   += strcspn($html, $space . '/>', $at);
		while ($at < $size) {
			$at += strspn($html, $space . '/', $at);
			if ($at >= $size) {
				break;
			}
			if ($html[$at] === '>') {
				return $at + 1;
			}
			$at    = min($size, $at + 1 + strcspn($html, $space . '/>=', $at + 1));
			$value = $at + strspn($html, $space, $at);
			if (($html[$value] ?? '') !== '=') {
				continue;
			}
			$value += 1 + strspn($html, $space, $value + 1);
			$quote  = $html[$value] ?? '';
			if ($quote === '"' || $quote === "'") {
				$close = strpos($html, $quote, $value + 1);
				$at    = $close === false ? $size : $close + 1;
			} else {
				$at = min($size, $value + strcspn($html, $space . '>', $value));
			}
		}

		return $size;
	}

	/**
	 * Where the content of script, style and the like ends.
	 *
	 * @param array $ends the end tags by name, looked up once per text
	 */
	private function csRawEnd(string $html, string $name, int $at, array &$ends): int
	{
		if ($name === 'plaintext') {
			return strlen($html);
		}
		if (!isset($ends[$name])) {
			$found       = preg_match_all('~</' . $name . '(?=[\s/>])~i', $html, $m, PREG_OFFSET_CAPTURE);
			$ends[$name] = $found === false ? [] : array_column($m[0], 1);
		}
		// The parts come in their order, so what lies in front of this one is not needed again.
		while ($ends[$name] !== [] && current($ends[$name]) !== false && current($ends[$name]) < $at) {
			next($ends[$name]);
		}
		$first = current($ends[$name]);
		if ($first === false) {
			return strlen($html);
		}
		$whole = in_array($name, ['svg', 'math'], true) || ($name === 'script' && str_contains(substr($html, $at, $first - $at), '<!--'));

		return $whole ? $ends[$name][count($ends[$name]) - 1] : $first;
	}

	/**
	 * The ways a text can come out on a page: as typed, with every {…} taken out until
	 * none is left, and both with entities decoded.
	 *
	 * @return array{typed: string[], empty: string[]} the one with its entities comes first
	 */
	private function csForms(string $text): array
	{
		$out  = [];
		$left = $this->csWithoutBraces($text);
		foreach (['typed' => $text, 'empty' => $left] as $form => $one) {
			$out[$form] = [$one];
			for ($i = 0; $i < 3 && ($plain = html_entity_decode($one, ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== $one; $i++) {
				$out[$form][] = $one = $plain;
			}
		}

		return $out;
	}

	/** A text without all {…} in it, also nested ones, in one go. */
	private function csWithoutBraces(string $text): string
	{
		$out  = [];
		$open = [];
		for ($at = 0, $size = strlen($text); $at < $size; $at++) {
			$length = strcspn($text, '{}', $at);
			if ($length > 0) {
				$out[] = substr($text, $at, $length);
				$at   += $length;
			}
			if ($at < $size && $text[$at] === '}' && $open !== []) {
				for ($n = count($out) - array_pop($open); $n > 0; $n--) {
					array_pop($out);
				}
			} elseif ($at < $size) {
				if ($text[$at] === '{') {
					$open[] = count($out);
				}
				$out[] = $text[$at];
			}
		}

		return implode('', $out);
	}

	/** Our own look at HTML from an account without raw HTML, next to Joomla's text filter. Returns what is in the way, '' when the text cannot be judged. */
	private function csRawPart(string $html): ?string
	{
		foreach (array_unique(array_merge(...array_values($this->csForms($html)))) as $one) {
			$found = preg_match('~<\s*+/?+\s*+(' . implode('|', self::$csRawNames) . ')(?![a-z0-9-])~i', $one, $m);
			$plain = preg_match_all('/<[a-z][^>]*+/i', $one, $all);
			if ($found !== 0 || $plain === false) {
				return $found === 1 ? '<' . strtolower($m[1]) . '>' : '';
			}
			// By our own reading of the elements, and by a plain one for the case that a browser reads them differently.
			foreach ([...$this->csScan($one)['elements'], ...$all[0]] as $element) {
				if (($found = preg_match('~[\s/"\'](on[a-z]++)\s*+=~i', $element, $m)) !== 0) {
					return $found === 1 ? strtolower($m[1]) : '';
				}
				$tight = preg_replace('/[\s\x00-\x20]++/', '', $element);
				if ($tight === null || ($found = preg_match('~(?:java|vb|live)script:|[="\'(,]data:~i', $tight, $m)) !== 0) {
					return $tight !== null && $found === 1 ? trim(strtolower($m[0]), '="\'(,') : '';
				}
			}
		}

		return null;
	}
}
