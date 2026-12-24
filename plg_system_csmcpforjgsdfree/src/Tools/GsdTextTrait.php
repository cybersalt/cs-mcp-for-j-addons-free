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
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;

/**
 * Text that ends up in the markup, and who may write what:
 *
 * - Ordinary fields: Google Structured Data strips and JSON-encodes them when a page
 *   shows. On top of that, HTML in them follows the account's Joomla text filters,
 *   and is refused, not trimmed, when those would take something out of it.
 *   Both are looked at a second time without the smart tags in them: a tag that comes
 *   out empty joins the text on both sides of it.
 *   A < that can't start a tag is text: gsLessThan() stores it so that pages show it,
 *   and the filters get the text without it.
 * - Custom code is printed as it is, so it needs an account whose text filters allow
 *   raw HTML.
 * - Smart tags ({user.name}, {querystring.x}) are worked out when a page shows, and
 *   again when what came out of one makes a new one. Everybody gets the sources the
 *   mapping list offers and a few harmless ones, each written in one exact way. All
 *   else with a brace in it is for Super Users: gsCheckTags() is the one place for that.
 */
trait GsdTextTrait
{
	/** The account this call acts for; set before a tool does anything. */
	protected ?User $gsActor = null;

	protected ?bool $gsRaw = null;

	/** The integration whose sources count for {gsd.…} in a text. */
	protected string $gsTagPlugin = 'content';

	/** What the mapping list of Google Structured Data offers besides its own gsd.… sources, and tags with a harmless value. */
	protected static array $gsSafeTags = [
		'url', 'user.id', 'user.name', 'user.firstname', 'user.lastname', 'user.login', 'user.email',
		'page.title', 'page.browsertitle', 'page.desc', 'page.keywords', 'page.lang', 'page.generator', 'site.email',
		'site.name', 'date', 'day', 'month', 'year', 'time',
	];

	protected function gsActorIsSuper(): bool
	{
		return $this->gsActor !== null && $this->gsIsSuperUser($this->gsActor);
	}

	/** Do this account's text filters let raw HTML through? */
	protected function gsMayRaw(): bool
	{
		if ($this->gsRaw === null) {
			$probe       = '<script>x()</script><iframe src="https://example.com/"></iframe><p onclick="x()">x</p>';
			$this->gsRaw = (string) ComponentHelper::filterText($probe) === $probe;
		}

		return $this->gsRaw;
	}

	/** Code that is printed on pages as it is. */
	protected function gsCode(mixed $v, string $label): string
	{
		$v = $this->gsString($v, $label);
		if (trim($v) === '') {
			return '';
		}
		if (!$this->gsMayRaw()) {
			throw new McpException(-32002, $this->gsNothing() . "$label is code that is printed on the site's pages as it is. The account this AI app acts for has text filters that do not allow raw HTML (Global Configuration, Text Filters), so it cannot save it.");
		}
		$this->gsCheckTags($v, $label);

		return $v;
	}

