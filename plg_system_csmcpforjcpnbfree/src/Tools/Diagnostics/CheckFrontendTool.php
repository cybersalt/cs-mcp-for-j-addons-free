<?php
/**
 * @package     MCP for Cookies Policy Notification Bar
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcpnbfree\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcpnbfree\Tools\CpnbBootTrait;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;

/**
 * Fetch a real front-end page as a first-time visitor and report what CPNB
 * actually served, compared with what is configured. A saved setting is only a
 * claim; this is the proof.
 */
final class CheckFrontendTool extends AbstractTool
{
	use CpnbBootTrait;

	/** Largest page read; the rest is ignored. */
	private const MAX_BYTES = 2_000_000;

	public function getName(): string { return 'check_cpnb_frontend'; }

	public function getDescription(): string
	{
		return 'Fetch a page of this site over HTTP as a brand-new visitor (no cookies) and report what Cookies '
			. 'Policy Notification Bar actually rendered: whether the bar\'s config and script were emitted at all, '
			. 'the position, message and button texts the visitor would see, and the cookie categories offered — '
			. 'each compared with the stored settings for the site\'s default language, with any mismatch listed. '
			. 'Use after set_cpnb_config / set_cpnb_texts / category changes: a save that reports success is a '
			. 'claim, the rendered page is the proof. Optional: path (relative to the site root, default the home '
			. 'page). Same-site only: it fetches the Live Site URL from Global Configuration when one is set '
			. '(recommended), otherwise this server\'s own address. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'path'    => ['type' => 'string', 'description' => 'Relative path or query on this site, e.g. "" (home), "about-us", "index.php?option=com_content&view=article&id=1". No scheme or host.'],
				'timeout' => ['type' => 'integer', 'minimum' => 3, 'maximum' => 60, 'description' => 'Seconds. Default 20.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->cpnbInstalled()) {
			return $this->cpnbNotInstalledError();
		}

		$this->cpnbRequireAccess($actor);
		$this->cpnbRefuseUnknownArguments($arguments);

		$path = ltrim(trim((string) ($arguments['path'] ?? '')), '/');

		if (preg_match('#^[a-z][a-z0-9+.-]*:|^//|\\\\#i', $path) === 1) {
			throw new \InvalidArgumentException('path must be relative to this site (no scheme, host or backslashes).');
		}

		$timeout = 20;

		if (isset($arguments['timeout'])) {
			if (!\is_int($arguments['timeout']) && !(\is_string($arguments['timeout']) && ctype_digit($arguments['timeout']))) {
				throw new \InvalidArgumentException('timeout must be a whole number of seconds (3-60).');
			}

			$timeout = max(3, min(60, (int) $arguments['timeout']));
		}

		$root      = $this->siteRoot();
		$target    = $this->siteTarget($root);
		$url       = $root . $path;
		$redirects = [];

		try {
			while (true) {
				$response = $this->fetch($url, $target, $timeout);

				if (!\in_array($response['status'], [301, 302, 303, 307, 308], true) || $response['location'] === '') {
					break;
				}

				$next = $this->resolveLocation($url, $response['location']);

				if (!$this->sameOrigin($next, $target) || \count($redirects) >= 3) {
					return ToolResult::json([
						'ok'           => true,
						'url'          => $url,
						'http_status'  => $response['status'],
						'bar_rendered' => false,
						'redirect'     => [
							'to'       => $next,
							'followed' => false,
							'why'      => \count($redirects) >= 3 ? 'More than 3 redirects.' : 'It leaves this site, and this tool only reads pages of this site.',
						],
					]);
				}

				$redirects[] = $next;
				$url         = $next;
			}
		} catch (\RuntimeException $e) {
			return ToolResult::json(['ok' => false, 'url' => $url, 'error' => $e->getMessage()], true);
		}

		$status = $response['status'];
		$html   = $response['body'];

		$config     = null;
		$categories = null;
		$source     = null;

		if (preg_match_all('#<script[^>]*class="joomla-script-options[^"]*"[^>]*>(.*?)</script>#s', $html, $mm)) {
			foreach ($mm[1] as $json) {
				$opts = json_decode(html_entity_decode(trim($json), ENT_QUOTES | ENT_HTML5), true) ?? json_decode(trim($json), true);

				if (\is_array($opts) && isset($opts['cpnb_config'])) {
					$config     = $opts['cpnb_config'];
					$categories = $opts['cpnb_cookiesCategories'] ?? null;
					$source     = 'joomla-script-options';
					break;
				}
			}
		}

		if ($config === null && preg_match('#var cpnb_config = (\{.*?\});\s*\n#s', $html, $m) === 1) {
			$config = json_decode($m[1], true);
			$source = 'inline var cpnb_config';

			if (preg_match('#var cpnb_cookiesCategories = (\{.*?\});\s*\n#s', $html, $c) === 1) {
				$categories = json_decode($c[1], true);
			}
		}

		$scriptLoaded = str_contains($html, 'cookies-policy-notification-bar');

		$result = [
			'ok'             => true,
			'url'            => $url,
			'http_status'    => $status,
			'bar_rendered'   => \is_array($config),
			'script_loaded'  => $scriptLoaded,
			'config_source'  => $source,
		];

		if ($redirects !== []) {
			$result['redirects_followed'] = $redirects;
		}

		if ($response['truncated']) {
			$result['truncated'] = 'The page is larger than ' . self::MAX_BYTES . ' bytes; only the start was read.';
		}

		if (!\is_array($config)) {
			$result['why_it_might_be_missing'] = [
				'the system plugin is disabled, or its access level is not Public',
				'this page\'s menu item is excluded (exclude_menu_items_show_notification_bar) or not in the include list',
				'GeoIP targeting hides it for the server\'s own IP country (this check is fetched FROM the server)',
				'a full-page cache is serving a copy rendered before CPNB was configured',
				'the site is offline, or the page errored (see http_status)',
			];

			return ToolResult::json($result);
		}

		$stored  = $this->cpnbStoredParams();
		$lang    = $this->cpnbDefaultLanguageTag();
		$checks  = [];
		$compare = function (string $what, mixed $expected, mixed $actual) use (&$checks): void {
			$checks[] = [
				'check'    => $what,
				'expected' => $expected,
				'rendered' => $actual,
				'match'    => $expected === null || (string) $expected === (string) $actual,
			];
		};

		$compare('position', $stored['position'] ?? null, $config['w357_position'] ?? null);

		if (isset($stored['header_message_' . $lang])) {
			$compare('message (' . $lang . ')', preg_replace("/\r\n|\r|\n/", '<br/>', (string) $stored['header_message_' . $lang]), $config['w357_message'] ?? null);
		}

		foreach (['button_text' => 'w357_buttonText', 'decline_btn_text' => 'w357_buttonDeclineText', 'settings_btn_text' => 'w357_buttonSettingsText'] as $key => $rendered) {
			if (isset($stored[$key . '_' . $lang]) && \array_key_exists($rendered, $config)) {
				$compare($key . ' (' . $lang . ')', $stored[$key . '_' . $lang], $config[$rendered]);
			}
		}

		$renderedCats = [];

		foreach ((array) $categories as $cat) {
			if (\is_array($cat) && isset($cat['cookie_category_id'])) {
				$renderedCats[] = (string) $cat['cookie_category_id'];
			}
		}

		$storedCats = array_map(static fn (array $c): string => (string) ($c['cookie_category_id'] ?? ''), $this->cpnbRows($stored, 'cookie_categories_group'));

		if (\array_key_exists('cookie_categories_group', $stored)) {
			$checks[] = [
				'check'    => 'cookie categories',
				'expected' => $storedCats,
				'rendered' => $renderedCats,
				'match'    => $storedCats === $renderedCats || ($storedCats === [] && $renderedCats !== []),
				'note'     => $storedCats === [] ? 'Stored list is empty, so CPNB rendered its built-in sample categories.' : null,
			];
		}

		$mismatches = array_values(array_filter($checks, static fn (array $c): bool => !$c['match']));

		$result['language_compared'] = $lang;
		$result['rendered'] = [
			'position'   => $config['w357_position'] ?? null,
			'message'    => $config['w357_message'] ?? null,
			'buttons'    => array_filter([
				'accept'   => ($config['w357_display_ok_btn'] ?? '') ? ($config['w357_buttonText'] ?? null) : null,
				'decline'  => ($config['w357_display_decline_btn'] ?? '') ? ($config['w357_buttonDeclineText'] ?? null) : null,
				'cancel'   => ($config['w357_display_cancel_btn'] ?? '') ? ($config['w357_buttonCancelText'] ?? null) : null,
				'settings' => ($config['w357_display_settings_btn'] ?? '') ? ($config['w357_buttonSettingsText'] ?? null) : null,
			], static fn ($v) => $v !== null),
			'categories' => $renderedCats,
		];
		$result['checks']     = $checks;
		$result['all_match']  = $mismatches === [];
		$result['mismatches'] = $mismatches;

		if ($mismatches !== []) {
			$result['hint'] = 'A mismatch right after a save usually means a page cache (Joomla, LiteSpeed, a CDN) is serving an older copy, or the page is in a different language than ' . $lang . '.';
		}

		return ToolResult::json($result);
	}

