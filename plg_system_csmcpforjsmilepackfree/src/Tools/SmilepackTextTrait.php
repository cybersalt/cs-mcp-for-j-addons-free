<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;

/**
 * Text that ends up on a page, and who may write what:
 *
 * - HTML follows the account's Joomla text filters, and is refused, not trimmed,
 *   when those would take something out of it.
 * - Smile Pack fills in {sp TAG} in everything a module prints, and in the
 *   description, caption and watermark of a gallery also {TAG} without "sp".
 *   Tags that bring in text from a visitor or another place are for Super Users,
 *   and so is every other brace; the tags in $spSafeTags are for everyone.
 */
trait SmilepackTextTrait
{
	/** The account this call acts for; set before a tool does anything. */
	protected ?User $spActor = null;

	protected ?bool $spRaw = null;

	/** The groups the free edition does not fill in. */
	protected static array $spProTagGroups = ['acymailing', 'cookie', 'crawler', 'geo', 'post'];

	/** Tags with a value nobody outside the administrator can set. */
	protected static array $spSafeTags = [
		'date', 'day', 'month', 'year', 'time', 'randomid', 'site.name', 'site.email', 'site.url', 'user.id',
	];

	/** What a PayPal button fills in from its own settings. Not {this.product_name}: that is free text of the same account, and would get round the text filters inside an attribute. */
	protected static array $spOwnTags = ['{this.billing_amount}', '{this.currency}'];

	protected function spActorIsSuper(): bool
	{
		return $this->spActor !== null && $this->spIsSuperUser($this->spActor);
	}

	/** Do this account's text filters let raw HTML through? */
	protected function spMayRaw(): bool
	{
		if ($this->spRaw === null) {
			$probe       = '<script>x()</script><iframe src="https://example.com/"></iframe><p onclick="x()">x</p>';
			$this->spRaw = (string) ComponentHelper::filterText($probe) === $probe;
		}

		return $this->spRaw;
	}

	/** Were HTML comments taken out of a text in this call? The answer says so. */
	protected bool $spNoComments = false;

	/** HTML. $bare: the place also fills in {TAG} without "sp". */
	protected function spHtml(mixed $v, string $label, bool $bare = false, int $max = 60000): string
	{
		$v = $this->spString($v, $label, $max);
		if (!$this->spMayRaw()) {
			// A tag can come out empty and join the text on both sides, so the text is also read without the tags.
			$plain = static fn (string $s): string => (string) preg_replace('#\s+|/(?=>)#', '', $s);
			$same  = static fn (string $s): bool => $plain((string) ComponentHelper::filterText($s)) === $plain($s);
			$clean = fn (string $s): bool => $same($s) && $same($this->spWithoutTags($s));
			if (!$clean($v)) {
				// Perhaps only written in another way. What is stored passes the very same check.
				[$tidy, $comments] = $this->spTidyHtml($v);
				if (!$clean($tidy)) {
					throw new McpException(-32002, $this->spNothing() . "$label holds HTML that the text filters of the account this AI app acts for do not allow (scripts, style blocks, iframes, forms, event attributes, unknown tags or similar), or that is not written completely. Take that out, or use an account with other text filters (Global Configuration, Text Filters). If there is nothing of the kind in it: put attributes in double quotes with a space between them, without backslashes, close every tag with >, and write &lt; for a < that is text.");
				}
				$v                  = $this->spString($tidy, $label, $max);
				$this->spNoComments = $this->spNoComments || $comments;
			}
		}
		$this->spCheckTags($v, $label, $bare);
		if (!$this->spMayRaw() && $this->spTagInHtmlTag($v)) {
			throw new McpException(-32002, $this->spNothing() . "$label has a smart tag inside an HTML tag, such as in the address of a link. For accounts with text filters smart tags can only stand in the text between HTML tags. Write the address in full, or use an account without text filters.");
		}

		return $v;
	}

