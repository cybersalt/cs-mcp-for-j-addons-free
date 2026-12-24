<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools;

\defined('_JEXEC') or die;

/**
 * The settings of Google Structured Data that both editions have, under names a
 * person can read.
 *
 * A setting is [where it is stored, kind, default, description]. Before the first
 * save there is no row at all; gsConfigBase() is what a first save starts from.
 */
trait GsdSettingsTrait
{
	protected static array $gsNetworks = ['facebook', 'x', 'instagram', 'tiktok', 'linkedin', 'pinterest', 'youtube'];

	/** @return array<string, array{0: string, 1: string, 2: mixed, 3: string}> */
	protected function gsSettings(): array
	{
		return [
			'site_type'          => ['kg.type', 'site_type', 'Organization', 'Is the site of an Organization or a Person?'],
			'site_name'          => ['kg.name', 'line', '', 'Name for search results. Empty: the site name of Joomla.'],
			'alternate_name'     => ['kg.alternateName', 'line', '', 'Second name, such as an abbreviation.'],
			'description'        => ['kg.description', 'line', '', 'What the site or organization is. Empty: Joomla\'s site description.'],
			'logo'               => ['kg.logo', 'image', '', 'Path of an image on this site, such as images/logo.png.'],
			'country'            => ['kg.addressCountry', 'country', '', 'Two-letter country code of the address, such as CA.'],
			'social_profiles'    => ['kg.sameAs', 'profiles', [], 'Web addresses of the profiles, by network: ' . implode(', ', self::$gsNetworks) . ', and other (a list). A network you leave out stays; an empty text takes it away.'],
			'breadcrumbs'        => ['breadcrumbs_enabled', 'bool', true, 'Print a BreadcrumbList.'],
			'breadcrumbs_include_home' => ['include_home', 'bool', true, 'Start the breadcrumbs with the home page.'],
			'breadcrumbs_home_name' => ['breadcrumbs_home', 'line', '', 'Name of the home page in the breadcrumbs. Empty: Home.'],
			'remove_joomla_breadcrumb_markup' => ['remove_joomla_breadcrumb_schema', 'bool', false, 'Take out the breadcrumb markup Joomla\'s own module prints. Does nothing while wait_for_page is on.'],
			'run_content_plugins' => ['preparecontent', 'bool', false, 'Run content plugins (shortcodes) on texts before they go into the markup.'],
			'minify'             => ['minifyjson', 'bool', false, 'Print the markup without line breaks.'],
			'wait_for_page'      => ['wait_page_render', 'bool', false, 'Add the markup when the page is finished, at its end.'],
			'usage_tracking'     => ['usage_tracking', 'bool', false, 'Let Google Structured Data send usage figures to its maker.'],
			'debug'              => ['debug', 'bool', false, 'Show debug information at the end of pages, to Super Users.'],
			'custom_code'        => ['customcode', 'code', '', 'The Custom Code box of the settings. Version 6.2.3 stores it and does not print it on pages; markup of your own goes into an item of the type custom_code (Pro). Needs an account whose text filters allow raw HTML.'],
		];
	}

	/** What Google Structured Data does before anybody saved its settings, in the way its form stores it. */
	protected function gsConfigBase(): array
	{
		return $this->gsConfig() ?? [
			'kg' => ['type' => 'Organization', 'name' => '', 'alternateName' => '', 'description' => '', 'logo' => '', 'addressCountry' => '', 'sameAs' => array_fill_keys([...self::$gsNetworks, 'other_profiles'], '')]
				+ ($this->gsIsPro() ? ['publish' => 'home'] : []),
			'breadcrumbs_enabled' => '1',
			'include_home'        => '1',
			'breadcrumbs_home'    => '',
			'remove_joomla_breadcrumb_schema' => '0',
			'preparecontent'      => '0',
			'minifyjson'          => '0',
			'wait_page_render'    => '0',
			'usage_tracking'      => '0',
			'debug'               => '0',
			'customcode'          => '',
		];
	}

	protected function gsSettingsSchema(array $settings): array
	{
		$out = [];
		foreach ($settings as $name => [, $kind, , $about]) {
			$out[$name] = ['description' => $about] + match ($kind) {
				'bool'      => ['type' => 'boolean'],
				'site_type' => ['type' => 'string', 'enum' => ['Organization', 'Person']],
				'profiles'  => ['type' => 'object'],
				'rows', 'ids' => ['type' => 'array'],
				default     => ['type' => 'string'],
			};
		}

		return $out;
	}

	protected function gsReadSettings(array $settings, array $config): array
	{
		$out = [];
		foreach ($settings as $name => [$path, $kind, $default]) {
			$v          = $this->gsAt($config, $path);
			$out[$name] = match (true) {
				$kind === 'bool'     => $v === null ? $default : in_array((string) (is_scalar($v) ? $v : ''), ['1', 'true'], true),
				$kind === 'profiles' => $this->gsProfilesOut($v),
				$kind === 'image'    => is_string($v) ? (string) preg_replace('/#joomlaImage:.*$/', '', $v) : $default,
				is_scalar($v)        => (string) $v !== '' ? (string) $v : (string) $default,
				is_array($v)         => $v,
				default              => $default,
			};
		}

		return $out;
	}