	/**
	 * The public site root. Under the API application Uri::root() ends in
	 * /api/, which is not where visitors are.
	 */
	private function siteRoot(): string
	{
		$root = $this->liveSite() !== '' ? rtrim($this->liveSite(), '/') . '/' : Uri::root();
		$root = (string) preg_replace('#/api/?$#', '/', $root);

		return rtrim($root, '/') . '/';
	}

	private function liveSite(): string
	{
		return trim((string) Factory::getApplication()->get('live_site', ''));
	}

	/**
	 * Where the page may be fetched from. Without a Live Site URL in Global
	 * Configuration, Uri::root() comes from the request's Host header, which the
	 * caller controls. So: the port must be 80, 443 or the one this server
	 * answered on; the host must be the server's own name (SERVER_NAME) or
	 * resolve to this server's own address; and every address it resolves to
	 * must be a public one, or this server's own. A Live Site URL is the site
	 * owner's own setting and is trusted for all three. Link-local addresses
	 * (cloud metadata) never pass. The address checked is the one used: the
	 * request is pinned to it, and fetch() checks the address it connected to.
	 *
	 * @return array{scheme:string,host:string,port:int,ip:string}
	 */
	private function siteTarget(string $root): array
	{
		$scheme = strtolower((string) parse_url($root, PHP_URL_SCHEME));
		$host   = strtolower(trim((string) parse_url($root, PHP_URL_HOST), '[]'));
		$port   = (int) (parse_url($root, PHP_URL_PORT) ?: ($scheme === 'https' ? 443 : 80));

		if (!\in_array($scheme, ['http', 'https'], true) || $host === '') {
			throw new \RuntimeException('This site\'s address could not be worked out. Set the Live Site URL in Global Configuration.');
		}

		$serverPort = (int) ($_SERVER['SERVER_PORT'] ?? 0);
		$trusted    = $this->liveSite() !== '';

		if (!$trusted && !\in_array($port, [80, 443, $serverPort], true)) {
			throw new \RuntimeException('Refusing to fetch from port ' . $port . ': it is not the port this site answers on. Set the Live Site URL in Global Configuration if the site really uses it.');
		}

		if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
			$ips = [$host];
		} else {
			$ips = gethostbynamel($host) ?: [];

			foreach ((array) @dns_get_record($host, DNS_AAAA) as $record) {
				if (isset($record['ipv6'])) {
					$ips[] = (string) $record['ipv6'];
				}
			}
		}

