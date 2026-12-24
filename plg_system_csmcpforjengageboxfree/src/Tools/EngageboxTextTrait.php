<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;

/**
 * Text that ends up in a popup, and who may write what:
 *
 * - HTML follows the account's Joomla text filters, and is refused, not trimmed,
 *   when those would take something out of it.
 * - CSS, JavaScript and raw attributes need an account whose text filters allow
 *   raw HTML.
 * - EngageBox Pro works out {…} tags in the finished popup (the free edition only
 *   {eb.id}). Tags that are conditions, or that bring in text from a visitor or
 *   another place, are for Super Users; the ones in $ebSafeTags are for everyone.
 * - A popup's name can stand anywhere in the finished popup, also inside a script a
 *   Super User wrote. So without raw HTML a name is plain text that cannot end a quoted
 *   text, a line or a comment. {eb.id} and {eb.title} are the only tags EngageBox fills
 *   in from the popup itself; no other text of a popup comes out through a tag.
 * - A tag can come out empty. For an account without raw HTML a text is therefore
 *   judged as typed and again with every tag taken out, and an attribute or address
 *   holds only the tags of $ebSafeTags or $ebAddressTags. In the text between
 *   elements it may use tags of other extensions, such as {loadposition x}.
 * - PHP inside {if} is shown to Super Users only, wherever the text comes out.
 */
trait EngageboxTextTrait
{
	/** The account this call acts for; set before a tool does anything. */
	protected ?User $ebActor = null;

	private ?bool $ebRaw = null;

	/** What to say about names that were not stored as typed, by the stored name. */
	private array $ebRenamed = [];

	/** Smart tag groups of Tassos' framework and EngageBox. */
	private static array $ebTagGroups = [
		'acymailing', 'article', 'client', 'cookie', 'crawler', 'date', 'day', 'eb', 'geo', 'ip', 'language', 'menu', 'month',
		'page', 'post', 'querystring', 'randomid', 'referrer', 'site', 'smarttag', 'smarttags', 'time', 'url', 'user', 'widget', 'year',
	];

	/** Tags with a value that is a number, a date, or one that only the site's own configuration sets. */
	protected static array $ebSafeTags = [
		'eb.id', 'date', 'day', 'month', 'year', 'time', 'randomid', 'site.name', 'site.email', 'user.id',
	];

	/** Those of them that may stand for a part of an address. */
	protected static array $ebAddressTags = ['eb.id', 'user.id', 'date', 'day', 'month', 'year', 'time', 'randomid'];

	/** What an account below Super User reads instead of a text with PHP in it. */
	private static string $ebHiddenText = 'hidden: it holds PHP code, which is shown to Super Users only';

	protected function ebActorIsSuper(): bool
	{
		return $this->ebActor !== null && $this->ebIsSuperUser($this->ebActor);
	}

	/** Do this account's text filters let raw HTML through? */
	protected function ebMayRaw(): bool
	{
		if ($this->ebRaw === null) {
			$probe       = '<script>x()</script><iframe src="https://example.com/"></iframe><p onclick="x()">x</p>';
			$this->ebRaw = (string) ComponentHelper::filterText($probe) === $probe;
		}

		return $this->ebRaw;
	}

	protected function ebRequireRaw(string $label): void
	{
		if (!$this->ebMayRaw()) {
			throw new McpException(-32002, $this->ebNothing() . "$label is code that runs on the site's pages. The account this AI app acts for has text filters that do not allow raw HTML (Global Configuration, Text Filters), so it cannot save it.");
		}
	}

	/** Popup HTML. */
	protected function ebHtml(mixed $v, string $label): string
	{
		$v = $this->ebString($v, $label);
		if (!$this->ebMayRaw()) {
			$this->ebCheckFilters($v, $label);
		}
		$this->ebCheckTags($v, $label);
		if (!$this->ebMayRaw() && str_contains($v, '{')) {
			foreach ($this->ebWithoutTags($v) as $left) {
				$this->ebCheckFilters($left, $label, ' once its {…} tags come out empty');
			}
			$this->ebCheckPlaces($v, $label);
		}

		return $v;
	}

	private function ebCheckFilters(string $v, string $label, string $when = ''): void
	{
		$plain = static fn (string $s): string => (string) preg_replace('#\s+|/(?=>)#', '', $s);
		// The filter does not know <br/>, only <br> and <br />.
		$v = (string) preg_replace('#<([bh]r)/>#i', '<$1 />', $v);
		if ($plain((string) ComponentHelper::filterText($v)) !== $plain($v)) {
			throw new McpException(-32002, $this->ebNothing() . "$label holds HTML$when that the text filters of the account this AI app acts for do not allow (scripts, iframes, forms, event attributes or similar). Take it out, or use an account with other text filters (Global Configuration, Text Filters).");
		}
	}

