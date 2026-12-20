<?php
/**
 * @package     MCP for CS Kunena SEO
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Seo;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Cache\Cache;
use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;

/**
 * Shared helpers: the plugin's row, its settings schema (read from its own
 * manifest, so a new setting needs no change here), validation, saving, and
 * the guest HTTP fetch + audit used by the check tools.
 */
trait KunenaSeoSupportTrait
{
	/** kunena_seo, so a Tool access rule can pick these out like the add-on's other kunena_ areas. */
	public function getCategory(): string
	{
		return 'kunena_' . parent::getCategory();
	}

	/** Field types in the manifest that are display only, not settings. */
	private static array $ksDisplayTypes = ['note', 'spacer', 'brandheader', 'integrity'];

	/** Kunena's e-mail banner, which Kunena uses as every topic's image. */
	private static string $ksBanner = 'media/kunena/email/hero-wide.png';

	/** The plugin's #__extensions row, or null when it isn't installed. */
	private function ksPluginRow(): ?array
	{
		$query = $this->db->getQuery(true)
			->select($this->db->quoteName(['extension_id', 'enabled', 'params', 'manifest_cache']))
			->from($this->db->quoteName('#__extensions'))
			->where($this->db->quoteName('type') . ' = ' . $this->db->quote('plugin'))
			->where($this->db->quoteName('folder') . ' = ' . $this->db->quote('system'))
			->where($this->db->quoteName('element') . ' = ' . $this->db->quote('cskunenaseo'));

		$row = $this->db->setQuery($query)->loadAssoc();

		return $row ?: null;
	}

	/** Error result when the plugin isn't installed; null when it is. */
	private function ksCheck(): ?ToolResult
	{
		if ($this->ksPluginRow() === null || !is_file($this->ksManifestPath())) {
			return ToolResult::error(
				'CS Kunena SEO (plg_system_cskunenaseo) is not installed on this site. Install it first; this add-on only '
				. 'adds MCP tools for it.'
			);
		}

		return null;
	}

	private function ksManifestPath(): string
	{
		return JPATH_PLUGINS . '/system/cskunenaseo/cskunenaseo.xml';
	}

	private function ksVersion(?array $row): string
	{
		$cache = json_decode((string) ($row['manifest_cache'] ?? ''), true);

		return \is_array($cache) ? (string) ($cache['version'] ?? '') : '';
	}

	/** @return array<string, mixed> Stored params (only what was saved). */
	private function ksStoredParams(): array
	{
		$params = json_decode((string) ($this->ksPluginRow()['params'] ?? ''), true);

		return \is_array($params) ? $params : [];
	}