	protected function gsAt(array $config, string $path): mixed
	{
		foreach (explode('.', $path) as $step) {
			if (!is_array($config) || !array_key_exists($step, $config)) {
				return null;
			}
			$config = $config[$step];
		}

		return $config;
	}

	protected function gsPut(array &$config, string $path, mixed $value): void
	{
		$at = &$config;
		foreach (explode('.', $path) as $step) {
			if (!is_array($at)) {
				$at = [];
			}
			$at = &$at[$step];
		}
		$at = $value;
	}

	protected function gsApplySettings(array $sent, array $settings, array $config): array
	{
		foreach ($sent as $name => $v) {
			[$path, $kind] = $settings[$name];
			$this->gsPut($config, $path, match ($kind) {
				'bool'      => $this->gsBool($v, $name) ? '1' : '0',
				'site_type' => $this->gsEnum($v, $name, ['Organization', 'Person']),
				'image'     => $v === '' ? '' : $this->gsFile($v, $name, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg']),
				'country'   => $v === '' ? '' : $this->gsCountry($v, $name),
				'code'      => $this->gsCode($v, $name),
				'email'     => $v === '' ? '' : $this->gsNoBraces($this->gsEmail($v, $name), $name),
				'day'       => $v === '' ? '' : $this->gsDate($v, $name, false),
				'profiles'  => $this->gsProfilesIn($v, $name, $this->gsAt($config, $path)),
				'line'      => $this->gsNoBraces($this->gsPlain($v, $name, 1000), $name),
			});
		}

		return $config;
	}

	/**
	 * Settings are themselves the values behind {gsd.sitename}, {gsd.site.description} and the like.
	 * A setting with such a tag in it can lead back to itself, and then a page never gets done.
	 */
	protected function gsNoBraces(string $v, string $label): string
	{
		if (preg_match('/[{}]/', $v)) {
			$this->gsBad("$label is plain text, without smart tags or the characters { and }; got " . $this->gsShow($v) . '.');
		}

		return $v;
	}

	/** Settings that hold a smart tag, and how many published articles hold one of an item in their own text. */
	protected function gsTagsInValues(array $config): array
	{
		$out  = [];
		$walk = function (mixed $v, string $path) use (&$walk, &$out): void {
			if (is_array($v)) {
				foreach ($v as $k => $x) {
					$walk($x, $path === '' ? (string) $k : "$path.$k");
				}
			} elseif (is_string($v) && stripos($v, '{gsd.') !== false) {
				$out[] = $path;
			}
		};
		$walk(is_array($config['kg'] ?? null) ? $config['kg'] : [], '');
		$db    = $this->db;
		$query = $db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__content'))->where($db->quoteName('state') . ' = 1');
		$like  = [];
		foreach (['title', 'introtext', 'fulltext', 'metadesc'] as $column) {
			$like[] = $db->quoteName($column) . ' LIKE ' . $db->quote('%{gsd.%');
		}
		$db->setQuery($query->where('(' . implode(' OR ', $like) . ')'));

		return [$out, (int) $db->loadResult()];
	}

	/**
	 * Contact details of the site that visitors can read in the source of its pages, by the
	 * place that prints them: site for the site details (Google Structured Data Pro prints
	 * them, the free edition doesn't) and the id of an item that takes one from there, on
	 * whatever pages the site details are.
	 *
	 * @param array<string, int[]> $items gsItemsWithSiteContacts()
	 *
	 * @return array<string, array<string, string>> place => value => what it is
	 */
	protected function gsPublicContacts(array $config, array $items): array
	{
		$kg  = is_array($config['kg'] ?? null) ? $config['kg'] : [];
		$out = [];
		$set = array_filter(array_intersect_key($kg, ['email' => 1, 'telephone' => 1]), static fn ($v) => is_string($v) && trim($v) !== '');
		foreach ($set as $name => $value) {
			foreach ($items[$name] ?? [] as $id) {
				$out[(string) $id][$value] = $name;
			}
		}
		if (!$this->gsIsPro() || (string) (is_scalar($kg['publish'] ?? 'home') ? $kg['publish'] ?? 'home' : 'home') === '0') {
			return $out;
		}
		$out['site'] = array_flip($set);
		foreach (($kg['type'] ?? 'Organization') !== 'Person' && is_array($kg['contactPoint'] ?? null) ? $kg['contactPoint'] : [] as $row) {
			foreach (['telephone', 'email'] as $name) {
				if (is_array($row) && is_string($row[$name] ?? null) && trim($row[$name]) !== '') {
					$out['site'][$row[$name]] ??= "$name of a contact point";
				}
			}
		}

		return $out;
	}

	/** One sentence on contact details that go public between two states of the settings, or null. */
	protected function gsNewPublicContacts(array $before, array $after): ?string
	{
		$items = $this->gsItemsWithSiteContacts();
		$was   = $this->gsPublicContacts($before, $items);
		$new   = [];
		foreach ($this->gsPublicContacts($after, $items) as $place => $values) {
			if (($more = array_diff_key($values, $was[$place] ?? [])) !== []) {
				$new[$place] = $more;
			}
		}
		$list = fn (array $values): string => implode(', ', array_map(fn ($value, $what) => $what . ' ' . $this->gsShow((string) $value), array_keys($values), $values));
		$out  = isset($new['site']) ? ['in the source of ' . $this->gsSitePages($after) . ': ' . $list($new['site'])] : [];
		unset($new['site']);
		foreach (array_slice($new, 0, 20, true) as $id => $values) {
			$row   = $this->gsRow((int) $id);
			$out[] = 'in the source of the pages of ' . $this->gsName($row) . ' (' . $row['plugin'] . ', ' . $this->gsWhere($row) . '), which prints it on whatever pages the site details are: ' . $list($values);
		}
		if (count($new) > 20) {
			$out[] = 'on the pages of ' . $this->gsCount(count($new) - 20, 'more item') . ' that print it';
		}

		return $out === [] ? null : implode('; and ', $out) . '.';
	}

	/**
	 * Items that show now and take the email address or the telephone number from the site details.
	 *
	 * @return array{email: int[], telephone: int[]}
	 */
	protected function gsItemsWithSiteContacts(): array
	{
		$out    = ['email' => [], 'telephone' => []];
		$states = $this->gsIntegrationStates();
		foreach ($this->gsRows() as $id => $row) {
			if ((int) $row['state'] !== 1 || ($states[$row['plugin']] ?? false) !== true || !$this->gsPrints((string) $row['contenttype']) || !$this->gsComponentThere((string) $row['plugin'])) {
				continue;
			}
			$from = implode(' ', array_keys($this->gsContacts($row)));
			foreach (array_keys($out) as $name) {
				if (str_contains($from, "(gsd.site.$name)")) {
					$out[$name][] = $id;
				}
			}
		}

		return $out;
	}

	/** The pages the site details are on. */
	private function gsSitePages(array $config): string
	{
		$pages = array_map('strval', array_values((array) ($config['kg']['publish_pages'] ?? [])));

		return ($config['kg']['publish'] ?? 'home') === 'custom' ? 'the pages of the menu items ' . implode(', ', array_slice($pages, 0, 20)) . (count($pages) > 20 ? ' and more' : '') : 'the home page';
	}

	/** Is there a list of the schema cleaner without this type switched on? Without a list Google Structured Data uses its own. */
	protected function gsCleanerLacks(array $config, string $type): bool
	{
		$rows = $config['removemicrodata'] ?? null;
		if (!$this->gsIsPro() || !is_array($rows)) {
			return false;
		}
		foreach ($rows as $row) {
			if (is_array($row) && !empty($row['enabled']) && strcasecmp(trim((string) ($row['name'] ?? '')), $type) === 0) {
				return false;
			}
		}

		return true;
	}

	protected function gsCountry(mixed $v, string $label): string
	{
		$v = is_string($v) ? strtoupper(trim($v)) : $v;
		if (!is_string($v) || !array_key_exists($v, $this->gsList('countries'))) {
			$this->gsBad("$label must be a two-letter country code, such as CA; got " . $this->gsShow($v) . '.');
		}

		return $v;
	}

	protected function gsProfilesIn(mixed $v, string $label, mixed $now): array
	{
		$known = [...self::$gsNetworks, 'other'];
		if (!is_array($v) || $v === [] || array_is_list($v) || ($more = array_diff(array_map('strval', array_keys($v)), $known)) !== []) {
			$this->gsBad("$label must be an object with one or more of " . implode(', ', $known) . '; got ' . $this->gsShow($v) . '.');
		}
		$out = (is_array($now) ? $now : []) + array_fill_keys([...self::$gsNetworks, 'other_profiles'], '');
		foreach ($v as $name => $url) {
			if ($name !== 'other') {
				$out[$name] = $url === '' ? '' : $this->gsUrl($url, "$label.$name");
				continue;
			}
			if (!is_array($url) || !array_is_list($url) || count($url) > 50) {
				$this->gsBad("$label.other must be a list of at most 50 web addresses; [] for none.");
			}
			$out['other_profiles'] = implode("\n", array_map(fn ($u) => $this->gsUrl($u, "$label.other (each one)"), $url));
		}

		return $out;
	}

	protected function gsProfilesOut(mixed $v): array|\stdClass
	{
		$out = [];
		foreach (is_array($v) ? $v : [] as $name => $url) {
			if (!is_string($url) || trim($url) === '') {
				continue;
			}
			if ($name === 'other_profiles') {
				$out['other'] = array_values(array_filter(array_map('trim', explode("\n", $url)), static fn ($u) => $u !== ''));
			} else {
				$out[(string) $name] = $url;
			}
		}

		return $out ?: new \stdClass();
	}
}
