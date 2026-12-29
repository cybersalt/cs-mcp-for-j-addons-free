<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Uri\Uri;

/**
 * The codes themselves: what may be stored, by whom, and how they are described.
 * No tool runs a code. Lists show size and hash only; the text comes from the get tool.
 */
trait EasycustomcodeCodeTrait
{
	/** type => positions, the usual one first (the same table as in the extension) */
	protected const POSITIONS = [
		'css'     => ['head'],
		'js'      => ['footer', 'head'],
		'url_css' => ['head'],
		'url_js'  => ['footer', 'head'],
		'html'    => ['head', 'after_body', 'before_body'],
	];

	protected const TYPE_WORDS = [
		'css'     => 'CSS',
		'js'      => 'JavaScript',
		'url_css' => 'external stylesheets',
		'url_js'  => 'external scripts',
		'html'    => 'HTML',
	];

	protected const POSITION_WORDS = [
		'head'        => 'in <head>',
		'footer'      => 'before </body>',
		'after_body'  => 'after <body>',
		'before_body' => 'before </body>',
	];

	/** Types that can put scripts in a page. */
	protected const SCRIPTS = ['js', 'url_js', 'html'];

	/** Goes with every list of servers. */
	protected const HIDDEN_SERVERS = 'A script can also load from servers that cannot be seen in its text.';

	private const MAX_URLS = 100;

	private ?bool $ecRaw = null;

	/** Do this account's text filters let raw HTML through? */
	protected function ecMayRaw(): bool
	{
		if ($this->ecRaw === null) {
			$probe       = '<script>x()</script><iframe src="https://example.com/"></iframe><p onclick="x()">x</p>';
			$this->ecRaw = (string) ComponentHelper::filterText($probe) === $probe;
		}

		return $this->ecRaw;
	}

	protected function ecRequireRaw(array $row): void
	{
		if (in_array($row['type'], self::SCRIPTS, true) && !$this->ecMayRaw()) {
			throw new McpException(-32002, 'Not allowed. ' . ucfirst($this->ecName($row)) . ' (' . self::TYPE_WORDS[$row['type']] . ') can put scripts in the site\'s pages. The account this AI app acts for has text filters that do not allow raw HTML (Global Configuration, Text Filters).'
				. ($this->getRequiredPermission() === 'write' ? ' Nothing was changed.' : ''));
		}
	}

