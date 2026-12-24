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
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;

/**
 * Text that ends up on a page, and who may write what:
 *
 * - HTML follows the account's Joomla text filters, and is refused, not trimmed,
 *   when those would take something out of it.
 * - CSS, JavaScript and raw attributes need an account whose text filters allow
 *   raw HTML.
 * - Tassos' framework works out {…} tags in some of the texts, on the server. Super
 *   Users may write any. Everyone else has a list: the tags in $acfSafeTags, and
 *   those a layout is made of (the file, the address, the article). Each in one exact
 *   form; every other curly brace is refused, so there is nothing to interpret here.
 * - A tag can come out empty, and then what stands before and after it meets. So the
 *   text filters and the other checks also run on the text with all tags taken out.
 */
trait AcfTextTrait
{
	/** The account this call acts for; set before a tool does anything. */
	protected ?User $acfActor = null;

	protected ?bool $acfRaw = null;

	/** Tags with a value nobody outside the administrator can set. */
	protected static array $acfSafeTags = [
		'date', 'day', 'month', 'year', 'time', 'randomid', 'site.name', 'site.email', 'site.url', 'user.id',
	];

	/** What a layout option is made of, per kind of layout. What follows a * names the list of its last parts. */
	protected static array $acfOwnTags = [
		'file'      => ['file.*file', 'acf.file.*file'],
		'address'   => ['address.*address'],
		'chained'   => ['field.*chained'],
		'articles'  => ['article.*article', 'acf.article.*article', 'acf.articles.index', 'acf.articles.total'],
		'countdown' => ['days', 'hours', 'minutes', 'seconds'],
		'folder'    => ['acf.item.id', 'acf.item.author_id', 'acf.item.alias', 'acf.item.cat_id', 'acf.item.cat_alias', 'acf.field.id', 'acf.file.filename', 'acf.file.extension', 'acf.file.basename', 'acf.file.index', 'acf.file.total'],
		'gallery'   => ['field.field_id', 'field.cat_id', 'field.cat_alias', 'field.item_id', 'field.item_alias', 'field.item_author_id', 'field.item_catid', 'field.item_catalias'],
	];

	protected static array $acfTagParts = [
		'file'    => ['index', 'total', 'name', 'basename', 'filename', 'ext', 'extension', 'path', 'url', 'size', 'title', 'description'],
		'article' => ['id', 'title', 'alias', 'link', 'introtext', 'fulltext', 'metadesc', 'metakey', 'catid', 'category_title', 'language', 'hits', 'featured', 'created', 'modified', 'publish_up', 'publish_down', 'created_by_alias'],
	];

	/** Layout tags that may stand inside an HTML tag: never a text that somebody typed. */
	protected static array $acfAttributeTags = [
		'acf.file.url', 'file.url', 'acf.file.index', 'file.index', 'acf.file.total', 'file.total', 'acf.file.size', 'file.size', 'acf.file.extension', 'file.extension',
		'acf.articles.index', 'acf.articles.total', 'article.id', 'article.link', 'article.alias', 'article.catid', 'acf.article.id', 'acf.article.link', 'acf.article.alias', 'acf.article.catid',
		'days', 'hours', 'minutes', 'seconds',
	];

	protected function acfActorIsSuper(): bool
	{
		return $this->acfActor !== null && $this->acfIsSuperUser($this->acfActor);
	}

	/** Do this account's text filters let raw HTML through? */
	protected function acfMayRaw(): bool
	{
		if ($this->acfRaw === null) {
			$probe       = '<script>x()</script><iframe src="https://example.com/"></iframe><p onclick="x()">x</p>';
			$this->acfRaw = (string) ComponentHelper::filterText($probe) === $probe;
		}

		return $this->acfRaw;
	}

	protected function acfRequireRaw(string $label): void
	{
		if (!$this->acfMayRaw()) {
			throw new McpException(-32002, $this->acfNothing() . "$label is code that runs on the site's pages. The account this AI app acts for has text filters that do not allow raw HTML (Global Configuration, Text Filters), so it cannot save it.");
		}
	}