	/**
	 * What is left of a text when its tags come out empty: each tag alone, and each one
	 * together with everything up to its closing tag.
	 *
	 * @return string[]
	 */
	private function ebWithoutTags(string $v): array
	{
		$out = static function (string $pattern, string $s): string {
			do {
				$s = preg_replace($pattern, '', $s, -1, $n) ?? throw new McpException(-32602, 'Nothing was changed. The text is too long to check its {…} tags.');
			} while ($n > 0);

			return $s;
		};
		$each = '/\{[^{}]*\}/';

		return array_unique([$out($each, $v), $out($each, $out('~\{([a-z][\w.-]*)[^{}]*\}(?:(?!\{/\1[\s}]).)*+\{/\1\s*\}~is', $v))]);
	}

	/** HTML with {…} tags in it: inside an element's own tag they stand in quoted attributes only, and only the harmless ones. */
	private function ebCheckPlaces(string $html, string $label): void
	{
		// An element is read here only when every browser reads it the same way.
		$value = '"[^"]*"|\'[^\']*\'|[^\s"\'=<>`{}]+';
		$attr  = '[^\s"\'<>/={}]+(?:\s*=\s*(?:' . $value . '))?';
		$left  = preg_match('~</?(?:textarea|title|xmp|noscript|noembed|noframes|plaintext|style|script|iframe)\b~i', $html) ? '<x' : preg_replace_callback(
			'~<[a-z][^\s<>/={}"\']*((?:[\s/]+' . $attr . ')*+)[\s/]*>|</[a-z][^\s<>/{}]*\s*>~i',
			function (array $m) use ($value, $label): string {
				preg_match_all('~([^\s"\'<>/={}]+)\s*=\s*(' . $value . ')~', $m[1] ?? '', $all, PREG_SET_ORDER);
				foreach ($all as [, $name, $v]) {
					$this->ebCheckAttribute($name, trim($v, $v[0] === '"' ? '"' : "'"), $label);
				}

				return '';
			},
			$html
		);
		if ($left === null || preg_match('~<[a-z/!?{]~i', $left)) {
			throw new McpException(-32002, $this->ebNothing() . "$label holds a {…} tag next to HTML that is not written plainly. The account this AI app acts for has text filters that do not allow raw HTML, so it can use {…} tags only in the text between elements and in attributes with quotes around the value, not in the name of an element or attribute, in comments or beside a loose <.");
		}
	}

	/** The value of one attribute, for an account without raw HTML. */
	protected function ebCheckAttribute(string $name, string $v, string $label): void
	{
		if (!str_contains($v, '{')) {
			return;
		}
		$name = strtolower($name);
		$text = preg_match('/^(title|alt|class|id|name|value|placeholder|label|width|height|rel|role|lang|for|headers|abbr|summary|aria-[a-z-]+|data-[a-z0-9_-]+)$/', $name) === 1;
		preg_match_all('/\{([^{}]*)\}/', $v, $m);
		$ok = array_diff(array_map('strtolower', $m[1]), $text ? self::$ebSafeTags : self::$ebAddressTags) === []
			&& strpbrk((string) preg_replace('/\{[^{}]*\}/', '', $v), '{}') === false
			&& !preg_match('/&#?[a-z0-9]*\{/i', $v)
			&& ($text || ($name === 'style' ? !preg_match('~url|[\\\\&@]|/\*~i', $v) : $this->ebTagsFitAddress($v)));
		if (!$ok) {
			throw new McpException(-32002, $this->ebNothing() . "$label holds " . $this->ebShow($v) . ' in an attribute or address. There, an account whose text filters do not allow raw HTML (Global Configuration, Text Filters) can use only {' . implode('}, {', self::$ebSafeTags) . '}, and in an address only {' . implode('}, {', self::$ebAddressTags) . '}, after the first part of its path or after its ?. Tags such as {loadposition x} belong in the text between elements.');
		}
	}