	/** The properties that carry a code. */
	protected function ecCodeProperties(): array
	{
		return [
			'code' => ['type' => 'string', 'description' => 'For css (LESS works too), js and html. js without <script> tags, css without <style> tags. PHP is never run. At most 128 KB for css and 512 KB for js and html.'],
			'urls' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => self::MAX_URLS, 'description' => 'For url_css and url_js: full http(s) addresses, in the order to load them.'],
		];
	}

	/** The code from the arguments, as the library stores it; null when none was sent. */
	protected function ecCodeArgument(array $arguments, string $type): ?string
	{
		$list = in_array($type, ['url_css', 'url_js'], true);
		if (array_key_exists($list ? 'code' : 'urls', $arguments)) {
			throw $this->ecBad('Type ' . $type . ' takes ' . ($list ? 'urls, not code.' : 'code, not urls.'));
		}
		if ($list) {
			$urls = $this->ecList($arguments, 'urls', self::MAX_URLS);

			return $urls === null ? null : $this->ecUrls($urls);
		}
		if (!array_key_exists('code', $arguments)) {
			return null;
		}

		return $this->ecCheckCode($type, $this->ecPlain($arguments['code'], 'code'));
	}

	/** Refuses a code that cannot work. */
	protected function ecCheckCode(string $type, string $code): string
	{
		if (trim($code) === '') {
			throw $this->ecBad('code is empty. To stop a code, switch its asset off or delete it.');
		}
		$max = $type === 'css' ? 131072 : 524288;
		if (strlen($code) > $max) {
			throw $this->ecBad('code is larger than ' . ($max / 1024) . ' KB, the most Easy Custom Code takes for ' . $type . '. Put big files on the site and use url_' . ($type === 'css' ? 'css' : 'js') . '.');
		}
		$tag = ['css' => 'style', 'js' => 'script'][$type] ?? null;
		// An end tag in a comment on the last line does no harm.
		if ($tag !== null && preg_match('#^\s*(?:<!--.*?-->\s*)?<' . $tag . '(?=[\s>/])|</' . $tag . '\s*>\s*\z#is', $code) && !preg_match('#^(?!\s*<).*(?:^|[\s;{})])//[^\r\n"\'`]*</' . $tag . '\s*>\s*\z#is', $code)) {
			throw $this->ecBad('Send ' . $type . ' without <' . $tag . '> tags; Easy Custom Code adds them. For code with tags use type html.');
		}

		return $code;
	}

	/** Checks a list of addresses and returns it as the JSON text that is stored. */
	protected function ecUrls(array $urls): string
	{
		if ($urls === []) {
			throw $this->ecBad('urls is empty. To stop them, switch the asset off or delete it.');
		}
		$out = [];
		foreach ($urls as $i => $url) {
			$no = 'Address ' . ($i + 1) . ' in urls';
			if (!is_string($url)) {
				throw $this->ecBad($no . ' must be text.');
			}
			$url = trim($url);
			if (preg_match('~^https?://[^\s<>"\'/?#]+[^\s<>"\']*\z~i', $url) !== 1 || !is_string($host = parse_url($url, PHP_URL_HOST)) || $host === '' || !mb_check_encoding($url, 'UTF-8')) {
				throw $this->ecBad($no . ' must be a full address that starts with https:// or http://, without spaces or quotes. For a file on this site use its full address too.');
			}
			if (parse_url($url, PHP_URL_USER) !== null) {
				throw $this->ecBad($no . ' holds a user name or password. Every visitor could read it.');
			}
			$out[] = $url;
		}

		return (string) json_encode(array_values(array_unique($out)));
	}

	protected function ecIsUrls(array $row): bool
	{
		return $row['type'] === 'url_css' || $row['type'] === 'url_js';
	}

	/** @return string[] the addresses of an external asset */
	protected function ecUrlList(array $row): array
	{
		$urls = json_decode((string) $row['code'], true);

		return array_values(array_filter(is_array($urls) ? $urls : [], static fn ($url) => is_string($url) && preg_match('~^https?://[^\s<>"\']+\z~i', trim($url)) === 1));
	}

	/** What goes into the page: the compiled text, the addresses or the HTML. */
	protected function ecPayload(array $row): string
	{
		if ($this->ecIsUrls($row)) {
			return implode("\n", $this->ecUrlList($row));
		}

		return trim((string) ($row['type'] === 'html' ? $row['code'] : $row['compiled']));
	}

	/**
	 * Other servers that are named in the text visitors get: the one function behind the list, the
	 * question and the health check. What a script puts together itself cannot be seen here.
	 *
	 * @return string[]
	 */
	protected function ecHosts(array $row): array
	{
		$urls = match ($row['type']) {
			'url_css', 'url_js' => $this->ecUrlList($row),
			'css'               => $this->ecCssAddresses((string) $row['compiled']),
			'js'                => $this->ecJsAddresses((string) $row['code']),
			'html'              => $this->ecHtmlAddresses((string) $row['code']),
			default             => [],
		};
		$bare  = static fn (?string $host): string => (string) preg_replace('/^www\./', '', strtolower((string) $host));
		$own   = $bare(parse_url(Uri::root(), PHP_URL_HOST));
		$hosts = [];
		foreach ($urls as $url) {
			// Browsers read \ as / and leave out tabs and line ends.
			$url = str_replace(['\\', "\t", "\r", "\n"], ['/', '', '', ''], trim($url));
			if (preg_match('~^(?:(?:https?|wss?):/+|/{2,})(?:[^/?#@]*@)?(\[[0-9a-f:.]+\]|[\p{L}\p{N}._-]+)(?::\d*)?(?=[/?#]|\z)~iu', $url, $m) === 1 && $bare($m[1]) !== $own) {
				$hosts[mb_strtolower(rtrim($m[1], '.'))] = true;
			}
		}

		return array_map('strval', array_keys($hosts));
	}

	/** @return string[] addresses in compiled CSS: imports, url() and any other place */
	private function ecCssAddresses(string $css): array
	{
		// Pictures written into the CSS itself hold names of XML formats, not addresses.
		// What has no end stays: better a server too many in the answer than one too few.
		$css = (string) preg_replace_callback('~/\*.*?(?:\*/|\z)|@namespace\s++(?:[\w-]++\s++)?(?:url\(\s*+["\']?[^)"\'\s]*+["\']?\s*+\)|"[^"\r\n]*+"|\'[^\'\r\n]*+\')\s*+;|"data:[^"\\\\\r\n]*+(?:\\\\.[^"\\\\\r\n]*+)*+"|\'data:[^\'\\\\\r\n]*+(?:\\\\.[^\'\\\\\r\n]*+)*+\'|\(\s*+data:[^)]*+(?:\)|\z)~is', static fn ($m) => ($m[0][0] === '/' && !str_ends_with(substr($m[0], 2), '*/')) || ($m[0][0] === '(' && !str_ends_with($m[0], ')')) ? $m[0] : ' ', $css);
		$css = (string) preg_replace_callback('~\\\\([0-9a-f]{1,6})\s?~i', static fn ($m) => (string) mb_chr((int) hexdec($m[1]) ?: 32, 'UTF-8'), $css);
		preg_match_all('~(?:https?|wss?):[\\\\/]+[^\s"\'()<>,;]+|(?<=["\'(])\s*[\\\\/]{2}[^\s"\'()<>,;]+~i', $css, $m);

		return $m[0];
	}

	/** @return string[] addresses that stand in JavaScript */
	private function ecJsAddresses(string $js): array
	{
		$js = str_ireplace(['\\/', '\\x2f', '\\u002f', '\\x3a', '\\u003a'], ['/', '/', '/', ':', ':'], $js);
		// Names of XML formats, not addresses.
		$js = (string) preg_replace('~http://www\.w3\.org/(?:1998/Math/MathML|1999/xhtml|1999/xlink|2000/svg|2000/xmlns/?|XML/1998/namespace)~i', ' ', $js);
		preg_match_all('~(?:https?|wss?)://[^\s"\'`()<>,;\\\\]+|(?<=["\'`])\s*//[^\s"\'`()<>,;\\\\/]+\.[^\s"\'`()<>,;\\\\]+~i', $js, $m);

		return array_map('trim', $m[0]);
	}

	/** @return string[] addresses HTML loads from or sends to. Plain links and link elements that load nothing are left out. */
	private function ecHtmlAddresses(string $html, int $depth = 0): array
	{
		$urls = [];
		$this->ecReadHtml($html, function (string $tag, array $with, string $inside) use (&$urls, $depth): void {
			$loads = $tag !== 'link' || preg_match('~(?:^|\s)(?:stylesheet|(?:shortcut|mask|apple-touch|fluid)-?icon\S*|icon|preload|modulepreload|prefetch|preconnect|dns-prefetch|prerender|manifest|import)(?:\s|\z)~i', $with['rel'] ?? '') === 1;
			foreach ($with as $name => $value) {
				if (in_array($name, ['src', 'poster', 'background', 'action', 'formaction', 'code', 'codebase', 'archive', 'manifest', 'lowsrc'], true)
					|| ($name === 'data' && $tag === 'object') || ($name === 'value' && $tag === 'param')
					|| (($name === 'href' || $name === 'xlink:href') && $loads && !in_array($tag, ['a', 'area'], true))) {
					$urls[] = $value;
				} elseif ($name === 'srcset' || $name === 'imagesrcset' || $name === 'ping' || preg_match('~^data-(?:[a-z0-9-]+-)?(?:src|srcset|href|url|background)\z~', $name) === 1) {
					preg_match_all('~(?:^|[\s,])((?:https?:)?//[^\s,]+)~i', $value, $m);
					array_push($urls, ...($loads ? $m[1] : []));
				} elseif ($name === 'style') {
					array_push($urls, ...$this->ecCssAddresses($value));
				} elseif (str_starts_with($name, 'on')) {
					array_push($urls, ...$this->ecJsAddresses($value));
				} elseif ($name === 'srcdoc' && $depth < 3) {
					array_push($urls, ...$this->ecHtmlAddresses($value, $depth + 1));
				} elseif ($name === 'content' && $tag === 'meta' && strcasecmp(trim($with['http-equiv'] ?? ''), 'refresh') === 0) {
					$urls[] = (string) preg_replace('~^[\s\d.]*[;,]?\s*(?:url\s*=\s*)?["\']?~i', '', $value);
				}
				if (preg_match('~^\s*javascript:~i', $value) === 1) {
					array_push($urls, ...$this->ecJsAddresses($value));
				}
			}
			if ($inside === '') {
				return;
			}
			if ($tag === 'style') {
				array_push($urls, ...$this->ecCssAddresses($inside));
			} elseif ($tag === 'script' && !str_contains(strtolower($with['type'] ?? ''), 'ld+json')) {
				array_push($urls, ...$this->ecJsAddresses($inside));
			} elseif ($tag === 'noscript' && $depth < 3) {
				array_push($urls, ...$this->ecHtmlAddresses($inside, $depth + 1));
			}
		});

		return $urls;
	}

	/**
	 * Reads HTML the way a browser does, far enough to tell tags, attributes, comments and script text
	 * apart. Calls $each(tag name, attributes, text inside script, style and the like) for every opening tag.
	 *
	 * @return array{open: string[], page: string[]} what is left open ("<!--", "<" for a tag that is cut off, or a tag name), and the tags of the page itself that it holds
	 */
	private function ecReadHtml(string $html, callable $each): array
	{
		$at      = 0;
		$end     = strlen($html);
		$open    = [];
		$page    = [];
		$count   = ['template' => 0, 'select' => 0];
		$foreign = 0;
		$next    = [];
		// Where the next one is. What was found is kept, so a text with many comments is read once, not once for each.
		$find    = static function (string $what, int $from) use ($html, &$next): int {
			if (!isset($next[$what]) || $next[$what] < $from) {
				$next[$what] = ($place = strpos($html, $what, $from)) === false ? PHP_INT_MAX : $place;
			}

			return $next[$what];
		};
		while ($at < $end && ($at = strpos($html, '<', $at)) !== false) {
			if (substr_compare($html, '<!--', $at, 4) === 0) {
				if (preg_match('~<!---?>~A', $html, $m, 0, $at) === 1) {
					$at += strlen($m[0]);
					continue;
				}
				$ends = min($find('-->', $at + 4), $find('--!>', $at + 4));
				if ($ends === PHP_INT_MAX) {
					$open[] = '<!--';
					break;
				}
				$at = $ends + 3;
				continue;
			}
			if (preg_match('~<(/?)([a-z][^\s/>]*+)~Ai', $html, $m, 0, $at) !== 1) {
				if (preg_match('~<[!?/]~A', $html, $m, 0, $at) === 1) {
					$at = strpos($html, '>', $at);
					if ($at === false) {
						$open[] = '<';
						break;
					}
				}
				$at++;
				continue;
			}
			$at   += strlen($m[0]);
			$tag   = strtolower($m[2]);
			$close = $m[1] !== '';
			$with  = [];
			$self  = false;
			$cut   = true;
			while ($at < $end) {
				$gap  = strspn($html, " \t\r\n\f\v/", $at);
				$self = str_contains(substr($html, $at, $gap), '/');
				$at  += $gap;
				if ($at < $end && $html[$at] === '>') {
					$at++;
					$cut = false;
					break;
				}
				if (preg_match('~([^\s/>=][^\s/>=]*+)(?:\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s>"\'][^\s>]*+)|(?=>)))?+~A', $html, $m, PREG_UNMATCHED_AS_NULL, $at) === 1) {
					$at   += strlen($m[0]);
					$name  = strtolower($m[1]);
					$value = $m[2] ?? $m[3] ?? $m[4] ?? '';
					$with += [$name => html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')];
					continue;
				}
				if (preg_match('~=\s*+["\']~A', $html, $m, 0, $at) === 1) {
					// A quote that never ends takes the rest of the page with it.
					break;
				}
				$at++;
			}
			if ($cut) {
				$open[] = '<';
				break;
			}
			if (in_array($tag, ['html', 'head', 'body'], true)) {
				$page['<' . ($close ? '/' : '') . $tag . '>'] = true;
			}
			if ($tag === 'svg' || $tag === 'math') {
				$foreign = max(0, $foreign + ($close ? -1 : ($self ? 0 : 1)));
			}
			if (isset($count[$tag])) {
				$count[$tag] = max(0, $count[$tag] + ($close ? -1 : 1));
			}
			if ($close) {
				continue;
			}
			$inside = '';
			if (in_array($tag, ['script', 'style', 'textarea', 'title', 'noscript', 'iframe', 'xmp', 'noembed', 'noframes'], true) && !($self && $foreign > 0)) {
				if (preg_match('~</' . $tag . '(?=[\s/>])~i', $html, $m, PREG_OFFSET_CAPTURE, $at) === 1) {
					$inside = substr($html, $at, $m[0][1] - $at);
					$at     = $m[0][1];
				} else {
					$open[] = $tag;
					$inside = substr($html, $at);
					$at     = $end;
				}
			}
			$each($tag, $with, $inside);
		}
		foreach ($count as $tag => $left) {
			if ($left > 0) {
				$open[] = $tag;
			}
		}

		return ['open' => $open, 'page' => array_keys($page)];
	}

	/** Refuses LESS that cannot come to an end, before it is compiled. */
	protected function ecCheckLess(array $row): void
	{
		// Without comments, texts in quotes and @{names}: only the blocks and the calls are left.
		$code  = (string) preg_replace_callback('~/\*.*?(?:\*/|\z)|"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|\'[^\'\\\\]*+(?:\\\\.[^\'\\\\]*+)*+\'|(?<![:(])//[^\r\n]*|@\{[\w-]+\}~s', static fn ($m) => ['/' => ' ', '@' => 'x'][$m[0][0]] ?? '""', (string) $row['code']);
		$stack = [];
		$round = 0;
		$from  = 0;
		preg_match_all('~[{};()]~', $code, $m, PREG_OFFSET_CAPTURE);
		foreach ($m[0] as [$sign, $at]) {
			if ($sign === '(' || $sign === ')') {
				$round = max(0, $round + ($sign === '(' ? 1 : -1));
				continue;
			}
			if ($sign === ';' && $round > 0) {
				continue;
			}
			$text  = trim(substr($code, $from, $at - $from));
			$from  = $at + 1;
			$round = 0;
			if ($sign === '{') {
				$stack[] = $text;
				if (count($stack) > 100) {
					throw $this->ecBad(ucfirst($this->ecName($row)) . ': its blocks are nested more than 100 deep, which takes too long to compile.');
				}
				continue;
			}
			if (($name = $this->ecEndlessCall($text, $stack)) !== null) {
				throw $this->ecBad(ucfirst($this->ecName($row)) . ': the mixin ' . $name . ' calls itself without end, so this LESS cannot be compiled. Give it a guard such as "when (@i > 0)", and let each call count towards the end.');
			}
			if ($sign === '}') {
				array_pop($stack);
			}
		}
	}

	/** The mixin around this call that calls itself with nothing to stop it; null when that is not certain. */
	private function ecEndlessCall(string $call, array $stack): ?string
	{
		if (preg_match('~^([.#][\w-]+)\s*\((.*)\)\s*(?:!\s*important)?\z~s', $call, $c) !== 1) {
			return null;
		}
		foreach (array_reverse($stack) as $head) {
			$mixin = preg_match('~^([.#][\w-]+)\s*\((.*?)\)\s*(?:when\b(.*))?\z~s', $head, $d) === 1;
			if ($mixin && $d[1] === $c[1]) {
				break;
			}
			if ($mixin || preg_match('~\bwhen\b~', $head)) {
				return null;
			}
		}
		if (empty($mixin) || $d[1] !== $c[1]) {
			return null;
		}
		$split = static fn (string $list): array => trim($list) === '' ? [] : array_map('trim', explode(str_contains($list, ';') ? ';' : ',', $list));
		// With a list passed on as "@rest..." nobody can count the arguments here: a usual way to end a loop.
		if (preg_match('~[()]~', $c[2] . $d[2]) || preg_match('~\.\.\.\s*(?:[,;]|\z)~', $c[2])) {
			return null;
		}
		$takes = $split($d[2]);
		$gets  = $split($c[2]);
		$needs = 0;
		$rest  = false;
		foreach ($takes as $i => $param) {
			if (str_ends_with($param, '...')) {
				$rest = true;
			} elseif (preg_match('~^@[\w-]+\z~', $param)) {
				$needs++;
			} elseif (preg_match('~^@[\w-]+\s*:~', $param) !== 1) {
				$needs++;
				if (($gets[$i] ?? null) !== $param) {
					return null;
				}
			}
		}
		if (count($gets) < $needs || (!$rest && count($gets) > count($takes)) || preg_grep('~^@[\w-]+\s*:~', $gets)) {
			return null;
		}
		$guard = trim($d[3] ?? '');
		if ($guard === '') {
			return $c[1];
		}
		if (preg_match('~^\(\s*(@[\w-]+)\s*(>=|=<|<=|>|<|=)\s*-?[\d.]+\w*\s*\)\z~', $guard, $g) !== 1) {
			return null;
		}
		$place = array_search($g[1], array_map(static fn ($param) => trim(explode(':', $param)[0]), $takes), true);
		if ($place === false || preg_match('~^' . preg_quote($g[1], '~') . '\s*(?:([+-])\s*([\d.]+)\w*)?\z~', $gets[$place] ?? '', $n) !== 1) {
			return null;
		}
		$step = (float) (($n[1] ?? '') . ($n[2] ?? '0'));

		return ($g[2][0] === '>' ? $step >= 0 : ($g[2] === '=' ? $step === 0.0 : $step <= 0)) ? $c[1] : null;
	}

	/** @return string[] what looks wrong in a code. It is read as text, not run. */
	protected function ecFindings(array $row): array
	{
		$code = (string) $row['code'];
		$out  = [];
		if ($this->ecIsUrls($row)) {
			$plain = count(preg_grep('~^http://~i', $this->ecUrlList($row)) ?: []);
			if ($plain > 0) {
				$out[] = $plain . ' address' . ($plain === 1 ? ' starts' : 'es start') . ' with http://. Browsers do not load that on an https page.';
			}

			if (array_filter($this->ecUrlList($row), static fn ($url) => parse_url($url, PHP_URL_USER) !== null) !== []) {
				$out[] = 'An address holds a user name or password. Every visitor can read it.';
			}

			return $out;
		}
		if (preg_match('/<\?(?:php|=)/i', $code)) {
			$out[] = 'It holds PHP. Easy Custom Code does not run PHP, so every visitor can read that text in the page source.';
		}
		if ($row['type'] !== 'html') {
			return $out;
		}
		$read = $this->ecReadHtml($code, static function (): void {});
		foreach ($read['open'] as $what) {
			$out[] = ($what === '<!--' ? 'An HTML comment is not closed (<!-- without -->)' : ($what === '<' ? 'A tag is cut off: its > or the end of a quote is missing' : '<' . $what . '> is not closed')) . ', so the rest of the page can disappear.';
		}
		if ($read['page'] !== []) {
			$out[] = 'It holds ' . implode(', ', $read['page']) . ', which belong to the page itself. Codes can then end up in the wrong place.';
		}

		return $out;
	}

	protected function ecHasScript(array $row): bool
	{
		return in_array($row['type'], ['js', 'url_js'], true) || ($row['type'] === 'html' && preg_match('/<script|<iframe|<object|<embed|\bon\w+\s*=|javascript:/i', (string) $row['code']) === 1);
	}

	protected function ecHash(string $text): string
	{
		return substr(hash('sha256', $text), 0, 16);
	}

	/** "4,210 characters, hash 9f86d081884c7d65" */
	protected function ecSize(string $text): string
	{
		return number_format(mb_strlen($text)) . ' characters, hash ' . $this->ecHash($text);
	}

	protected function ecName(array $row): string
	{
		return ($row['id'] > 0 ? 'asset ' . $row['id'] : ($row['id'] === 0 ? 'the code' : 'the new asset')) . ($row['title'] === '' ? '' : ' ' . $this->ecShow($row['title'], 60));
	}

	protected function ecPlace(array $row): string
	{
		return (self::TYPE_WORDS[$row['type']] ?? $row['type']) . ' ' . (self::POSITION_WORDS[$row['position']] ?? $row['position']);
	}

	/** An asset without its code. $running: the assets the site prints now. */
	protected function ecView(array $row, array $running): array
	{
		$out = [
			'id'        => $row['id'],
			'title'     => $row['title'],
			'type'      => $row['type'],
			'position'  => $row['position'],
			'published' => $row['published'] === 1,
			'runs'      => isset($running[$row['id']]) && $this->ecPrints(),
			'where'     => $this->ecReach($row),
		];
		if ($this->ecIsUrls($row)) {
			$out['addresses'] = count($this->ecUrlList($row));
		} else {
			$out['characters'] = mb_strlen($row['code']);
		}
		$out['hash'] = $this->ecHash($row['code']);
		if (($hosts = $this->ecHosts($row)) !== []) {
			$out['servers_named'] = $hosts;
		}

		return $out;
	}
}