	/** HTML. */
	protected function acfHtml(mixed $v, string $label, string $own = ''): string
	{
		$v = $this->acfString($v, $label);
		$this->acfCheckTags($v, $label, $own);
		if ($this->acfMayRaw()) {
			return $v;
		}
		if ($this->acfSpoiled($v) !== null) {
			// The filters rewrite harmless spellings too, so it gets one more try in the spelling they keep.
			$v = $this->acfOneSpelling($v);
			$this->acfCheckTags($v, $label, $own);
		}
		$bad = $this->acfSpoiled($v);
		if ($bad !== null) {
			throw new McpException(-32002, $this->acfNothing() . "$label holds HTML that the text filters of the account this AI app acts for do not allow (scripts, iframes, forms, event attributes or similar)" . ($bad === $v ? '' : ', once the tags in curly braces are filled in') . '. Take it out, or use an account with other text filters (Global Configuration, Text Filters). '
				. 'If it holds nothing of the kind: leave out comments (<!-- -->), write a < in the text as &lt; and every attribute as name="value".');
		}
		$this->acfNoTagInEntity($v, $label);
		$this->acfTagsInHtml($v, $label);

		return $v;
	}

	/** The form of the text, as it is or without its tags, that the text filters would change; null when they leave both alone. */
	private function acfSpoiled(string $v): ?string
	{
		$plain = static fn (string $s): string => (string) preg_replace('#\s+|/(?=>)#', '', $s);
		foreach (array_unique([$v, $this->acfTagsOut($v)]) as $text) {
			if ($plain((string) ComponentHelper::filterText($text)) !== $plain($text)) {
				return $text;
			}
		}

		return null;
	}

	/**
	 * The same HTML as the text filters write it: tags in small letters, every value in
	 * double quotes, <br /> for <br/>, and &lt; for a < that starts no tag. A tag that is
	 * not written cleanly stays as it is, so the filters decide about it.
	 */
	protected function acfOneSpelling(string $v): string
	{
		$name  = '[a-z][a-z0-9_:.-]*+';
		$value = '"[^"]*+"|\'[^\']*+\'|[^\s"\'=<>`]++';

		return preg_replace_callback("~<(/?)([a-z][a-z0-9]*+)((?:\s++$name(?:\s*+=\s*+(?:$value))?+)*+)\s*+(/?)>|<(?![a-z/!?{])~i", static function (array $m) use ($name, $value): string {
			if (!isset($m[2])) {
				return '&lt;';
			}
			preg_match_all("~($name)(?:\s*+=\s*+($value))?+~i", $m[3], $all, PREG_SET_ORDER);
			$out = '';
			foreach ($all as $one) {
				$is = $one[2] ?? null;
				// "a<b and c>d" is no tag with attributes, so a name alone counts only when HTML has it.
				if ($is === null && !preg_match('/^(?:allowfullscreen|autoplay|controls|default|download|hidden|ismap|itemscope|loop|muted|nowrap|open|playsinline|reversed|data-.+)$/iD', $one[1])) {
					return $m[0];
				}
				$is   = $is === null ? '' : ($is[0] === '"' || $is[0] === "'" ? substr($is, 1, -1) : $is);
				$out .= ' ' . strtolower($one[1]) . '="' . strtr($is, ['"' => '&quot;', '<' => '&lt;']) . '"';
			}

			return '<' . $m[1] . strtolower($m[2]) . $out . ($m[4] === '' ? '' : ' /') . '>';
		}, $v) ?? $v;
	}

	/** The text as it is when every tag comes out empty. */
	protected function acfTagsOut(string $text): string
	{
		do {
			$text = (string) preg_replace('/\{[^{}]*\}/', '', $text, -1, $n);
		} while ($n > 0);

		return $text;
	}

	/** "&#1{day};" would be another character every day. */
	protected function acfNoTagInEntity(string $v, string $label): void
	{
		if (preg_match('/&#?\w*\{[^{}]*\}?/', $v, $m)) {
			throw new McpException(-32002, $this->acfNothing() . "$label has " . $this->acfShow($m[0]) . ', a tag right after an & sign or inside a character code. Put a space between them, or write the sign as &amp;.');
		}
	}