	/**
	 * May {…} tags stand where they do in this address? Not where they decide where it leads:
	 * not at its start, right after a first "/", in its scheme or its host.
	 */
	protected function ebTagsFitAddress(string $v): bool
	{
		$read = static fn (string $s): string => str_replace('\\', '/', (string) preg_replace('/[\s\p{C}]+/u', '', html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
		if (!str_contains($v, '{')) {
			return true;
		}
		$head  = $read((string) strstr($v, '{', true));
		$kind  = static fn (string $s): string => preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $s, $m) ? strtolower($m[1]) : '';
		$empty = $read((string) preg_replace('/\{[^{}]*\}/', '', $v));
		$full  = $read((string) preg_replace('/\{[^{}]*\}/', '1', $v));
		if ($kind($empty) !== $kind($full) || $kind($head) !== $kind($full)) {
			return false;
		}

		return preg_match('~^https?://[^/?#]+[/?#]~i', $head) === 1 || ($head !== '' && $head !== '/' && $kind($head) === '' && !str_contains($head, ':'));
	}

	/** CSS or JavaScript. */
	protected function ebCode(mixed $v, string $label): string
	{
		$v = $this->ebString($v, $label);
		if ($v === '') {
			return $v;
		}
		$this->ebRequireRaw($label);
		if ($this->ebIsPro() && !$this->ebActorIsSuper()) {
			$this->ebCheckCodeTags($v, $label);
		}

		return $v;
	}

	/**
	 * A popup's name. {eb.title} puts it anywhere in its popup: between elements, in an
	 * attribute, in an address, between the quotes of a script or in a comment. For an account
	 * without raw HTML it therefore has to be plain text in each of those. Its character codes
	 * are read first, the way a browser reads them, a straight single quote becomes ’, and
	 * whatever could end a quoted text, a line or a comment is refused. Where somebody puts
	 * {eb.title} in code without quotes around it, no name can be safe and still be readable.
	 *
	 * @return string what was judged; store this, not what was typed
	 */
	protected function ebTitle(mixed $v, string $label): string
	{
		if ($this->ebMayRaw()) {
			return $this->ebLabel($v, $label, 50);
		}
		$typed = trim($this->ebString($v, $label));
		if (mb_strlen($typed) > 1000) {
			$this->ebString($typed, $label, 50); // too long, whatever its codes stand for
		}
		$read = $this->ebDecoded($typed);
		$name = $this->ebLabel(str_replace("'", '’', $read), $label, 50);
		$bad  = [];
		foreach ([$name, ...$this->ebWithoutTags($name)] as $s) {
			// In an address %27 is a quote as well.
			for ($url = $s; ($next = rawurldecode($url)) !== $url;) {
				$url = $next;
			}
			foreach ([
				'double quotes'                     => '/"/',
				'a quote written as a code'         => "/'/",
				'< or >'                            => '/[<>]/',
				'a backslash'                       => '/\\\\/',
				'a backtick'                        => '/`/',
				'${'                                => '/\$\{/',
				'*/'                                => '#\*/#',
				'a control character or line break' => '/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]|\xE2\x80[\xA8\xA9]/',
				'a character code'                  => '/&#(?:\d|x[0-9a-f])/i',
			] as $what => $pattern) {
				if (preg_match($pattern, $s) || preg_match($pattern, $url)) {
					$bad[$what] = $what;
				}
			}
			if (preg_match('#^((javascript|vbscript):|data:[^,]*/[^,]*,)#i', (string) preg_replace('/[\s\p{C}]+/u', '', $s))) {
				$bad['script'] = 'the start of a script address';
			}
		}
		preg_match_all('/\{([^{}]*)\}/', strtolower($name), $m);
		if (array_diff($m[1], self::$ebAddressTags) !== [] || preg_match('/[&%][#a-z0-9]*\{/i', $name)) {
			$bad['tag'] = 'a {…} tag other than {' . implode('}, {', self::$ebAddressTags) . '}, or one right after & or %';
		}
		if ($bad !== []) {
			throw new McpException(-32002, $this->ebNothing() . "$label holds " . implode(', ', $bad) . '; got ' . $this->ebShow($typed) . '. A name can come out inside an attribute or a script of the popup. The account this AI app acts for has text filters that do not allow raw HTML (Global Configuration, Text Filters), so its names are plain text. For quotes in a name, ’ “ and ” work.');
		}
		if ($name !== $typed) {
			$this->ebRenamed[$name] = 'The name is stored as ' . $this->ebShow($name) . ': ' . implode(', and ', array_filter([
				str_contains($read, "'") ? 'a straight single quote becomes ’ when the account has text filters that do not allow raw HTML' : '',
				$read !== $typed ? 'codes such as &amp; become the character they stand for' : '',
			])) . '.';
		}

		return $name;
	}

	/** Text with its character codes read until nothing changes, also the ones a browser takes without a semicolon. */
	private function ebDecoded(string $v): string
	{
		do {
			$was = $v;
			$v   = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			$v   = (string) preg_replace('/&(#[xX][0-9a-fA-F]++|#\d++|quot|QUOT|lt|LT|gt|GT|amp|AMP)(?!;)/', '&$1;', $v);
		} while ($v !== $was);

		return $v;
	}

	/** Text that someone typed, for an answer: PHP in it is for Super Users only. */
	protected function ebTyped(string $text): string
	{
		return $this->ebActorIsSuper() || !$this->ebHasPhp($text) ? $text : self::$ebHiddenText;
	}

	protected function ebHasPhp(string $text): bool
	{
		return preg_match('/\{\s*if[^}]*php/i', $text) === 1;
	}

	/** One line of plain text that is shown in the popup. */
	protected function ebLabel(mixed $v, string $label, int $max = 255): string
	{
		$v = $this->ebPlain($v, $label, $max);
		$this->ebCheckTags($v, $label);

		return $v;
	}

	protected function ebCheckTags(string $text, string $label): void
	{
		$this->ebCheckFreeTags($text, $label);
		if ($this->ebActorIsSuper()) {
			return;
		}
		if (stripos($text, 'SmartTags Skip') !== false) {
			$this->ebRefuseTag('SmartTags Skip', $label);
		}
		if (strpbrk($text, '{}') === false) {
			return;
		}
		if (!preg_match('/^[^{}]*+(?:\{[^{}]*+\}[^{}]*+)*+$/', $text)) {
			$this->ebBad("$label has curly braces that are nested or do not come in pairs. For CSS or JavaScript use custom_css and custom_js; a loose brace can be written as &#123; or &#125;.");
		}
		preg_match_all('/\{([^{}]*)\}/', $text, $m);
		foreach ($m[1] as $inside) {
			$tag = strtolower(trim($inside));
			if (preg_match('#^/?\s*if#', $tag)) {
				$this->ebRefuseTag('{' . trim($inside) . '}', $label);
			}
			if (preg_match('/^eb[a-z]/', $tag)) {
				$this->ebRequireRaw($label . ' with an {ebExpr} or {ebCountdown} tag');
			}
			$this->ebCheckTag($inside, $label);
		}
	}

	/**
	 * CSS and JavaScript have braces of their own, so nested ones are fine there. EngageBox fills in
	 * the innermost tag first and then looks again, so this takes them out from the inside, one layer
	 * at a time, and checks what each layer leaves behind.
	 */
	private function ebCheckCodeTags(string $text, string $label): void
	{
		if (stripos($text, 'SmartTags Skip') !== false) {
			$this->ebRefuseTag('SmartTags Skip', $label);
		}
		do {
			$text = (string) preg_replace_callback('/\{([^{}]*)\}/', function (array $m) use ($label): string {
				if (preg_match('/^[a-z]/i', $m[1])) {
					$this->ebCheckTag($m[1], $label);
				}

				return '';
			}, $text, -1, $n);
		} while ($n > 0);
	}

	/** One tag, by what is between its braces: refused when it is a smart tag outside $ebSafeTags. */
	private function ebCheckTag(string $inside, string $label): void
	{
		$tag = strtolower(trim($inside));
		if (in_array($tag, self::$ebSafeTags, true)) {
			return;
		}
		// Options start at "--"; EngageBox also drops the character in front of that.
		$at     = strpos($tag, '--');
		$groups = [explode('.', $at === false ? $tag : substr($tag, 0, max(0, $at - 1)))[0]];
		if (preg_match('/^([a-z0-9_]+)(?=[\s.]|--|$)/', $tag, $m)) {
			$groups[] = $m[1];
		}
		if (array_intersect(array_map('trim', $groups), self::$ebTagGroups) !== []) {
			$this->ebRefuseTag('{' . trim($inside) . '}', $label);
		}
	}

	/** The free edition fills in {eb.id} only, and shows every other EngageBox tag as typed. */
	private function ebCheckFreeTags(string $text, string $label): void
	{
		if (!str_contains($text, '{') || $this->ebIsPro()
			|| !preg_match_all('#\{\s*(/?if[\s=}]|eb(?:expr|countdown)|(?:' . implode('|', self::$ebTagGroups) . ')(?:\.[a-z0-9_.-]+)?(?=[\s}]))#i', $text, $m)) {
			return;
		}
		foreach ($m[1] as $tag) {
			if (strtolower($tag) !== 'eb.id') {
				$this->ebBad("$label holds the tag " . $this->ebShow('{' . trim($tag, " \t\n\r=}") . '…}') . '. The free edition of EngageBox shows it as typed: only {eb.id} works there, the others need EngageBox Pro.');
			}
		}
	}

	private function ebRefuseTag(string $tag, string $label): never
	{
		throw new McpException(-32002, $this->ebNothing() . "$label holds " . $this->ebShow($tag) . '. {if} conditions, and smart tags that insert text from the visitor or from other content, need a Super User account. Other accounts can use {' . implode('}, {', self::$ebSafeTags) . '}.');
	}
}