		if ($ips === []) {
			throw new \RuntimeException('Could not look up this site\'s address (' . $host . ').');
		}

		$serverAddr = (string) ($_SERVER['SERVER_ADDR'] ?? '');
		$serverName = strtolower(trim((string) ($_SERVER['SERVER_NAME'] ?? ''), '[]'));

		// Note: on Apache with UseCanonicalName Off (its default) and on most
		// LiteSpeed set-ups SERVER_NAME is copied from the request's Host header,
		// so there this rule adds nothing and a caller reaching the site as the
		// server's default host can still point the check at another public host
		// (a plain GET whose page is only parsed for the bar). The Live Site URL
		// closes that; the tool description says so.
		$ownIps = array_filter($ips, fn (string $ip): bool => $this->sameIp($ip, $serverAddr));

		if (!$trusted && $host !== $serverName && \count($ownIps) !== \count($ips)) {
			throw new \RuntimeException('Refusing to fetch: the address in this request (' . $host . ') is not this server\'s own name or address. Set the Live Site URL in Global Configuration so the check knows where the site is.');
		}

		foreach ($ips as $ip) {
			if ($this->isLinkLocal($ip)) {
				throw new \RuntimeException('Refusing to fetch: this site\'s address resolves to a link-local address.');
			}

			$local = $this->isLoopback($ip) && ($serverAddr === '' || $this->isLoopback($serverAddr));

			if (!$this->isPublic($ip) && !$trusted && !$this->sameIp($ip, $serverAddr) && !$local) {
				throw new \RuntimeException('Refusing to fetch: this site\'s address resolves to a private address that is not this server. Set the Live Site URL in Global Configuration if the site is reached that way.');
			}
		}