	/**
	 * Where a tag may stand inside an HTML tag: in a quoted attribute, and only the tags
	 * that give an address, an id or a number. What an author writes in a title or a city
	 * is not checked for such a place. In an address, a tag may not decide what kind of
	 * address it is or which site it leads to, unless it is an address itself.
	 */
	private function acfTagsInHtml(string $v, string $label): void
	{
		$refuse = function (string $tag, string $why) use ($label): never {
			throw new McpException(-32002, $this->acfNothing() . "$label has " . $this->acfShow($tag) . " $why The text filters of the account this AI app acts for do not allow code, and this could become code.");
		};
		preg_match_all('/<(?:"[^"]*"|\'[^\']*\'|[^"\'>])*+(?:["\'].*)?/s', $v, $html);
		foreach (preg_grep('/\{/', $html[0]) as $one) {
			preg_match_all('/\{([^{}]*)\}/', $one, $m);
			foreach ($m[1] as $inside) {
				if (!in_array(strtolower(trim($inside)), [...self::$acfSafeTags, ...self::$acfAttributeTags], true)) {
					$refuse('{' . trim($inside) . '}', 'inside an HTML tag. There it can use {' . implode('}, {', self::$acfAttributeTags) . '}; the others go between tags.');
				}
			}
			if (preg_match('/\{[^{}]*\}?/', (string) preg_replace('/=\s*(?:"[^"]*"|\'[^\']*\')/', ' ', $one), $m)) {
				$refuse($m[0], 'inside an HTML tag, outside a quoted attribute. Write it as in class="item-{acf.file.index}".');
			}
			preg_match_all('/([^\s"\'=<>\/]+)\s*=\s*("[^"]*"|\'[^\']*\')/', $one, $pairs, PREG_SET_ORDER);
			foreach ($pairs as [, $name, $value]) {
				if (preg_match('/(?:href|src|action|background|cite|poster|data|longdesc)$/i', $name)) {
					$this->acfTagsInAddress(substr($value, 1, -1), $refuse);
				}
			}
		}
	}

	private function acfTagsInAddress(string $address, \Closure $refuse): void
	{
		$address = (string) preg_replace('/[\s\x00-\x20]+/', '', html_entity_decode($address, ENT_QUOTES | ENT_HTML5));
		if (!preg_match('/^([^{]*)(\{[^{}]*\})/', $address, $m)) {
			return;
		}
		[, $before, $tag] = $m;
		$bad = $before === ''
			? !in_array($tag, ['{acf.file.url}', '{file.url}', '{article.link}', '{acf.article.link}', '{site.url}'], true)
			: strpbrk($before, '/?#:') === false || preg_match('~^(?:(?!mailto:|tel:)[a-z][a-z0-9+.-]*:)?[/\\\\]*$~i', $before);
		if ($bad) {
			$refuse($tag, 'at the start of an address. An address can start with {acf.file.url}, {article.link} or {site.url}, or with a fixed part, such as https://example.com/{user.id} or images/{user.id}.jpg.');
		}
	}

	/** CSS, or a line of JavaScript. */
	protected function acfCode(mixed $v, string $label, bool $css): string
	{
		$v = $this->acfString($v, $label);
		if ($v === '') {
			return $v;
		}
		$this->acfRequireRaw($label);
		$css && !$this->acfActorIsSuper() ? $this->acfCheckCss($v, $label) : $this->acfCheckTags($v, $label);

		return $v;
	}

	/** One line of plain text that is shown on the page. */
	protected function acfLabel(mixed $v, string $label, int $max = 255): string
	{
		$v = $this->acfPlain($v, $label, $max);
		$this->acfCheckTags($v, $label);
		$this->acfNoBreakout($v, $label);

		return $v;
	}

	/** Plain text that may have several lines. The vendor's own forms take HTML out of these. */
	protected function acfLines(mixed $v, string $label, int $max = 2000): string
	{
		$v = $this->acfPlain($v, $label, $max, true);
		$this->acfCheckTags($v, $label);
		$this->acfNoBreakout($v, $label);

		return $v;
	}

	protected function acfCheckTags(string $text, string $label, string $own = ''): void
	{
		// These tags are filled in again and again until none is left, so a value that names one keeps the page busy for ever.
		if ($own === '' && preg_match('/\{\s*(?:(?:acf\.)?(?:file|address)\.|field\.\d)[^{}]*\}?/i', $text, $m)) {
			$this->acfBad("$label holds " . $this->acfShow($m[0]) . ', a tag of the custom layouts. In a value it would ask for itself without end and the page would not load. It belongs in the layout option of the field.');
		}
		if ($this->acfActorIsSuper()) {
			return;
		}
		if (stripos($text, 'SmartTags Skip') !== false) {
			$this->acfRefuseTag('SmartTags Skip', $label, $own);
		}
		if (preg_match('/\{[^{}]*\}?|\}/', $this->acfWithoutTags($text, $own), $m)) {
			$this->acfRefuseTag(str_replace("\x01", '…', $m[0]), $label, $own);
		}
	}

	/** @return string[] the tags everyone may write, with their braces */
	protected function acfAllowedTags(string $own = ''): array
	{
		$names = self::$acfSafeTags;
		foreach (self::$acfOwnTags[$own] ?? [] as $name) {
			if (!str_contains($name, '*')) {
				$names[] = $name;
				continue;
			}
			[$group, $list] = explode('*', $name);
			if ($list === 'address') {
				foreach ([...self::$acfAddressParts, 'latitude', 'longitude', 'coordinates'] as $part) {
					array_push($names, $group . $part, "$group$part.label");
				}
				$names[] = $group . 'map';
			} elseif ($list === 'chained') {
				foreach (range(1, 20) as $n) {
					array_push($names, "$group$n.label", "$group$n.value");
				}
			} else {
				foreach (self::$acfTagParts[$list] as $part) {
					$names[] = $group . $part;
				}
			}
		}

		return array_map(static fn ($name) => '{' . $name . '}', $names);
	}

