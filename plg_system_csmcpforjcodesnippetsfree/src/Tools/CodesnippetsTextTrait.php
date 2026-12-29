<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;

/**
 * The code of a snippet, and who may write what:
 *
 * - PHP is for Super Users, also in a display condition.
 * - JavaScript, CSS and files need an account whose Joomla text filters allow raw
 *   HTML.
 * - HTML and text follow the account's text filters, and are refused, not trimmed,
 *   when those would take something out. For accounts without raw HTML our own list of
 *   elements and attributes comes on top (csRawPart() in CodesnippetsTagsTrait).
 * - {tcs …} tags are worked out in every snippet, whatever its type. An account below
 *   Super User can use the ones in $csSafeTags and call snippets that hold no PHP.
 *
 * csCode() checks what someone sends. csNotAllowed() tells why an account may not
 * change or publish a snippet as it is; csAskFirst() asks it before every save.
 */
trait CodesnippetsTextTrait
{
	/** The account this call acts for; set before a tool does anything. */
	protected ?User $csActor = null;

	private ?bool $csRaw = null;

	/** Tags with a value that is a number, a date, or one that only the site's own configuration sets. */
	protected static array $csSafeTags = ['date', 'day', 'month', 'year', 'time', 'randomid', 'site.name', 'site.email', 'user.id'];

	/** Tag groups that only the Pro edition fills in. */
	private static array $csProTagGroups = ['attr', 'acymailing', 'cookie', 'crawler', 'geo', 'post'];

	protected function csActorIsSuper(): bool
	{
		return $this->csActor !== null && $this->csIsSuperUser($this->csActor);
	}

	/** Elements that need raw HTML whatever Joomla's text filter makes of them. */
	private static array $csRawNames = ['script', 'style', 'iframe', 'object', 'embed', 'link', 'meta', 'base', 'form', 'svg', 'math', 'applet', 'frame', 'frameset', 'html', 'head', 'body', 'title', 'template', 'noscript', 'textarea', 'xmp', 'plaintext', 'noembed', 'noframes'];

	/** Do this account's text filters let raw HTML through? */
	protected function csMayRaw(): bool
	{
		if ($this->csRaw === null) {
			$probe       = '<script>x()</script><iframe src="https://example.com/"></iframe><p onclick="x()">x</p>';
			$this->csRaw = (string) ComponentHelper::filterText($probe) === $probe;
		}

		return $this->csRaw;
	}

	// ---------------------------------------------------------------- new values

	/** The code of a snippet of this type, as sent. What may not be in it stops the call. */
	protected function csCode(mixed $v, string $type, string $label): string
	{
		$v = $this->csString($v, $label, 500000);
		if (trim($v) === '') {
			$this->csBad("$label cannot be empty. To stop a snippet, switch it off with set_code_snippet_state.");
		}
		if ($type === 'php') {
			if (!$this->csActorIsSuper()) {
				$this->csDeny("$label is PHP code that runs on the site. Only a Super User may write it.");
			}
			$this->csCheckPhp($v, $label);
		} elseif (in_array($type, ['css_file', 'js_file'], true)) {
			$lines = array_values(array_filter(array_map('trim', explode("\n", $v)), static fn ($l) => $l !== ''));
			foreach ($lines as $i => $line) {
				$at = $label . ', line ' . ($i + 1);
				$this->csUrl($line, $at, true);
				if (preg_match('/^(mailto|tel):|^[#?]/i', $line)) {
					$this->csBad("$at must be the address of a file; got " . $this->csShow($line) . '.');
				}
			}

			return implode("\n", $lines);
		} elseif ($type === 'js' && preg_match('#</?script\b#i', $v, $m)) {
			$this->csBad("$label holds " . $this->csShow($m[0]) . '. Send JavaScript without the script tags: Code Snippets adds them. For HTML with scripts use a snippet of type html, for a script from an address type js_file.');
		} elseif ($type === 'css' && preg_match('#</?style\b#i', $v, $m)) {
			$this->csBad("$label holds " . $this->csShow($m[0]) . '. Send CSS without the style tags: Code Snippets adds them.');
		}
		if (!$this->csIsPro() && ($pro = $this->csProTags($v)) !== []) {
			$this->csBad("$label holds " . implode(', ', $pro) . '. The free edition of Code Snippets does not fill that in; it needs Code Snippets Pro.');
		}

		return $v;
	}