	/**
	 * Settings schema from the installed manifest: name => type, default, options
	 * (allowed values), min/max, label, description, fieldset.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function ksSchema(): array
	{
		$xml = @simplexml_load_file($this->ksManifestPath());

		if (!$xml) {
			throw new \RuntimeException('Could not read the CS Kunena SEO manifest.');
		}

		Factory::getApplication()->getLanguage()->load('plg_system_cskunenaseo', JPATH_ADMINISTRATOR);

		$schema = [];

		foreach ($xml->xpath('//config/fields/fieldset') ?: [] as $fieldset) {
			foreach ($fieldset->field as $field) {
				$type = strtolower((string) $field['type']);
				$name = (string) $field['name'];

				if ($name === '' || \in_array($type, self::$ksDisplayTypes, true)) {
					continue;
				}

				$entry = [
					'type'        => $type,
					'default'     => (string) $field['default'],
					'label'       => Text::_((string) $field['label']),
					'description' => Text::_((string) $field['description']),
					'fieldset'    => (string) $fieldset['name'],
				];

				if ($field->option->count() > 0) {
					$entry['options'] = [];

					foreach ($field->option as $option) {
						$entry['options'][(string) $option['value']] = Text::_((string) $option);
					}
				}

				foreach (['min', 'max'] as $limit) {
					if ((string) $field[$limit] !== '') {
						$entry[$limit] = (int) $field[$limit];
					}
				}

				$schema[$name] = $entry;
			}
		}

		return $schema;
	}

	/**
	 * Every setting with its effective value.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function ksSettingsView(array $stored, array $schema, bool $withSchema): array
	{
		$out = [];

		foreach ($schema as $name => $entry) {
			$isDefault  = !\array_key_exists($name, $stored) || (string) $stored[$name] === $entry['default'];
			$item       = [
				'value'      => \array_key_exists($name, $stored) ? $stored[$name] : $entry['default'],
				'is_default' => $isDefault,
				'label'      => $entry['label'],
				'group'      => $entry['fieldset'],
			];

			if ($withSchema) {
				$item += array_intersect_key($entry, array_flip(['type', 'default', 'options', 'min', 'max', 'description']));
			}

			$out[$name] = $item;
		}

		return $out;
	}

	/**
	 * Validate a settings patch. Unknown keys and bad values are refused, nothing
	 * is half-applied. null puts a setting back to its default.
	 *
	 * @return array{values: array<string, mixed>, changed: array<int, string>, warnings: array<int, string>}
	 */
	private function ksValidatePatch(array $patch, array $stored, array $schema): array
	{
		$unknown = array_diff(array_keys($patch), array_keys($schema));

		if ($unknown) {
			throw new \InvalidArgumentException(
				'Nothing was saved. Unknown setting(s): ' . implode(', ', $unknown) . '. Known: ' . implode(', ', array_keys($schema)) . '.'
			);
		}

		$values   = $stored;
		$changed  = [];
		$warnings = [];

		foreach ($patch as $name => $value) {
			$entry = $schema[$name];

			if ($value === null) {
				unset($values[$name]);
				$changed[] = $name;
				continue;
			}

			if (\is_bool($value)) {
				$value = $value ? 1 : 0;
			}

			if (!\is_scalar($value)) {
				throw new \InvalidArgumentException("Nothing was saved. $name must be a single value.");
			}

			$value = trim((string) $value);

			if (isset($entry['options'])) {
				if (!\array_key_exists($value, $entry['options'])) {
					throw new \InvalidArgumentException(
						"Nothing was saved. $name must be one of: " . implode(', ', array_map('strval', array_keys($entry['options']))) . '.'
					);
				}
			} elseif ($entry['type'] === 'number') {
				if (!preg_match('/^-?\d+$/', $value)) {
					throw new \InvalidArgumentException("Nothing was saved. $name must be a whole number.");
				}

				$int = (int) $value;

				if ((isset($entry['min']) && $int < $entry['min']) || (isset($entry['max']) && $int > $entry['max'])) {
					throw new \InvalidArgumentException(
						"Nothing was saved. $name must be between " . ($entry['min'] ?? '…') . ' and ' . ($entry['max'] ?? '…') . '.'
					);
				}

				$value = (string) $int;
			} elseif ($entry['type'] === 'url') {
				if ($value !== '') {
					$parts = parse_url($value);

					if (!$parts || !\in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
						throw new \InvalidArgumentException("Nothing was saved. $name must be an http(s) address such as https://www.example.com, or empty.");
					}

					$host = strtolower((string) $parts['host']);

					if (\function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $host)) {
						$host = (string) idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
					}

					if (!preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/', $host) || isset($parts['user']) || isset($parts['pass'])) {
						throw new \InvalidArgumentException("Nothing was saved. $name must be an http(s) address such as https://www.example.com, or empty.");
					}

					if (($parts['path'] ?? '/') !== '/' && ($parts['path'] ?? '') !== '') {
						$warnings[] = "$name: only the scheme, host and port are kept; the path \"{$parts['path']}\" was left out.";
					}

					$scheme = strtolower((string) $parts['scheme']);
					$port   = (int) ($parts['port'] ?? 0);
					$value  = $scheme . '://' . $host . ($port > 0 && $port !== ($scheme === 'https' ? 443 : 80) ? ':' . $port : '');
				}
			} elseif ($entry['type'] === 'media') {
				$path = (string) strtok($value, '#');

				if ($value !== '' && (str_contains($path, '..') || preg_match('#^(?!https?://)[a-z][a-z0-9+.-]*:#i', $path) || str_contains($path, '<'))) {
					throw new \InvalidArgumentException("Nothing was saved. $name must be a path inside the site such as images/forum-logo.png, or an http(s) address.");
				}

				if ($value !== '' && !preg_match('#^https?://#i', $path) && !is_file(JPATH_ROOT . '/' . ltrim($path, '/'))) {
					$warnings[] = "$name: no file at /" . ltrim($path, '/') . ' yet.';
				}
			} else {
				// A setting type this add-on doesn't know how to check is not written.
				throw new \InvalidArgumentException("Nothing was saved. $name can't be changed with this tool; change it in the plugin's settings.");
			}

			if (!\array_key_exists($name, $stored) || (string) $stored[$name] !== $value) {
				$changed[] = $name;
			}

			$values[$name] = $value;
		}

