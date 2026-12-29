<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;

/**
 * Page rules (Pro): on which pages a code runs. An asset has a list of pages to include,
 * a list to exclude, or none; one match is enough, and exclude wins.
 */
trait EasycustomcodeRulesTrait
{
	private array $ecMenuTitles = [];

	/** The rules in the form the extension works with; [] means every page. */
	protected function ecRules(mixed $rules): array
	{
		if ($this->ecLibrary() && class_exists(\Web357\EasyCustomCode\RuleMatcher::class)) {
			return \Web357\EasyCustomCode\RuleMatcher::normalize($rules);
		}
		$rules = is_string($rules) ? json_decode($rules, true) : $rules;

		return is_array($rules) ? $rules : [];
	}

	/** On which pages the site runs this asset, in words. */
	protected function ecReach(array $row): string
	{
		$rules = $this->ecRules($row['rules'] ?? '');
		if (!$this->ecRunsAsPro()) {
			return 'on every page of the site, error pages too' . ($rules === [] ? '' : ' (its stored page rules have no effect in the free edition)');
		}
		$in  = $this->ecEntries($rules, 'include');
		$not = $this->ecEntries($rules, 'exclude');
		if ($in === [] && $not === []) {
			return 'on every page of the site, error pages too';
		}

		return ($in === [] ? 'on every page of the site' : 'only on pages that match ' . (count($in) === 1 ? '' : 'at least one of these: ') . implode('; ', $in))
			. ($not === [] ? '' : ($in === [] ? ', except pages that match ' : ', and never on pages that match ') . implode('; ', $not));
	}

	/** @return string[] the entries of one list, in words */
	protected function ecEntries(array $rules, string $mode): array
	{
		$out = [];
		foreach ((array) ($rules['menu_items'][$mode] ?? []) as $id) {
			$title = $this->ecMenuTitle((int) $id);
			$out[] = 'menu item ' . (int) $id . ($title === null ? ' (not on this site)' : ' ' . $this->ecShow($title, 50));
		}
		foreach ((array) ($rules['urls'][$mode] ?? []) as $url) {
			$out[] = 'address ' . $this->ecShow((string) $url, 80);
		}
		foreach ((array) ($rules['components'][$mode] ?? []) as $c) {
			$out[] = $this->ecComponentText((array) $c);
		}
		foreach ((array) ($rules['languages'][$mode] ?? []) as $tag) {
			$out[] = 'language ' . $tag;
		}
		foreach ((array) ($rules['devices'][$mode] ?? []) as $device) {
			$out[] = 'device ' . $device;
		}

		return $out;
	}

	/** com_content/article/12, as the screen writes it */
	protected function ecComponentText(array $c): string
	{
		return implode('/', array_filter([$c['option'] ?? '', $c['view'] ?? (isset($c['id']) ? '*' : ''), isset($c['id']) ? (string) $c['id'] : ''], static fn ($part) => $part !== ''));
	}

	/** Title of a menu item of the site; null when it does not exist. */
	protected function ecMenuTitle(int $id): ?string
	{
		if (!array_key_exists($id, $this->ecMenuTitles)) {
			$this->ecMenuTitles[$id] = $this->ecMenuRow($id)['title'] ?? null;
		}

		return $this->ecMenuTitles[$id];
	}

	protected function ecMenuRow(int $id): ?array
	{
		$db = $this->db;

		return $db->setQuery($this->ecQuery()->select($db->quoteName(['id', 'title', 'link', 'type', 'language', 'published', 'home', 'access', 'params', 'publish_up', 'publish_down', 'parent_id']))->from($db->quoteName('#__menu'))
			->where($db->quoteName('client_id') . ' = 0')->where($db->quoteName('id') . ' > 1')->where($db->quoteName('id') . ' = ' . $id))->loadAssoc() ?: null;
	}

	/** Is this menu item itself published now, and inside its own dates? ecMenuClosed() looks at the rest too. */
	protected function ecMenuLive(array $item): bool
	{
		$now = gmdate('Y-m-d H:i:s');

		return (int) $item['published'] === 1 && ((string) $item['publish_up'] === '' || $item['publish_up'] <= $now) && ((string) $item['publish_down'] === '' || $item['publish_down'] > $now);
	}