		return ['scheme' => $scheme, 'host' => $host, 'port' => $port, 'ip' => $ips[0]];
	}

	/** Two IP addresses are the same (IPv6 compared as addresses, not as text). */
	private function sameIp(string $a, string $b): bool
	{
		$pa = $a !== '' ? @inet_pton($a) : false;
		$pb = $b !== '' ? @inet_pton($b) : false;

		return $pa !== false && $pa === $pb;
	}

	private function isLinkLocal(string $ip): bool
	{
		return str_starts_with($ip, '169.254.') || preg_match('/^fe[89ab][0-9a-f]:/i', $ip) === 1;
	}

	/**
	 * A globally routable address. Beyond PHP's private and reserved ranges this
	 * refuses shared address space 100.64.0.0/10 (some clouds' metadata lives
	 * there), benchmarking 198.18.0.0/15, NAT64 64:ff9b::/96 and IPv4-mapped
	 * IPv6, which can all lead back inside a network.
	 */
	private function isPublic(string $ip): bool
	{
		$flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | (\defined('FILTER_FLAG_GLOBAL_RANGE') ? FILTER_FLAG_GLOBAL_RANGE : 0);

		if (filter_var($ip, FILTER_VALIDATE_IP, $flags) === false) {
			return false;
		}

		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
			$long = ip2long($ip);

			return !(($long & 0xFFC00000) === (ip2long('100.64.0.0') & 0xFFC00000)
				|| ($long & 0xFFFE0000) === (ip2long('198.18.0.0') & 0xFFFE0000));
		}

		$lower = strtolower($ip);

		return !str_starts_with($lower, '64:ff9b:') && !str_starts_with($lower, '::ffff:');
	}

	private function isLoopback(string $ip): bool
	{
		return str_starts_with($ip, '127.') || $ip === '::1';
	}

	/** Same scheme, host and port as the site. */
	private function sameOrigin(string $url, array $target): bool
	{
		$scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
		$host   = strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]'));
		$port   = (int) (parse_url($url, PHP_URL_PORT) ?: ($scheme === 'https' ? 443 : 80));

		return $scheme === $target['scheme'] && $host === $target['host'] && $port === $target['port'];
	}

	private function resolveLocation(string $from, string $location): string
	{
		if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location) === 1) {
			return $location;
		}

		$scheme = (string) parse_url($from, PHP_URL_SCHEME);

		if (str_starts_with($location, '//')) {
			return $scheme . ':' . $location;
		}

		$port   = parse_url($from, PHP_URL_PORT);
		$origin = $scheme . '://' . parse_url($from, PHP_URL_HOST) . ($port ? ':' . $port : '');

		if (str_starts_with($location, '/')) {
			return $origin . $location;
		}

		$path = (string) (parse_url($from, PHP_URL_PATH) ?: '/');

		// "?x" replaces only the query; "#x" keeps the page.
		if (str_starts_with($location, '?') || str_starts_with($location, '#')) {
			$query = parse_url($from, PHP_URL_QUERY);

			return $origin . $path . (str_starts_with($location, '#') && $query ? '?' . $query : '') . $location;
		}

		$dir = (string) preg_replace('#[^/]*$#', '', $path);

		return $origin . $dir . $location;
	}

	/**
	 * One GET, pinned to the checked address, never following a redirect,
	 * reading at most MAX_BYTES.
	 *
	 * @return array{status:int,body:string,location:string,truncated:bool}
	 */
	private function fetch(string $url, array $target, int $timeout): array
	{
		if (!\function_exists('curl_init')) {
			throw new \RuntimeException('check_cpnb_frontend needs PHP\'s curl extension.');
		}

		$body      = '';
		$location  = '';
		$truncated = false;
		$ip        = str_contains($target['ip'], ':') ? '[' . $target['ip'] . ']' : $target['ip'];
		$ch        = curl_init($url);
		$app       = Factory::getApplication();

		// Joomla's outbound proxy (Global Configuration → Server) is used only for
		// the site's own Live Site URL: through a proxy the address can't be pinned.
		$proxied = $this->liveSite() !== '' && (int) $app->get('proxy_enable', 0) === 1 && trim((string) $app->get('proxy_host', '')) !== '';

		if ($proxied) {
			curl_setopt($ch, CURLOPT_PROXY, trim((string) $app->get('proxy_host')) . ':' . (int) $app->get('proxy_port', 8080));

			if (trim((string) $app->get('proxy_user', '')) !== '') {
				curl_setopt($ch, CURLOPT_PROXYUSERPWD, $app->get('proxy_user') . ':' . $app->get('proxy_pass', ''));
			}
		} else {
			// RESOLVE pins the name; CONNECT_TO forces every connection to the
			// checked address before anything is sent, whatever host curl parses.
			curl_setopt($ch, CURLOPT_RESOLVE, [$target['host'] . ':' . $target['port'] . ':' . $ip]);
			curl_setopt($ch, CURLOPT_CONNECT_TO, ['::' . $ip . ':' . $target['port']]);
		}

		curl_setopt_array($ch, [
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
			CURLOPT_TIMEOUT        => $timeout,
			CURLOPT_HTTPHEADER     => ['User-Agent: Mozilla/5.0 (cs-mcp-for-j check_cpnb_frontend)', 'Cache-Control: no-cache'],
			CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$location): int {
				if (stripos($line, 'Location:') === 0) {
					$location = trim(substr($line, 9));
				}

				return \strlen($line);
			},
			CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$body, &$truncated): int {
				$room = self::MAX_BYTES - \strlen($body);

				if (\strlen($chunk) > $room) {
					$body     .= substr($chunk, 0, max(0, $room));
					$truncated = true;

					return 0;
				}

				$body .= $chunk;

				return \strlen($chunk);
			},
		]);

		curl_exec($ch);
		$errno  = curl_errno($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

		if ($errno !== 0 && !$truncated) {
			// curl_strerror() names the kind of failure without the address or port.
			throw new \RuntimeException('Could not fetch the page: ' . curl_strerror($errno) . '.');
		}

		// Belt and braces: the connection must have gone to the checked address.
		$used = trim((string) curl_getinfo($ch, CURLINFO_PRIMARY_IP), '[]');

		if (!$proxied && $used !== '' && inet_pton($used) !== inet_pton($target['ip'])) {
			throw new \RuntimeException('Refusing the page: the connection did not go to the address that was checked.');
		}

		return ['status' => $status, 'body' => $body, 'location' => $location, 'truncated' => $truncated];
	}
}