	/** The syntax, and what Code Snippets does not run. The code itself is not run. */
	private function csCheckPhp(string $code, string $label): void
	{
		$problem = $this->csPhpProblem($code);
		if ($problem !== null) {
			$this->csBad("$label $problem");
		}
	}

	/** Why this PHP cannot work as a snippet, or null. Only reads the text. */
	protected function csPhpProblem(string $code): ?string
	{
		// As Code Snippets takes the tags off and puts its own first lines on.
		$body = (string) preg_replace('/^\s*<\?php\s*/', '', $code);
		$off  = substr_count(substr($code, 0, strlen($code) - strlen($body)), "\n");
		$tail = rtrim($body, " \t\n\r\v\f");
		$body = str_ends_with($tail, '?>') ? rtrim(substr($tail, 0, -2), " \t\n\r\v\f") : $body;
		if (preg_match('/\b(fopen|popen|unlink|rmdir|dl|escapeshellarg|escapeshellcmd|exec|passthru|proc_close|proc_open|shell_exec|symlink|system|pcntl_exec|eval|create_function)\b(\s*\(|\s+[\'"])/mi', $body, $m) || preg_match('/(`).*?`/s', $body, $m)) {
			return 'uses ' . $this->csShow($m[1]) . '. Code Snippets does not run a PHP snippet with that anywhere in its text, also not in a comment, and shows no error.';
		}
		try {
			$tokens = token_get_all("<?php\ndefined('_JEXEC') or die;\n" . $body, TOKEN_PARSE);
		} catch (\ParseError $e) {
			return 'is not valid PHP: ' . $this->csShow($e->getMessage()) . ' on line ' . max(1, $e->getLine() - 2 + $off) . '.';
		}
		foreach ($tokens as $i => $token) {
			if (!is_array($token)) {
				continue;
			}
			if ($token[0] === T_NAMESPACE) {
				return 'has a namespace on line ' . ($token[2] - 2 + $off) . '. Code Snippets puts lines in front of the code, and PHP then stops with an error.';
			}
			if ($token[0] === T_DECLARE && preg_match('/^declare\s*\(\s*strict_types/i', implode('', array_map(static fn ($t) => is_array($t) ? $t[1] : $t, array_slice($tokens, $i, 6))))) {
				return 'has declare(strict_types) on line ' . ($token[2] - 2 + $off) . '. Code Snippets puts lines in front of the code, and PHP then stops with an error.';
			}
		}

		return null;
	}