	/** A text for a field of the markup. */
	protected function gsText(mixed $v, string $label, int $max = 20000): string
	{
		$v    = (string) preg_replace('#<(br|hr)\s*/>#i', '<$1>', $this->gsString($v, $label, $max));
		$v    = $this->gsLessThan($v, $html);
		$seen = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		if (!$this->gsMayRaw()) {
			$plain = static fn (string $s): string => (string) preg_replace('#\s+|/(?=>)#', '', html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
			foreach (array_unique([$seen, $this->gsWithoutTags($html)]) as $text) {
				if (str_contains($text, '<') && $plain((string) ComponentHelper::filterText($text)) !== $plain($text)) {
					throw new McpException(-32002, $this->gsNothing() . "$label holds HTML that the text filters of the account this AI app acts for do not allow (scripts, iframes, event attributes or similar), as it stands or with its smart tags empty. Take it out, or use an account with other text filters (Global Configuration, Text Filters). Plain HTML must be complete, with attributes in double quotes: <a href=\"https://example.org/\">text</a>, <br>. A < that is no tag needs a number after it, as in \"< 5\"; before a word, write \"less than\".");
				}
			}
		}
		$this->gsCheckTags($v, $label);

		return $v;
	}

	/**
	 * Stores every < that can't start a tag as &lt; with a space after it. A page decodes the
	 * text and then takes the tags out, and only a < with a space after it stays then.
	 *
	 * What could be read as a tag in any way is left as it is, for the text filters: a < with a
	 * letter, a slash, ! or ? after it, also behind spaces, entities or smart tags, and
	 * everything after a < that is still open.
	 *
	 * @param string|null $html the same text without those <, which is what the text filters get
	 */
	protected function gsLessThan(string $v, ?string &$html = null): string
	{
		$html = $v;
		if (!preg_match_all('/<|&(?:lt|LT|#0*60|#[xX]0*3[cC]);/', $v, $found, PREG_OFFSET_CAPTURE)) {
			return $v;
		}
		$close = preg_match_all('/[>=]|&(?:gt|GT|equals|#0*6[12]|#[xX]0*3[dDeE]);/', $v, $m, PREG_OFFSET_CAPTURE) ? end($m[0])[1] : -1;
		$out   = $html = '';
		$from  = 0;
		$open  = null;
		foreach ($found[0] as [$sign, $at]) {
			$next = $at + strlen($sign);
			if (($open !== null && !str_contains(substr($v, $open, $at - $open), '>')) || !$this->gsNoTagStart(mb_strcut($v, $next, 240), strlen($v) - $next > 240, $close > $at)) {
				$open = $at;
				continue;
			}
			$open  = null;
			$text  = substr($v, $from, $at - $from);
			$gap   = $next < strlen($v) && !ctype_space($v[$next]) ? ' ' : '';
			$out  .= $text . '&lt;' . $gap;
			$html .= $text . ' ' . $gap;
			$from  = $next;
		}
		$html .= substr($v, $from);

		return $out . substr($v, $from);
	}

	/**
	 * Is a < in front of this text only a sign?
	 *
	 * @param string $rest  the text after it, or the start of that
	 * @param bool   $more  is there more text than this?
	 * @param bool   $close does a > or = follow somewhere?
	 */
	private function gsNoTagStart(string $rest, bool $more, bool $close): bool
	{
		$seen = $rest;
		for ($i = 0; $i < 9 && ($next = html_entity_decode($seen, ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== $seen; $i++) {
			$seen = $next;
		}
		foreach (array_unique([$seen, $this->gsWithoutTags($rest)]) as $text) {
			$after = (string) preg_replace('/^[\s\p{Z}\p{C}]+/u', '', $text);
			if ($more && strlen($after) < 60) {
				return false;
			}
			if ($after === '') {
				continue;
			}
			if (preg_match('#^[/!?<&\\\\]#', $after) === 1) {
				return false;
			}
			if (preg_match('/^(?:\{|(\p{L}[\w:.\-]*))/u', $after, $m) !== 1) {
				continue;
			}
			// A space and a word, as in "a < b": a sign as well, when nothing makes it look like a tag.
			if ($after === $text || $close || (isset($m[1]) && !$this->gsMayRaw() && !str_contains((string) ComponentHelper::filterText("<$m[1]>x</$m[1]>"), "<$m[1]"))) {
				return false;
			}
		}

		return true;
	}

	/** The text as it reads when every {…} in it comes out empty; tags and entities that only come up then count too. */
	protected function gsWithoutTags(string $v): string
	{
		if (strpbrk(html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), '{}') === false) {
			return html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}
		do {
			$was = $v;
			$v   = (string) preg_replace('/\{[^{}]*\}/', '', html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		} while ($v !== $was);

		return $v;
	}

	/**
	 * The one check of smart tags, for every text, code and field.
	 *
	 * A Super User may write any tag; a {gsd.…} the integration does not have is refused
	 * for them as well, because it prints nothing. For everybody else a known tag goes
	 * through in its one exact form, and any brace that is left after that is refused.
	 */
	protected function gsCheckTags(string $text, string $label): void
	{
		$seen = $text;
		for ($i = 0; $i < 9 && ($more = html_entity_decode($seen, ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== $seen; $i++) {
			$seen = $more;
		}
		if (strpbrk($seen, '{}') === false) {
			return;
		}
		$sources = $this->gsSources($this->gsTagPlugin);
		if ($this->gsActorIsSuper()) {
			preg_match_all('/\{\s*(gsd\.[^{}]*)\}/i', $seen, $m);
			foreach ($m[1] as $name) {
				if (!isset($sources[$name])) {
					$this->gsUnknownTag($name, $label);
				}
			}

			return;
		}
		$left = (string) preg_replace_callback('/\{([^{}]*)\}/', static function (array $m) use ($sources): string {
			$ok = in_array($m[1], self::$gsSafeTags, true)
				|| (str_starts_with($m[1], 'gsd.') && isset($sources[$m[1]]))
				|| preg_match('#^date --format=(?!.*--)[\w :.,/\\\\-]{1,40}\z#', $m[1]) === 1;

			return $ok ? '' : $m[0];
		}, $seen);
		if (preg_match('/[{}]/', $left, $at, PREG_OFFSET_CAPTURE) !== 1) {
			return;
		}
		if (preg_match('/^\{(gsd\.[\w.\-]+)\}[^{}]*\z/', substr($left, $at[0][1]), $m) === 1) {
			$this->gsUnknownTag($m[1], $label);
		}
		$this->gsRefuseTag(mb_substr(mb_strcut($left, $at[0][1]), 0, 60), $label);
	}

	/** An item's stored texts, through the same check: a copy is a new text of the account that makes it. */
	protected function gsCheckStoredTags(array $row): void
	{
		if ($this->gsActorIsSuper()) {
			return;
		}
		$this->gsTagPlugin = (string) $row['plugin'];
		foreach ($this->gsUsedTexts($row) as $field => $texts) {
			foreach ($texts as $text) {
				$this->gsCheckTags($text, $this->gsName($row) . ', ' . $field . ',');
			}
		}
	}

	protected function gsUnknownTag(string $name, string $label): never
	{
		$this->gsBad("$label holds " . $this->gsShow('{' . $name . '}') . ", and the integration {$this->gsTagPlugin} has no source of that name. list_gsd_mapping_options shows the names, in small letters.");
	}

	protected function gsRefuseTag(string $tag, string $label): never
	{
		throw new McpException(-32002, $this->gsNothing() . "$label holds " . $this->gsShow($tag) . '. Everything with { or } in it needs a Super User account, except these smart tags, written exactly like this: the {gsd.…} sources list_gsd_mapping_options shows, {' . implode('}, {', self::$gsSafeTags) . '} and {date --format=Y-m-d} with a format of your own. The braces of JSON count as well.');
	}
}