		return ['values' => $values, 'changed' => $changed, 'warnings' => $warnings];
	}

	/** Write the params and clean the page cache, so the next visitor gets the new head. */
	private function ksSave(array $values): void
	{
		$row   = $this->ksPluginRow();
		$table = new \Joomla\CMS\Table\Extension($this->db);

		if (!$table->load((int) $row['extension_id'])) {
			throw new \RuntimeException('CS Kunena SEO\'s extension row could not be read; nothing was saved.');
		}

		$table->params = json_encode($values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

		// The same events the plugin's Options screen fires, so User Actions Log
		// and other listeners see the change, and one may refuse it.
		$dispatcher = Factory::getApplication()->getDispatcher();
		$args       = ['context' => 'com_plugins.plugin', 'subject' => $table, 'isNew' => false, 'data' => ['params' => $values]];
		$before     = new \Joomla\CMS\Event\Model\BeforeSaveEvent('onExtensionBeforeSave', $args);
		$dispatcher->dispatch('onExtensionBeforeSave', $before);

		if (\in_array(false, (array) $before->getArgument('result', []), true)) {
			throw new \RuntimeException('Another extension refused the change; nothing was saved.');
		}

		if (!$table->store()) {
			throw new \RuntimeException('The settings could not be saved.');
		}

		$dispatcher->dispatch('onExtensionAfterSave', new \Joomla\CMS\Event\Model\AfterSaveEvent('onExtensionAfterSave', $args));
		$this->ksCleanCaches();
	}

	/** @return array<int, string> Cache groups cleaned. */
	private function ksCleanCaches(): array
	{
		$cleaned = [];

		foreach (['page', 'com_kunena', 'com_plugins'] as $group) {
			try {
				/** @var Cache $cache */
				$cache = Factory::getCache($group, '');
				$cache->setCaching(true);
				$cache->clean($group);
				$cleaned[] = $group;
			} catch (\Throwable $e) {
				// Best effort; reported by omission.
			}
		}

		return $cleaned;
	}

	/**
	 * Every tool here needs what the add-on's other tools need: a signed-in
	 * account with core.manage on com_kunena (Kunena's administrator).
	 */
	private function ksRequireManage(User $actor): void
	{
		if ($actor->guest || !$actor->authorise('core.manage', 'com_kunena')) {
			throw new \RuntimeException('This account lacks core.manage on com_kunena, which Kunena\'s administrator requires.');
		}
	}

	/** Changing settings needs the same rights as the plugin's Options screen. */
	private function ksRequireEdit(User $actor): void
	{
		if (!$actor->authorise('core.manage', 'com_plugins') || !$actor->authorise('core.edit', 'com_plugins')) {
			throw new \RuntimeException(
				'Changing CS Kunena SEO settings needs the rights to manage and edit plugins (core.manage + core.edit on com_plugins).'
			);
		}
	}

	/**
	 * Front-end root, scheme://host[:port][/subfolder], no trailing slash.
	 *
	 * Trusted sources first: the plugin's "Site address", then Joomla's
	 * $live_site. Only without both does it fall back to Uri::root(), which comes
	 * from the request's Host header (get_kunena_seo_status warns about that).
	 */
	private function ksSiteRoot(): string
	{
		$configured = trim((string) ($this->ksStoredParams()['site_url'] ?? ''));

		if ($configured === '') {
			$configured = trim((string) Factory::getApplication()->get('live_site', ''));
		}

		if ($configured !== '' && preg_match('#^https?://[^/]+#i', $configured, $m)) {
			return rtrim($m[0] . (string) Uri::root(true), '/');
		}

		return rtrim(preg_replace('#/api/?$#', '', rtrim(Uri::root(), '/')) ?? Uri::root(), '/');
	}

	/** Is a site address configured (plugin "Site address" or $live_site)? */
	private function ksHasTrustedRoot(): bool
	{
		return trim((string) ($this->ksStoredParams()['site_url'] ?? '')) !== ''
			|| trim((string) Factory::getApplication()->get('live_site', '')) !== '';
	}

	/** host:port of an address, default ports filled in; null when not http(s). */
	private function ksHostPort(string $url): ?string
	{
		$parts  = parse_url($url);
		$scheme = strtolower((string) ($parts['scheme'] ?? ''));

		if (!\in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
			return null;
		}

		return strtolower((string) $parts['host']) . ':' . (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
	}

	/**
	 * GET a page of this site as a guest, following redirects by hand (at most 5)
	 * so the address the page finally answers at is known.
	 *
	 * Only this site's host is fetched, on the site root's own port or the
	 * standard 80/443 (an http → https redirect is normal).
	 *
	 * @return array{status: int, url: string, redirects: array<int, string>, body: string}
	 */
	private function ksFetch(string $url, int $timeout = 15): array
	{
		$root      = $this->ksSiteRoot();
		$host      = strtolower((string) parse_url($root, PHP_URL_HOST));
		$allowed   = [$this->ksHostPort($root), $host . ':80', $host . ':443'];
		if (!$this->ksHasTrustedRoot() && !$this->ksPublicHost($host)) {
			throw new \RuntimeException(
				'No site address is set and this request\'s host is not a public name, so no page is fetched. '
				. 'Set the plugin\'s Site address first (set_kunena_seo_settings site_url).'
			);
		}

		$cap       = 3_000_000;
		$http      = HttpFactory::getHttp([
			'follow_location' => false,
			'transport.curl'  => [
				CURLOPT_MAXFILESIZE      => $cap,
				CURLOPT_NOPROGRESS       => false,
				CURLOPT_XFERINFOFUNCTION => static fn ($ch, $total, $now) => $now > $cap ? 1 : 0,
			],
		]);
		$redirects = [];
		$headers   = ['User-Agent' => 'Mozilla/5.0 (compatible; MCP-for-Kunena-SEO-check; +https://www.cybersalt.com/extensions/mcp-for-kunena)'];

		for ($i = 0; $i < 6; $i++) {
			if (!\in_array($this->ksHostPort($url), $allowed, true)) {
				throw new \RuntimeException('Refusing to fetch an address that is not on this site (host and port must match): ' . $url);
			}

			try {
				$response = $http->get($url, $headers, $timeout);
			} catch (\Throwable $e) {
				throw new \RuntimeException('Could not fetch ' . $url . ' (no answer in ' . $timeout . ' s, or the page is larger than 3 MB).');
			}

			$status   = $response->getStatusCode();
			$location = trim($response->getHeaderLine('Location'));

			if ($status >= 300 && $status < 400 && $location !== '') {
				$redirects[] = $status . ' ' . $location;
				$url         = $this->ksResolve($url, $location);
				continue;
			}

			return ['status' => $status, 'url' => $url, 'redirects' => $redirects, 'body' => substr((string) $response->getBody(), 0, $cap)];
		}

		throw new \RuntimeException('More than 5 redirects from ' . $url);
	}

	/**
	 * Without a configured site address the host comes from the request: fetch
	 * only a DNS name whose addresses are all public (never an IP literal, a
	 * private, loopback, link-local or reserved address).
	 */
	private function ksPublicHost(string $host): bool
	{
		if ($host === '' || str_contains($host, ':') || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
			return false;
		}

		$ips = gethostbynamel($host) ?: [];

		foreach (\function_exists('dns_get_record') ? (@dns_get_record($host, DNS_AAAA) ?: []) : [] as $record) {
			$ips[] = (string) ($record['ipv6'] ?? '');
		}

		if (!$ips) {
			return false;
		}

		foreach ($ips as $ip) {
			if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
				return false;
			}
		}

		return true;
	}

	/** A redirect's Location resolved against the address that sent it. */
	private function ksResolve(string $from, string $location): string
	{
		if (preg_match('#^https?://#i', $location)) {
			return $location;
		}

		$origin = (string) preg_replace('#^(https?://[^/?\#]+).*$#i', '$1', $from);

		if (str_starts_with($location, '//')) {
			return (string) parse_url($from, PHP_URL_SCHEME) . ':' . $location;
		}

		if (str_starts_with($location, '/')) {
			return $origin . $location;
		}

		$path = (string) parse_url($from, PHP_URL_PATH);
		$dir  = str_ends_with($path, '/') ? $path : rtrim(\dirname($path), '/') . '/';

		return $origin . ($dir === '' ? '/' : $dir) . ltrim($location, '/');
	}

	/** Kunena BBCode (not just square brackets such as "[Solved]") in a text. Same tag list as the plugin. */
	private function ksHasBbcode(string $text): bool
	{
		return (bool) preg_match(
			'#\[/?(?:b|i|u|s|strike|sub|sup|size|color|font|highlight|center|left|right|justify|indent|list|ul|ol|li|\*|table|tr|td|th|br|hr|url|email|img|image|file|attachment|video|ebay|map|tweet|instagram|soundcloud|article|quote|code|spoiler|hide|confidential|private|module|acronym|pre|tt|h[1-6]|youtube|vimeo)(?![a-z0-9])[^\]]*(?:\]|$)#i',
			$text
		);
	}

	/**
	 * What a search engine reads from a page's head, plus a list of problems.
	 *
	 * @param   string  $kind  topic | category | index
	 *
	 * @return array<string, mixed>
	 */
	private function ksInspect(array $fetch, string $kind): array
	{
		$html   = $fetch['body'];
		$issues = [];

		if (preg_match_all('#<link\b[^>]*\brel=["\']canonical["\'][^>]*>#i', $html, $links) === false) {
			return ['status' => $fetch['status'], 'url' => $fetch['url'], 'redirects' => $fetch['redirects'],
				'canonical' => [], 'meta' => [], 'jsonld_types' => [], 'posting' => null,
				'issues' => ['The page head could not be read (the server\'s pattern limits were reached).'], 'ok' => false];
		}
		$canonicals = [];

		foreach ($links[0] as $tag) {
			if (preg_match('#\bhref=["\']([^"\']*)#i', $tag, $h)) {
				$canonicals[] = html_entity_decode($h[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
			}
		}

		$meta = [];

		foreach (['description', 'og:description', 'twitter:description', 'og:image', 'twitter:image', 'og:url', 'robots'] as $key) {
			if (preg_match('#<meta\b[^>]*\b(?:name|property)=["\']' . preg_quote($key, '#') . '["\'][^>]*\bcontent=["\']([^"\']*)#i', $html, $m)) {
				$meta[$key] = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
			}
		}

		$posting = null;
		$types   = [];

		if (preg_match_all('#<script\b[^>]*application/ld\+json[^>]*>(.*?)</script>#is', $html, $blocks)) {
			foreach ($blocks[1] as $raw) {
				$data = json_decode(trim($raw), true);

				if (!\is_array($data)) {
					$issues[] = 'A JSON-LD block is not valid JSON.';
					continue;
				}

				$type = \is_string($data['@type'] ?? null) ? $data['@type'] : '';

				// SEO extensions (4SEO and others) put several items in one @graph block.
				if ($type === '' && \is_array($data['@graph'] ?? null)) {
					$inner = array_filter(array_map(
						static fn ($item) => \is_array($item) && \is_string($item['@type'] ?? null) ? $item['@type'] : '',
						$data['@graph']
					));
					$type  = 'graph: ' . implode(', ', $inner);
				}

				$types[] = $type;

				if ($type === 'DiscussionForumPosting') {
					$posting = $data;
				}
			}
		}

		if ($fetch['status'] !== 200) {
			$issues[] = 'The page answers ' . $fetch['status'] . ' to a guest, so search engines can\'t index it.';
		}

		if ($fetch['status'] === 200) {
			if (!$canonicals) {
				$issues[] = 'No canonical link.';
			} elseif (\count($canonicals) > 1) {
				$issues[] = \count($canonicals) . ' canonical links; there should be one.';
			}

			foreach ($canonicals as $canonical) {
				if (!preg_match('#^https?://#i', $canonical)) {
					$issues[] = 'Canonical "' . $canonical . '" is not a full address.';
				}
			}

			foreach (['description', 'og:description', 'twitter:description'] as $key) {
				if (isset($meta[$key]) && $this->ksHasBbcode($meta[$key])) {
					$issues[] = "$key still contains BBCode.";
				}
			}

			foreach (['og:image', 'twitter:image'] as $key) {
				if (isset($meta[$key]) && str_contains($meta[$key], self::$ksBanner)) {
					$issues[] = "$key is Kunena's e-mail banner.";
				}
			}

			if ($kind === 'topic') {
				$issues = array_merge($issues, $this->ksAuditPosting($posting));
			}
		}

		return [
			'url'          => $fetch['url'],
			'status'       => $fetch['status'],
			'redirects'    => $fetch['redirects'],
			'canonical'    => $canonicals,
			'meta'         => $meta,
			'jsonld_types' => $types,
			'posting'      => $posting,
			'issues'       => $issues,
			'ok'           => $issues === [],
		];
	}

	/** @return array<int, string> */
	private function ksAuditPosting(?array $posting): array
	{
		if ($posting === null) {
			return ['No DiscussionForumPosting structured data.'];
		}

		$issues = [];

		// Kunena's own block has mainEntityOfPage as an object whose "name" is a URL.
		if (\is_array($posting['mainEntityOfPage'] ?? null)) {
			$issues[] = 'This is still Kunena\'s own DiscussionForumPosting: the plugin is off, its "Topic structured data" setting is Off, or the page is cached from before.';
		}

		if (empty($posting['author']['name'])) {
			$issues[] = 'author.name is missing (Google requires it).';
		}

		if (empty($posting['datePublished'])) {
			$issues[] = 'datePublished is missing (Google requires it).';
		}

		if (empty($posting['text']) && empty($posting['image'])) {
			$issues[] = 'Neither text nor image (Google requires one of them).';
		}

		if (isset($posting['image']) && \is_string($posting['image']) && str_contains($posting['image'], self::$ksBanner)) {
			$issues[] = 'image is Kunena\'s e-mail banner.';
		}

		$stats = $posting['interactionStatistic'] ?? [];
		$stats = isset($stats['@type']) ? [$stats] : (array) $stats;

		foreach ($stats as $stat) {
			if (!preg_match('#^https?://schema\.org/[A-Za-z]+Action$#', (string) ($stat['interactionType'] ?? ''))) {
				$issues[] = 'interactionStatistic.interactionType "' . ($stat['interactionType'] ?? '') . '" is not a schema.org action.';
			}
		}

		return $issues;
	}

	/** Non-SEF address of a Kunena topic, from its row. */
	private function ksTopicAddress(int $topicId): ?string
	{
		$query = $this->db->getQuery(true)
			->select($this->db->quoteName(['id', 'category_id']))
			->from($this->db->quoteName('#__kunena_topics'))
			->where($this->db->quoteName('id') . ' = ' . $topicId);

		$row = $this->db->setQuery($query)->loadAssoc();

		if (!$row) {
			return null;
		}

		$itemId = $this->ksKunenaItemId();

		return 'index.php?option=com_kunena&view=topic&catid=' . (int) $row['category_id'] . '&id=' . (int) $row['id']
			. ($itemId > 0 ? '&Itemid=' . $itemId : '');
	}

	/** The published Kunena home menu item (its link carries &defaultmenu=N), or 0. */
	private function ksKunenaItemId(): int
	{
		return (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName('id'))
				->from($this->db->quoteName('#__menu'))
				->where($this->db->quoteName('client_id') . ' = 0')
				->where($this->db->quoteName('published') . ' = 1')
				->where($this->db->quoteName('link') . ' LIKE ' . $this->db->quote('index.php?option=com_kunena&view=home%'))
				->order($this->db->quoteName('id') . ' ASC'),
			0,
			1
		)->loadResult();
	}

	/** Is Kunena installed? */
	private function ksKunenaVersion(): ?string
	{
		$query = $this->db->getQuery(true)
			->select($this->db->quoteName('manifest_cache'))
			->from($this->db->quoteName('#__extensions'))
			->where($this->db->quoteName('type') . ' = ' . $this->db->quote('component'))
			->where($this->db->quoteName('element') . ' = ' . $this->db->quote('com_kunena'));

		$cache = $this->db->setQuery($query)->loadResult();

		if ($cache === null) {
			return null;
		}

		$decoded = json_decode((string) $cache, true);

		return \is_array($decoded) ? (string) ($decoded['version'] ?? '') : '';
	}
}