	/** What is worth a look in PHP that is valid. */
	protected function csPhpWarnings(array $row): array
	{
		$out  = [];
		$last = null;
		$deep = 0;
		$ends = $returns = false;
		$own  = [];
		foreach ($this->csTokens($row['code']) as $token) {
			$id = is_array($token) ? $token[0] : $token;
			if ($id === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
				$deep++;
			} elseif ($id === '}') {
				$deep--;
			}
			$ends    = $ends || $id === T_EXIT;
			$returns = $returns || $id === T_RETURN;
			if ($id === T_STRING && $deep === 0 && in_array($last, [T_FUNCTION, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
				$own[] = $token[1];
			}
			$last = $id === T_WHITESPACE ? $last : $id;
		}
		if ($ends) {
			$out[] = 'The code has exit or die in it. When that line runs, the page stops there, and Code Snippets does not switch the snippet off by itself after that.';
		}
		if ($own !== [] && $row['insertion_method'] === 'shortcode') {
			$out[] = 'The code defines ' . implode(', ', array_slice($own, 0, 5)) . ' at the top level. With the shortcode twice on one page PHP stops, because a name can be defined once only. Put function_exists() or class_exists() around it.';
		}
		if ($row['insertion_method'] === 'shortcode' && !$returns) {
			$out[] = 'The shortcode shows what the code returns, and there is no return in it. Code Snippets then puts a 1 on the page, and what echo prints lands at another spot.';
		}

		return $out;
	}

	private function csTokens(string $code): array
	{
		return @token_get_all(preg_match('/^\s*<\?php/', $code) ? $code : "<?php\n" . $code);
	}

	// --------------------------------------------------------------------- tags

	/** @return string[] tags in the text that only the Pro edition fills in */
	protected function csProTags(string $text): array
	{
		if (stripos($text, '{tcs') === false) {
			return [];
		}
		preg_match_all('/\{tcs.\s*((?:' . implode('|', self::$csProTagGroups) . ')\b[a-z0-9_.-]*|user\.field[a-z0-9_.-]*)/isu', $text, $m);

		return array_values(array_unique(array_map(static fn ($t) => '{tcs ' . $t . '}', $m[1])));
	}

	/** @return string[] names of the smart tags Code Snippets fills in: the ones of both editions, or the ones of Pro */
	protected function csTagNames(bool $pro): array
	{
		$tags  = new \NRFramework\SmartTags();
		$names = array_map(static fn ($t) => trim((string) $t, '{}'), array_keys((array) $this->csQuiet(static fn () => $tags->get())));
		$names = array_values(array_unique(array_filter($names, fn ($t) => ($this->csProTags('{tcs ' . $t . '}') !== []) === $pro)));
		sort($names);

		return $names;
	}

	/** Why an account below Super User may not write this text with its tags, or null. */
	private function csTagProblem(string $text, bool $shared, bool $html, array $rows): ?string
	{
		if (($all = $this->csTags($text)) === null) {
			return 'has too many tags or braces to judge them. That needs a Super User account.';
		}
		// Content plugins take their own tags out of HTML, and what is left could be another tag.
		if ($html && preg_match('/\{(t(c(s)?)?)?(?=[{\[<]|\z)/i', preg_replace('/\{tcs [a-z0-9_.-]++\}/', '', $text) ?? '{') !== 0) {
			return 'has curly braces that are nested or left open, which could make another tag. Write a loose brace as &#123;, or use a Super User account. In front of tcs that is not enough: to show a tag as text, put a space behind the brace, as in { tcs date}.';
		}
		if (stripos($text, 'SmartTags Skip') !== false) {
			return 'holds "SmartTags Skip", which switches smart tags off for a part of the page. That needs a Super User account.';
		}
		$has = stripos($text, '{tcs') !== false;
		if ($has || $shared) {
			// What a tag brings in may not complete another tag.
			if (preg_match('/\{(t(c(s)?)?)?(?=\{tcs|\z)/i', $text)) {
				return 'has a { right in front of a tag or at its end, which could make another tag. Leave that out, or use a Super User account.';
			}
			if (!$this->csMayRaw()) {
				if (in_array(false, $this->csInText($this->csScan($text), $all), true)) {
					return 'has a tag inside an HTML element, or a loose < or >. That needs an account whose text filters allow raw HTML (Global Configuration, Text Filters).';
				}
				$left = preg_replace_callback('/<[^<>]*+>/', static fn ($m) => stripos($m[0], '{tcs') === false ? '' : '<', $text) ?? '<';
				if (strpbrk($left, '<>') !== false) {
					return 'has a tag inside an HTML element, or a loose < or >. That needs an account whose text filters allow raw HTML (Global Configuration, Text Filters).';
				}
			}
		}
		$ok   = 0;
		$tags = array_filter($all, static fn ($t) => strlen($t['raw']) > 3);
		foreach ($tags as $tag) {
			// The exact plain form, and nothing else.
			if (preg_match('/^\{tcs ([a-z.]+)\}\z/', $tag['raw'], $m) === 1 && in_array($m[1], self::$csSafeTags, true)) {
				$ok++;
			} elseif (preg_match('/^\{tcs snippet\.([a-z0-9]+(?:-[a-z0-9]+)*)\}\z/', $tag['raw'], $m) === 1) {
				if (($php = $this->csPhpBehind($m[1], $rows)) !== null) {
					return "calls {$tag['raw']}, and $php. Only a Super User may put that into a snippet.";
				}
				$ok++;
			}
		}
		// No tag may come out of entities, or of taking other tags out.
		$forms  = $this->csForms($text);
		$count  = static fn (string $s): int => substr_count(strtolower($s), '{tcs');
		$hidden = array_filter($forms['typed'], static fn ($s) => $count($s) !== count($tags)) !== [] || array_filter($forms['empty'], static fn ($s) => $count($s) !== 0) !== [];

		return $ok === count($tags) && !$hidden ? null : 'holds a {tcs …} tag that needs a Super User account. Other accounts can use, written exactly like this, without options and not with entities: {tcs ' . implode('}, {tcs ', self::$csSafeTags) . '} and {tcs snippet.alias}. To show a tag as text, put a space behind the brace, as in { tcs date}.';
	}

	/** PHP as its code, or in one of its own display conditions. */
	protected function csHasPhp(array $row): bool
	{
		return $row['code_type'] === 'php' || $this->csHasPhpRule($row['publishing_rules']);
	}

	private function csHasPhpRule(mixed $rules): bool
	{
		foreach ($this->csRuleList($rules) as $rule) {
			if (strcasecmp((string) (is_scalar($rule['name'] ?? '') ? $rule['name'] ?? '' : ''), 'PHP') === 0) {
				return true;
			}
		}

		return false;
	}

	// ---------------------------------------------------------------- authority

	/**
	 * Why this account may not write this snippet as it is, and so may not change or
	 * publish it either; null when it may.
	 */
	protected function csNotAllowed(array $row, array $rows): ?string
	{
		if ($this->csActorIsSuper()) {
			return null;
		}
		if ($this->csHasPhp($row)) {
			return $row['code_type'] === 'php' ? 'is PHP code that runs on the site. Only a Super User may work with it.' : 'has a display condition with PHP code. Only a Super User may work with it.';
		}
		if ($this->csHasPhpRule($this->csResolved($row, $rows))) {
			return 'uses the display conditions of another snippet, and those hold PHP code. Only a Super User may work with it.';
		}
		if (!$this->csMayRaw()) {
			if (!in_array($row['code_type'], ['html', 'text'], true)) {
				return 'is ' . (self::$csTypes[$row['code_type']] ?? 'code') . ' for the pages of the site. The account this AI app acts for has text filters that do not allow raw HTML (Global Configuration, Text Filters), so it cannot change or publish it.';
			}
			if (substr_count($row['code'], '<') > 60000 || ($part = $this->csRawPart($row['code'])) === '') {
				return 'has too many HTML elements or is too deeply nested to judge its HTML. That needs an account whose text filters allow raw HTML (Global Configuration, Text Filters).';
			}
			if ($part !== null) {
				return 'holds ' . $this->csShow($part) . ', as typed, written with entities, or when a {…} tag in it comes out empty. Scripts, styles, frames, forms, embedded files, drawings, event attributes and script or data addresses need an account whose text filters allow raw HTML (Global Configuration, Text Filters). If it is only meant as text, write it so that it does not look like one: "the script element" without the brackets, no = right behind a word that starts with "on", and no "data:" right behind a comma, a bracket or a quote, also not after a space.';
			}
			$plain = static fn (string $s): string => preg_replace('#\s++|/(?=>)#', '', $s) ?? uniqid('', true);
			if ($plain((string) ComponentHelper::filterText($row['code'])) !== $plain($row['code'])) {
				return 'holds HTML that Joomla\'s text filter would change for the account this AI app acts for (Global Configuration, Text Filters). Either it is something that filter does not allow (scripts, iframes, forms, comments, event attributes or similar), or only another way to write it. Write it the way Joomla does: <br /> and <img … /> with a space in front of the slash, attributes in double quotes and with a value (hidden="hidden", download=""), &gt; for a > inside a value, &lt; for a < that starts no element, and names of attributes in small letters.';
			}
			// Content plugins fill in {…} later, and one that comes out empty joins the text on both sides of it.
			if (preg_match('/<[^<>]*[{}]/', $row['code']) !== 0 || array_filter($this->csScan($row['code'])['elements'], static fn ($e) => strpbrk($e, '{}') !== false) !== []) {
				return 'has curly braces inside an HTML element, such as in an address. What stands there is filled in later, so that needs an account whose text filters allow raw HTML (Global Configuration, Text Filters).';
			}
			$left = $this->csForms($row['code'])['empty'][0];
			if ($left !== $row['code'] && $plain((string) ComponentHelper::filterText($left)) !== $plain($left)) {
				return 'holds HTML that the text filters of the account this AI app acts for do not allow when a {…} tag in it comes out empty (Global Configuration, Text Filters).';
			}
		}

		return $this->csTagProblem($row['code'], $row['insertion_method'] === 'shortcode', in_array($row['code_type'], ['html', 'text'], true), $rows);
	}

	/** What tells something about PHP code (its length, what it defines or calls) is for Super Users, like the code. */
	protected function csMayTell(array $row): bool
	{
		return $row['code_type'] !== 'php' || $this->csActorIsSuper();
	}

	/** Reading the code: whoever may edit it, and PHP for Super Users only. */
	protected function csMayRead(array $row): bool
	{
		return $this->csActor !== null && $this->csMay($this->csActor, 'core.edit', $row) && ($row['code_type'] !== 'php' || $this->csActorIsSuper());
	}
}