	/**
	 * The same HTML in the way Joomla's text filter writes it: attributes in lower case with
	 * double quotes and one space between them, <br /> with a space, &lt; for a < that is
	 * text, no comments. Whatever is not a complete tag stays as it is. This decides nothing:
	 * the result is checked like any other text.
	 *
	 * @return array{0: string, 1: bool} the text, and whether comments were taken out
	 */
	protected function spTidyHtml(string $html): array
	{
		// In these a < starts no tag, so there is nothing to even out.
		if (preg_match('~<(?:textarea|title|xmp|noscript|noembed|noframes|plaintext|template)~i', $html)) {
			return [$html, false];
		}
		$value    = '\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'<>`={}][^\s"\'<>`{}]*)';
		$name     = '[A-Za-z_][A-Za-z0-9_:.-]*';
		$tag      = '~\G<(/?)([A-Za-z][A-Za-z0-9-]*)((?:\s+' . $name . '(?:' . $value . ')?)*+)\s*(/?)>~';
		$comment  = '~\G<!--(?!-?>)(?:(?!--!>).)*?-->~s';
		$out      = '';
		$comments = false;
		$at       = 0;
		while (($next = strpos($html, '<', $at)) !== false) {
			$out .= substr($html, $at, $next - $at);
			if (preg_match($comment, $html, $m, 0, $next)) {
				$comments = true;
				$at       = $next + strlen($m[0]);
				continue;
			}
			if (preg_match($tag, $html, $m, 0, $next)) {
				$at   = $next + strlen($m[0]);
				$out .= '<' . $m[1] . $m[2];
				preg_match_all('~\s+(' . $name . ')(' . $value . ')?~', $m[3], $all, PREG_SET_ORDER);
				foreach ($all as $one) {
					$v    = ltrim(substr(ltrim($one[2] ?? ''), 1));
					$v    = in_array($v[0] ?? '', ['"', "'"], true) ? substr($v, 1, -1) : $v;
					$v    = (string) preg_replace(['/&#(?:0*38|x0*26);/i', '/&#(?:0*39|x0*27);/i', '/"|&#(?:0*34|x0*22);/i', '/<|&#(?:0*60|x0*3c);/i', '/>|&#(?:0*62|x0*3e);/i'], ['&amp;', "'", '&quot;', '&lt;', '&gt;'], $v);
					$out .= ' ' . strtolower($one[1]) . '="' . $v . '"';
				}
				$out .= ($m[4] === '' ? '' : ' /') . '>';
				continue;
			}
			// Before a letter, /, ! or ? it could be the start of a tag, and before a brace become one.
			$out .= preg_match('~\G<(?![A-Za-z/!?{])~', $html, $m, 0, $next) ? '&lt;' : '<';
			$at   = $next + 1;
		}

		return [$out . substr($html, $at), $comments];
	}

	/** The text with every {...} taken out, again until none is left. */
	protected function spWithoutTags(string $text): string
	{
		do {
			$before = $text;
			$text   = (string) preg_replace('/\{[^{}]*\}/', '', $text);
		} while ($text !== $before);

		return $text;
	}

	/** Is there a brace (or $what) in an HTML tag: in its name, an attribute or an address? */
	protected function spTagInHtmlTag(string $html, string $what = '{'): bool
	{
		foreach (['/<[a-z\/!?][^>]*/i', '/<[a-z\/!?](?:"[^"]*"|\'[^\']*\'|[^"\'>])*/i'] as $tag) {
			preg_match_all($tag, $html, $m);
			foreach ($m[0] as $found) {
				if (stripos($found, $what) !== false) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The name of what a PayPal button sells goes into its thank-you text and address,
	 * also where somebody without text filters put it into a link, an attribute, a script or
	 * a style block.
	 */
	protected function spCheckProductName(array $params, string $label): void
	{
		if ($this->spMayRaw()) {
			return;
		}
		$own  = '{this.product_name}';
		$text = (string) (is_scalar($params['success_message'] ?? '') ? $params['success_message'] ?? '' : '');
		// Also as it reads when the other tags come out empty.
		$mark  = 'x-product-name-x';
		$found = stripos((string) (is_scalar($params['success_url'] ?? '') ? $params['success_url'] ?? '' : ''), $own) !== false;
		foreach ([$text, $this->spWithoutTags(str_ireplace($own, $mark, $text))] as $i => $html) {
			$what  = $i === 0 ? $own : $mark;
			$found = $found || $this->spTagInHtmlTag($html, $what) || $this->spTagInCode($html, $what);
		}
		if ($found) {
			throw new McpException(-32002, $this->spNothing() . "$label is also filled into a link, an attribute, a script or style block or the address of the thank-you page of this button, where $own stands. An account with text filters cannot change it there. Use an account without text filters, or have $own taken out of the thank-you text or address first.");
		}
	}

	/** Does $what stand in a script or style block? One without an end reaches to the end of the text. */
	protected function spTagInCode(string $html, string $what): bool
	{
		preg_match_all('~<(script|style)(?![A-Za-z0-9-]).*?(?:</\1(?![A-Za-z0-9-])|$)~is', $html, $m);
		foreach ($m[0] as $block) {
			if (stripos($block, $what) !== false) {
				return true;
			}
		}

		return false;
	}

	/** Plain text that is shown on the page. */
	protected function spLabel(mixed $v, string $label, int $max = 255, bool $bare = false, bool $lines = false): string
	{
		$v = $this->spPlain($v, $label, $max, $lines);
		$this->spCheckTags($v, $label, $bare);

		return $v;
	}

	protected function spCheckTags(string $text, string $label, bool $bare = false): void
	{
		if ($this->spEdition() === 'free' && preg_match('/\{(?:sp.' . ($bare ? '|' : '') . ')(' . implode('|', self::$spProTagGroups) . ')\b/isu', $text, $m)) {
			$this->spBad("$label holds the smart tag " . $this->spShow('{' . $m[1] . '…}') . '. Only Smile Pack Pro fills that one in.');
		}
		if ($this->spActorIsSuper()) {
			return;
		}
		// Tags are filled in until none is left, and other plugins take their own out of the text
		// before that. So only whole tags from the list pass, in their one form, and no other brace.
		$safe = implode('|', array_map('preg_quote', self::$spSafeTags));
		$rest = (string) preg_replace('/\{' . ($bare ? '(?:sp )?' : 'sp ') . '(?:' . $safe . ')(?: --format=[A-Za-z0-9.,:\/_-]{1,40})?\}|' . implode('|', array_map('preg_quote', self::$spOwnTags)) . '/D', "\n", $text);
		if (preg_match('/[{}][^{}\n]{0,40}\}?/u', $rest, $m)) {
			throw new McpException(-32002, $this->spNothing() . "$label holds " . $this->spShow($m[0]) . '. Accounts below Super User can use curly braces only for these smart tags, written exactly like this: {sp ' . implode('}, {sp ', self::$spSafeTags) . '}; a date or time also with a format, as in {sp date --format=Y-m-d}. The texts of a PayPal button can also use ' . implode(' and ', self::$spOwnTags) . '. Other tags, of Smile Pack or of another extension, need a Super User account.');
		}
	}

	/** Is this one of the tags Smile Pack lists as Pro only? */
	protected function spIsProTag(string $tag): bool
	{
		return in_array(explode('.', $tag)[0], self::$spProTagGroups, true) || preg_match('/^(user|article)\.field/', $tag) === 1;
	}
}