	/** Why visitors get an error page at the address of this menu item now; null when it is open. */
	protected function ecMenuClosed(array $item): ?string
	{
		if (!$this->ecMenuLive($item)) {
			return 'it is not published now';
		}
		// Joomla opens the home page without looking at the menu items above it, any other page only when all of them are published.
		$above = $item;
		for ($step = 0; (int) $item['home'] !== 1 && (int) $above['parent_id'] > 1 && $step < 100; $step++) {
			$id    = (int) $above['parent_id'];
			$above = $this->ecMenuRow($id);
			if ($above === null || !$this->ecMenuLive($above)) {
				return 'it is below menu item ' . $id . ($above === null ? ', which is not there any more' : ' ' . $this->ecShow($above['title'], 50) . ', which is not published now');
			}
		}
		[$parts] = $this->ecSiteLanguages();
		if ($parts !== [] && $item['language'] !== '*' && !isset($parts[$item['language']])) {
			return 'its language ' . $item['language'] . ' is not published';
		}

		return null;
	}

	/** The home page of the site: the item for this language, or the one for all languages. */
	protected function ecHome(string $language = ''): ?array
	{
		$db   = $this->db;
		$tags = array_unique($language === '' ? ['*'] : [$language, '*']);
		$rows = $db->setQuery($this->ecQuery()->select($db->quoteName(['language', 'id', 'published', 'publish_up', 'publish_down']))->from($db->quoteName('#__menu'))->where($db->quoteName('client_id') . ' = 0')
			->where($db->quoteName('home') . ' = 1')->where($db->quoteName('published') . ' = 1')->where($db->quoteName('language') . ' IN (' . implode(',', array_map([$db, 'quote'], $tags)) . ')'))->loadAssocList('language');
		$rows = array_filter($rows, fn ($row) => $this->ecMenuLive($row));
		$id   = $rows[$language]['id'] ?? $rows['*']['id'] ?? null;

		return $id === null ? null : $this->ecMenuRow((int) $id);
	}

	/** The menu item that an alias leads to, any other item itself; null when that item is gone. */
	protected function ecMenuTarget(array $item): ?array
	{
		for ($step = 0; $item !== null && $item['type'] === 'alias' && $step < 10; $step++) {
			$item = $this->ecMenuRow((int) ((json_decode((string) $item['params'], true) ?: [])['aliasoptions'] ?? 0));
		}

		return $item === null || $item['type'] === 'alias' ? null : $item;
	}

	/** @return string[] what a visitor gets instead of the page of this menu item */
	protected function ecBarriers(?array $item): array
	{
		$out = [];
		if ($item !== null && !in_array((int) $item['access'], array_map('intval', Access::getAuthorisedViewLevels(0)), true)) {
			$db    = $this->db;
			$level = (string) $db->setQuery($this->ecQuery()->select($db->quoteName('title'))->from($db->quoteName('#__viewlevels'))->where($db->quoteName('id') . ' = ' . (int) $item['access']))->loadResult();
			$out[] = 'Only people with access level ' . $this->ecShow($level === '' ? (string) $item['access'] : $level, 50) . ' get this page. A visitor who is not signed in lands on the login page, which can have other codes.';
		}
		if ((bool) Factory::getApplication()->get('offline')) {
			$out[] = 'The site is offline: visitors get the offline page. Only signed-in people who may see the site then get this page.';
		}

		return $out;
	}

	/** @return array<string, bool> content languages of the site: tag => published */
	protected function ecLanguages(): array
	{
		$db = $this->db;

		return array_map(static fn ($state) => (int) $state === 1, (array) $db->setQuery($this->ecQuery()->select($db->quoteName(['lang_code', 'published']))->from($db->quoteName('#__languages'))->where($db->quoteName('published') . ' >= 0'))->loadAssocList('lang_code', 'published'));
	}