	/** The text as it is when every allowed tag comes out empty; what meets then can be one again. */
	protected function acfAllowedOut(string $text): string
	{
		do {
			$text = str_replace($this->acfAllowedTags(), '', $text, $n);
		} while ($n > 0);

		return $text;
	}

	/** The text with a mark where an allowed tag was. Two halves of a tag cannot meet over it. */
	protected function acfWithoutTags(string $text, string $own = ''): string
	{
		return str_replace($this->acfAllowedTags($own), "\x01", $text);
	}

	/** CSS, with a mark where its tags are and once more with the tags taken out. */
	protected function acfCheckCss(string $css, string $label): void
	{
		foreach (array_unique([$this->acfWithoutTags($css), $this->acfAllowedOut($css)]) as $text) {
			if (stripos($text, 'SmartTags Skip') !== false) {
				$this->acfRefuseTag('SmartTags Skip', $label);
			}
			$this->acfCheckBraces($text, $label);
		}
	}

	/** In CSS a pair of braces is fine when it holds rules, or property: value pairs and nothing else. */
	private function acfCheckBraces(string $rest, string $label): void
	{
		if (preg_match('#/\*(?:(?!\*/).)*[{}].*?\*/#s', $rest)) {
			$this->acfBad("$label has a curly brace inside a comment. Take it out of there.");
		}
		$pair = '(?!if)-{0,2}[a-z][\w-]*\s*:[^;{}\x02]*';
		// Comments, quoted texts and url(…) without braces cannot hold a tag; a ; or : in them would only be in the way.
		$rest = (string) preg_replace(['#/\*.*?\*/#s', '#"[^"{}\r\n]*"|\'[^\'{}\r\n]*\'#', '#url\([^(){}]*\)#i'], [' ', '"x"', 'url(x)'], $rest);
		do {
			$rest = (string) preg_replace_callback('/\{([^{}]*)\}/', function (array $m) use ($label, $pair): string {
				// What stands before -- is read as a name, so there must be a property in front of it.
				$name = str_contains($m[1], '--') ? substr(strstr($m[1], '--', true), 0, -1) : '';
				$ok   = preg_match('/^(?:[^;{}\x02]*+\x02|\s*' . $pair . ';)*\s*(?:' . $pair . ')?$/iD', $m[1])
					&& ($name === '' || !ctype_alpha($m[1][0]) || str_contains($name, ':') || str_contains($name, "\x02"));
				if (!$ok) {
					$this->acfRefuseTag(str_replace(["\x01", "\x02"], '…', $m[0]), $label);
				}

				return "\x02";
			}, $rest, -1, $n);
		} while ($n > 0);
		if (strpbrk($rest, '{}') !== false) {
			$this->acfBad("$label has curly braces that do not come in pairs.");
		}
	}

	/** A custom layout can put a plain text inside an attribute, where a quote ends it and the rest becomes code. */
	protected function acfNoBreakout(string $v, string $label): void
	{
		if ($this->acfMayRaw()) {
			return;
		}
		$this->acfNoTagInEntity($v, $label);
		foreach (array_unique([$v, $this->acfTagsOut($v)]) as $text) {
			$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);
			if (preg_match('/["\'`].*=/su', $text) || preg_match('/^[\s\x{00A0}]*(javascript|vbscript|data)\s*:/iu', (string) preg_replace('/[\t\r\n]+/', '', $text))) {
				throw new McpException(-32002, $this->acfNothing() . "$label has a quote followed by an equals sign, or starts like a script address. In a layout that could become code, and the text filters of the account this AI app acts for do not allow code (Global Configuration, Text Filters). Use other words, or curly quotes.");
			}
		}
	}

	protected function acfRefuseTag(string $tag, string $label, string $own = ''): never
	{
		$may = $this->acfAllowedTags($own);
		throw new McpException(-32002, $this->acfNothing() . "$label holds " . $this->acfShow($tag) . '. Curly braces are for tags that are worked out on the page, and those need a Super User account, except for these, written exactly like this: ' . implode(', ', array_slice($may, 0, 40)) . (count($may) > 40 ? ' and so on' : '') . '.');
	}
}