	/**
	 * How the site finds the language of a page.
	 *
	 * @return array{0: array<string, string>, 1: string, 2: bool, 3: bool} tag => part of the address (empty while the language filter is off), default tag, default language without that part?, are visitors sent to the language of their browser?
	 */
	protected function ecSiteLanguages(): array
	{
		$default = (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
		$filter  = $this->ecExtension('plugin', 'languagefilter', 'system');
		if ((int) ($filter['enabled'] ?? 0) !== 1) {
			return [[], $default, true, false];
		}
		$db     = $this->db;
		$parts  = $db->setQuery($this->ecQuery()->select($db->quoteName(['lang_code', 'sef']))->from($db->quoteName('#__languages'))->where($db->quoteName('published') . ' = 1'))->loadAssocList('lang_code', 'sef');
		$params = json_decode((string) $filter['params'], true) ?: [];

		return [$parts, $default, !empty($params['remove_default_prefix']), !empty($params['detect_browser'])];
	}

	/** Do the site's addresses have words, such as /blog/post? If not, every page has the path "/". */
	protected function ecFriendly(): bool
	{
		return (bool) Factory::getApplication()->get('sef');
	}

	/** @return string[] entries of these rules that can never match on this site; one list or both */
	protected function ecDeadRules(array $rules, array $modes = ['include', 'exclude']): array
	{
		$out                = [];
		$known              = array_change_key_case($this->ecLanguages());
		[$parts, $default]  = $this->ecSiteLanguages();
		foreach ($modes as $mode) {
			foreach ((array) ($rules['menu_items'][$mode] ?? []) as $id) {
				$row = $this->ecMenuRow((int) $id);
				if ($row === null) {
					$out[] = 'menu item ' . (int) $id . ' is not on this site';
				} elseif (!$this->ecMenuLive($row)) {
					$out[] = 'menu item ' . (int) $id . ' ' . $this->ecShow($row['title'], 50) . ' is not published now';
				} elseif ($parts === [] && ($why = $this->ecMenuClosed($row)) !== null) {
					$out[] = 'menu item ' . (int) $id . ' ' . $this->ecShow($row['title'], 50) . ' has no page now: ' . $why;
				} elseif (in_array($row['type'], ['url', 'heading', 'separator'], true)) {
					$out[] = 'menu item ' . (int) $id . ' ' . $this->ecShow($row['title'], 50) . ' is of type ' . $row['type'] . ' and has no page of its own';
				}
			}
			foreach ((array) ($rules['urls'][$mode] ?? []) as $url) {
				if (($why = $this->ecBadPattern((string) $url)) !== null) {
					$out[] = 'address ' . $this->ecShow((string) $url, 80) . ' ' . $why;
				} elseif (!$this->ecFriendly() && preg_match('~^(?:/+|\*+/*)\z~', (string) $url) !== 1) {
					$out[] = 'address ' . $this->ecShow((string) $url, 80) . ': search-friendly addresses are off in Joomla, so every page has the address "/"';
				}
			}
			foreach ((array) ($rules['components'][$mode] ?? []) as $c) {
				if ($this->ecExtension('component', (string) ($c['option'] ?? '')) === null) {
					$out[] = 'component ' . $this->ecShow((string) ($c['option'] ?? ''), 50) . ' is not on this site';
				}
			}
			foreach ((array) ($rules['languages'][$mode] ?? []) as $tag) {
				if (strcasecmp((string) $tag, $default) === 0) {
					continue;
				}
				if (!isset($known[strtolower((string) $tag)])) {
					$out[] = 'language ' . $tag . ' is not on this site';
				} elseif ($parts !== [] && !$known[strtolower((string) $tag)]) {
					$out[] = 'language ' . $tag . ' is not published';
				}
			}
		}

		return $out;
	}

	/** Rules by language while the site shows visitors one language only. */
	protected function ecLanguageRemark(array $rules): ?string
	{
		[$parts, $default] = $this->ecSiteLanguages();
		$other             = array_filter(array_merge((array) ($rules['languages']['include'] ?? []), (array) ($rules['languages']['exclude'] ?? [])), static fn ($tag) => strcasecmp((string) $tag, $default) !== 0);

		return $parts !== [] || $other === [] ? null : 'the plugin "System - Language Filter" is off, so visitors get every page in ' . $default . '. Rules for ' . implode(', ', array_unique($other)) . ' then only count for signed-in people who chose that language for themselves';
	}

	/** Why an address pattern can never match; null when it can. Only the path is compared, and * is the only wildcard. */
	protected function ecBadPattern(string $pattern): ?string
	{
		if (preg_match('~^[/*]~', $pattern) !== 1) {
			return 'must start with / or *: only the part after the site\'s address is compared';
		}
		if (preg_match('~[?#]~', $pattern)) {
			return 'holds ? or #: that part of an address is not compared';
		}
		if (preg_match('~^/index\.php(/|\z)~i', $pattern)) {
			return 'starts with /index.php, which is left out when addresses are compared';
		}
		if (preg_match('~^/(administrator|api)(?:/|\z)~i', $pattern, $m)) {
			return 'is in /' . strtolower($m[1]) . ', where codes never run: they run on the pages of the site only';
		}
		if (rawurldecode($pattern) !== $pattern) {
			return 'holds codes like %20: write the real characters';
		}

		return null;
	}
}
