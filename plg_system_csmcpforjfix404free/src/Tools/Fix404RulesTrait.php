<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Router\SiteRouter;
use Joomla\CMS\Uri\Uri;

/**
 * Redirects: reading, checking, trying out and saving them.
 *
 * Fix 404 Error Links runs its published redirects on every address of the site, not
 * only on missing pages, in the order of the `ordering` column; the first one that
 * matches wins. It compares the address after the site root, decoded, through
 * idn_to_ascii and htmlentities, and the source goes through the last two as well.
 * idn_to_ascii turns capitals into small letters, unless a part between two dots is
 * longer than 63 characters: then it fails and the text stays as it is.
 * fxMatches() and fxTarget() do the same, so what a redirect will do is known before
 * it is saved: loops, live pages it would catch, and patterns that do not compile.
 * fxImpact() compares the whole list before and after a change.
 */
trait Fix404RulesTrait
{
	protected const MATCH_TYPES    = ['full_url', 'contains_string', 'start_with', 'end_with', 'find_and_replace'];
	protected const ACTIONS        = ['redirect_to_url', 'redirect_to_menu_item', 'error_404', 'do_nothing'];
	protected const REDIRECT_CODES = [301, 302, 303, 304, 307, 308];
	protected const ERROR_CODES    = [400, 401, 403, 404, 410, 418];

	/** Redirects in a row that a browser follows; after that it gives up. ENDLESS: no end in sight. */
	private const HOPS    = 20;
	private const ENDLESS = 120;

	/** Shown in place of the address of a menu item the account has no access to. */
	protected const HIDDEN = '(a page this account cannot see)';

	/** Menu items looked at, addresses followed for loops, and log entries to try a pattern on. */
	private const MENU_LIMIT   = 5000;
	private const FOLLOW_LIMIT = 2000;
	private const LOG_LIMIT    = 300;

	/** Seconds for: live pages (per comparison), patterns on known addresses (in all), following (per comparison). */
	private const PAGE_SECONDS   = 10;
	private const TRY_SECONDS    = 4;
	private const FOLLOW_SECONDS = 8;

	/** @var array<string, bool> what was not checked => also worth saying in a refusal */
	private array $fxLimits = [];

	/** @var array<int, string> what to call rows of an import that have no id yet */
	protected array $fxNames = [];

	/** @var array<int, array{0: array, 1: array}> */
	private array $fxSplits = [];

	private float $fxTried = 0.0;

	private ?array $fxLivePages = null;

	/** @var string[]|null */
	private ?array $fxLogged = null;

	private array $fxMenuPaths = [];

	/** @var array{0: array<string, string>, 1: string, 2: bool}|null */
	private ?array $fxLangs = null;

	// ---------------------------------------------------------------- reading

	/** @return array<int, array> redirects by id, in the order they run */
	protected function fxRules(bool $published = false): array
	{
		$db    = $this->db;
		$query = $this->fxQuery()->select('*')->from($db->quoteName('#__fix404errorlinks_redirects'))->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC');
		if ($published) {
			$query->where($db->quoteName('state') . ' = 1');
		}

		return array_map(fn (array $r) => $this->fxPrepared($r), $db->setQuery($query)->loadAssocList('id') ?: []);
	}

	/** @return array<int, array> refuses when one does not exist */
	protected function fxRuleRows(array $ids): array
	{
		$db   = $this->db;
		$rows = $db->setQuery($this->fxQuery()->select('*')->from($db->quoteName('#__fix404errorlinks_redirects'))
			->where($db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $ids)) . ')')->order($db->quoteName('ordering') . ', ' . $db->quoteName('id')))->loadAssocList('id') ?: [];
		$gone = array_values(array_diff($ids, array_keys($rows)));
		if ($gone !== []) {
			throw $this->fxBad('There is no redirect with id ' . implode(', ', array_slice($gone, 0, 10)) . ' (list_fix404_redirects lists them).');
		}

		return $rows;
	}

	protected function fxRuleView(array $row): array
	{
		$action = (string) $row['action_type'];
		$view   = [
			'id'         => (int) $row['id'],
			'state'      => $this->fxStateName((int) $row['state']),
			'order'      => (int) $row['ordering'],
			'source'     => (string) $row['source_url'],
			'match_type' => (string) $row['match_type'],
			'regex'      => (int) $row['regex'] === 1,
			'action'     => $action,
		];
		if ($action === 'redirect_to_url') {
			$view['target']  = (string) $row['target_url'];
			$view['outside'] = $this->fxOutside((string) $row['target_url']);
		} elseif ($action === 'redirect_to_menu_item') {
			$view['target_menu_item'] = $this->fxMenuItemView((int) $row['target_url']);
		}
		if ($action !== 'do_nothing') {
			$view['http_code'] = (int) $row['action_code'];
		}
		$view['notes'] = (string) $row['notes'];
		$view['hits']  = (int) $row['hits'];
		// Until the first visit this column holds the time the redirect was made.
		$view['last_visit'] = (int) $row['hits'] > 0 ? $row['last_access'] : null;
		$pro                = $this->fxProParts($row);
		if ($pro !== []) {
			$view['pro_features'] = $pro;
		}

		return $view;
	}

	protected function fxStateName(int $state): string
	{
		return [1 => 'published', 0 => 'unpublished', -2 => 'trashed'][$state] ?? 'state ' . $state;
	}

	/** Which parts of a redirect the free edition's form does not offer. */
	protected function fxProParts(array $row): array
	{
		$parts = [];
		if (in_array($row['match_type'], self::MATCH_TYPES, true) && $row['match_type'] !== 'full_url') {
			$parts[] = 'match_type ' . $row['match_type'];
		}
		if ($row['action_type'] === 'redirect_to_menu_item') {
			$parts[] = 'action redirect_to_menu_item';
		}
		$free = ['error_404' => 404, 'do_nothing' => (int) $row['action_code']][$row['action_type']] ?? 301;
		if ((int) $row['action_code'] !== $free && (int) $row['action_code'] !== 0) {
			$parts[] = 'http_code ' . (int) $row['action_code'];
		}

		return $parts;
	}

	// ------------------------------------------------------------- matching

	/** The site's address, without the /api of this request. */
	protected function fxSiteRoot(): string
	{
		return preg_replace('#/(api|administrator)/?$#', '', rtrim(Uri::root(), '/')) . '/';
	}

	/** An address as given by a person → what Fix 404 Error Links compares. */
	protected function fxPath(string $address): string
	{
		$address = trim($address);
		$address = $this->fxInside($address) ?? $address;

		return $this->fxEncoded(rawurldecode(ltrim((string) preg_replace('/#.*$/s', '', $address), '/')));
	}

	protected function fxEncoded(string $text): string
	{
		if (trim($text) !== '' && extension_loaded('intl')) {
			try {
				$text = @idn_to_ascii($text, 0, INTL_IDNA_VARIANT_UTS46) ?: $text;
			} catch (\Throwable) {
			}
		}

		return htmlentities($text, ENT_COMPAT, 'UTF-8');
	}

	/** Adds the compared source and the pattern, so many addresses can be tried fast. */
	protected function fxPrepared(array $row): array
	{
		$row['_source']  = $this->fxEncoded((string) $row['source_url']);
		$row['_pattern'] = null;
		if ((int) $row['regex'] === 1) {
			$body = str_replace(['#', '&amp;'], ['\#', '&'], $row['_source']);
			$type = $row['match_type'];

			$row['_pattern'] = '#' . (in_array($type, ['full_url', 'start_with'], true) ? '^' : '') . $body . ($type === 'end_with' ? '$' : '') . '#i';
		}

		return $row;
	}

	protected function fxMatches(string $path, array $rule): bool
	{
		if (!in_array($rule['match_type'], self::MATCH_TYPES, true)) {
			return false;
		}
		if ($rule['_pattern'] !== null) {
			return @preg_match($rule['_pattern'], $path) === 1;
		}
		$source = $rule['_source'];

		return match ($rule['match_type']) {
			'full_url'   => $path === $source,
			'start_with' => str_starts_with($path, $source),
			// An empty source is compared as the vendor does: it never ends an address.
			'end_with'   => $source !== '' ? str_ends_with($path, $source) : $path === '',
			default      => str_contains($path, $source),
		};
	}

	/** The target of a redirect for this address, before the site address is put in front. */
	protected function fxTarget(string $path, array $rule): string
	{
		$target = (string) $rule['target_url'];
		if ($rule['match_type'] !== 'find_and_replace') {
			return $target;
		}
		if ($rule['_pattern'] === null) {
			return $rule['_source'] === '' ? $path : str_replace($rule['_source'], $target, $path);
		}
		if (!str_contains($target, '${')) {
			return (string) @preg_replace($rule['_pattern'], $target, $path);
		}
		preg_match_all($rule['_pattern'], $path, $found);

		return (string) preg_replace_callback('/\$\{(\d+)(?:\/([^\/]*)\/([^\/]*)\/([^\/}]+)|\/([^\/]+)\/([^\/}]+))?\}/', static function (array $m) use ($found): string {
			$value = $found[(int) $m[1]][0] ?? null;
			if ($value === null) {
				return $m[0];
			}
			if (($m[6] ?? '') !== '') {
				return str_replace($m[5], $m[6], $value);
			}
			// ${1//-/+}: every hyphen becomes a plus sign.
			return ($m[4] ?? '') !== '' ? ($m[2] === '' && $m[3] === '-' && $m[4] === '+' ? str_replace('-', '+', $value) : $m[0]) : $value;
		}, $target);
	}

	/** The first redirect that takes this address, and where it leads. */
	protected function fxResolve(string $path, array $rules): ?array
	{
		[$exact, $others] = $this->fxSplit($rules);
		$mine             = $exact[$path] ?? [];
		foreach ($others as $place => $rule) {
			foreach ($mine as $first => $one) {
				if ($first > $place) {
					break;
				}
				if (($hit = $this->fxHit($path, $one)) !== null) {
					return $hit;
				}
				unset($mine[$first]);
			}
			if ($this->fxMatches($path, $rule) && ($hit = $this->fxHit($path, $rule)) !== null) {
				return $hit;
			}
		}
		foreach ($mine as $one) {
			if (($hit = $this->fxHit($path, $one)) !== null) {
				return $hit;
			}
		}

		return null;
	}

	/** What a redirect that matches does; null when it leads to the same address and is passed over. */
	private function fxHit(string $path, array $rule): ?array
	{
		$target = $this->fxTarget($path, $rule);
		if ($path === $target) {
			return null;
		}
		if ($rule['action_type'] === 'redirect_to_menu_item') {
			$target = $this->fxMenuTarget((int) $rule['target_url'], $this->fxLanguageOf($path));
		}

		return ['rule' => $rule, 'target' => $target];
	}

	/**
	 * The published redirects by their place in the list: those for one whole address, to
	 * look up by that address, and the others, which have to be tried one by one.
	 *
	 * @return array{0: array<string, array<int, array>>, 1: array<int, array>}
	 */
	private function fxSplit(array $rules): array
	{
		foreach ($this->fxSplits as [$known, $split]) {
			if ($known === $rules) {
				return $split;
			}
		}
		$split = [[], []];
		$place = 0;
		foreach ($rules as $rule) {
			$place++;
			if ((int) $rule['state'] !== 1) {
				continue;
			}
			if ($rule['match_type'] === 'full_url' && $rule['_pattern'] === null) {
				$split[0][$rule['_source']][$place] = $rule;
			} else {
				$split[1][$place] = $rule;
			}
		}
		$this->fxSplits = array_slice(array_merge([[$rules, $split]], $this->fxSplits), 0, 3);

		return $split;
	}

	/**
	 * Follow an address through the redirects. 'at' is the last address on this site, 'end'
	 * is page, error, outside, loop, or long: more redirects in a row than browsers follow.
	 *
	 * @param bool $hidden the address is one this account may not see
	 *
	 * @return array{steps: array, loop: bool, end: string, at: string, hidden: bool, by: array<int, true>}
	 */
	protected function fxFollow(string $path, array $rules, bool $hidden = false): array
	{
		$steps = [];
		$seen  = [$path => $hidden];
		$by    = [];
		$count = 0;
		$long  = false;
		while (true) {
			$hit    = $this->fxResolve($path, $rules);
			$action = $hit['rule']['action_type'] ?? '';
			$go     = in_array($action, ['redirect_to_url', 'redirect_to_menu_item'], true);
			$end    = $hit === null || $action === 'do_nothing' ? 'page' : 'error';
			if ($hit !== null) {
				$count++;
				$long = $long || ($count > self::HOPS && $go);

				$by[(int) $hit['rule']['id']] = true;
				$step = ['from' => $hidden ? self::HIDDEN : '/' . $this->fxDecoded($path), 'redirect' => (int) $hit['rule']['id'], 'action' => $action]
					+ ($action === 'do_nothing' ? [] : ['http_code' => (int) $hit['rule']['action_code'] ?: 301]);
				if ($go) {
					$next = $this->fxOutside($hit['target']) ? null : $this->fxPath($hit['target']);
					// find_and_replace makes the new address out of the old one, so that one can be read from it.
					$hidden = $action === 'redirect_to_menu_item' ? !$this->fxSeesMenuItem((int) $hit['rule']['target_url'])
						: ($hidden && $hit['rule']['match_type'] === 'find_and_replace') || ($next !== null && ($seen[$next] ?? false));
					$step['to'] = $hidden ? self::HIDDEN : ($this->fxAbsolute($hit['target']) ? $hit['target'] : '/' . $hit['target']);
				}
				if (!$long) {
					$steps[] = $step;
				}
			}
			if (!$go || $next === null) {
				return ['steps' => $steps, 'loop' => false, 'end' => $long ? 'long' : ($go ? 'outside' : $end), 'at' => $path, 'hidden' => $hidden, 'by' => $by];
			}
			$path = $next;
			// An address that keeps growing never comes back to the start, but it has no end either.
			if (isset($seen[$path]) || $count >= self::ENDLESS || strlen($path) > 8000) {
				return ['steps' => $steps, 'loop' => true, 'end' => 'loop', 'at' => $path, 'hidden' => $hidden, 'by' => $by];
			}
			$seen[$path] = $hidden;
		}
	}

	/** What goes wrong on this way, to read after "sends visitors "; null when they arrive somewhere. */
	protected function fxStuck(array $walk): ?string
	{
		if ($walk['end'] !== 'loop' && $walk['end'] !== 'long') {
			return null;
		}
		$way = array_slice(array_column($walk['steps'], 'from'), 0, 4);

		return ($walk['end'] === 'loop' ? 'round in circles: ' : 'through more than ' . self::HOPS . ' redirects in a row, and browsers give up then: ')
			. implode(' → ', $way) . ' → ' . ($walk['steps'][count($way) - 1]['to'] ?? '') . (count($walk['steps']) > 4 ? ' → …' : '');
	}

	/** A redirect in a message; a row of an import that has no id yet goes by its own name. */
	protected function fxName(int $id): string
	{
		return $this->fxNames[$id] ?? 'Redirect ' . $id;
	}

	/** Something was not checked: every answer of this request says so. */
	private function fxLimit(string $text, bool $refusals = true): void
	{
		$this->fxLimits[$text] = $refusals;
	}

	/** @return string[] what was not checked in this request */
	protected function fxLimited(bool $refusal = false): array
	{
		return array_keys($refusal ? array_filter($this->fxLimits) : $this->fxLimits);
	}

	protected function fxAbsolute(string $target): bool
	{
		return preg_match('#^https?://#i', $target) === 1;
	}

	/** Does this target leave the site? */
	protected function fxOutside(string $target): bool
	{
		return $this->fxAbsolute($target) && $this->fxInside($target) === null;
	}

	/**
	 * The part after the site address, or null when the address is not a full address of
	 * this site. http or https, capitals and www. make no difference: the same site answers
	 * there, with the same redirects. Another port than the usual ones can be another site.
	 */
	protected function fxInside(string $address): ?string
	{
		[$host, $rest, $port] = $this->fxHost($address);
		[$own, $base, $mine]  = $this->fxHost($this->fxSiteRoot());
		if ($host === '' || $host !== $own || !in_array($port, ['', '80', '443', $mine], true) || stripos($rest . '/', $base) !== 0) {
			return null;
		}

		return (string) substr($rest . '/', strlen($base), -1);
	}

	/** @return array{0: string, 1: string, 2: string} the host, made comparable, what follows it, and the port */
	private function fxHost(string $address): array
	{
		if (!preg_match('#^https?://([^/?\#\\\\]*)(.*)$#is', $address, $m)) {
			return ['', '', ''];
		}
		$host = (string) preg_replace('/^.*@/s', '', $m[1]);
		$port = preg_match('/:(\d*)$/D', $host, $p) ? ltrim($p[1], '0') : '';
		$host = (string) preg_replace('/:\d*$/D', '', $host);
		if ($host !== '' && function_exists('idn_to_ascii')) {
			$host = @idn_to_ascii($host, 0, INTL_IDNA_VARIANT_UTS46) ?: $host;
		}
		$rest = str_starts_with($m[2], '/') ? $m[2] : '/' . $m[2];

		return [(string) preg_replace('/^www\./', '', strtolower(rtrim($host, '.'))), $rest, $port];
	}

	/** The folder the site runs in, without slashes; empty for most sites. */
	protected function fxFolder(): string
	{
		return trim((string) parse_url($this->fxSiteRoot(), PHP_URL_PATH), '/');
	}

	/** Where a redirect to a menu item leads: with the site in a folder, that folder comes twice. */
	protected function fxMenuTarget(int $id, string $language = ''): string
	{
		return ltrim($this->fxFolder() . '/' . $this->fxMenuPath($id, $language), '/');
	}

	/**
	 * On a multilingual site the language is the first part of an address: en/page, index.php/en/page.
	 *
	 * @return array{0: array<string, string>, 1: string, 2: bool} first part => language, the default
	 *                                                             language, and whether that one goes without
	 */
	protected function fxLanguages(): array
	{
		if ($this->fxLangs === null) {
			$db     = $this->db;
			$plugin = $this->fxExtension('plugin', 'languagefilter', 'system');
			$langs  = (int) ($plugin['enabled'] ?? 0) === 1 && Factory::getApplication()->get('sef', 1)
				? $db->setQuery($this->fxQuery()->select($db->quoteName(['lang_code', 'sef']))->from($db->quoteName('#__languages'))->where($db->quoteName('published') . ' = 1'))->loadAssocList('sef', 'lang_code') : [];

			$this->fxLangs = [array_change_key_case($langs), (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB'), (bool) (json_decode((string) ($plugin['params'] ?? ''), true)['remove_default_prefix'] ?? false)];
		}

		return $this->fxLangs;
	}

	/** The language the site shows an address in; empty on a site with one language. */
	protected function fxLanguageOf(string $path): string
	{
		[$langs, $default] = $this->fxLanguages();

		return $langs === [] ? '' : ($langs[$this->fxLanguagePart($path)] ?? $default);
	}

	private function fxLanguagePart(string $path): string
	{
		return strtolower((string) preg_replace('#^(?:index\.php/)?([^/?]*).*$#is', '$1', $path));
	}

	/** The languages visitors can have when this redirect takes them. */
	protected function fxVisitorLanguages(array $row): array
	{
		$langs  = array_values($this->fxLanguages()[0]);
		$source = (string) $row['source_url'];
		if ($langs === []) {
			return [''];
		}
		if ((int) $row['regex'] === 1) {
			$fixed  = !str_contains($source, '|') && (str_starts_with($source, '^') || in_array($row['match_type'], ['full_url', 'start_with'], true));
			$source = str_replace(['\.', '\/'], ['.', '/'], ltrim($source, '^'));
		} else {
			$fixed = in_array($row['match_type'], ['full_url', 'start_with'], true);
			if ($fixed && $row['match_type'] === 'full_url') {
				return [$this->fxLanguageOf($this->fxPath($source))];
			}
		}
		$part = $this->fxLanguagePart($source);

		return $fixed && isset($this->fxLanguages()[0][$part]) && preg_match('#^(?:index\.php/)?[^/?]*/#i', $source) ? [$this->fxLanguages()[0][$part]] : $langs;
	}

	/**
	 * Said when a menu item in one language is the target: the redirect uses the language of the visited address.
	 *
	 * @param string[]|null $visitors languages of the visitors, null for all
	 */
	protected function fxLanguageWarning(int $id, ?array $visitors = null): array
	{
		$langs = $this->fxLanguages()[0];
		$item  = $langs === [] ? null : $this->fxMenuItem($id);
		if ($item === null || $item['language'] === '*' || (int) $item['home'] === 1) {
			return [];
		}
		$other = array_values(array_diff($visitors ?? array_values($langs), [$item['language']]));
		if ($other === []) {
			return [];
		}
		$sees = $this->fxSeesMenuItem($id);

		return ['The menu item is in ' . $item['language'] . ', and a redirect to a menu item keeps the language of the visited address. So from an address in ' . $other[0] . ' it leads to '
			. ($sees ? $this->fxShow('/' . $this->fxMenuPath($id, $other[0])) : 'an address') . ', where there is no menu item. Use ' . ($sees ? 'target: ' . $this->fxShow($this->fxMenuPath($id)) : 'the address of that page as the target') . ' instead.'];
	}

	/** Said when a menu item is the target on a site in a folder. */
	protected function fxFolderWarning(int $id): array
	{
		$sees = $this->fxSeesMenuItem($id);

		return $this->fxFolder() === '' ? [] : ['This site runs in the folder /' . $this->fxFolder() . '. There a redirect to a menu item leads to /' . $this->fxFolder() . '/' . ($sees ? $this->fxMenuTarget($id) : $this->fxFolder() . '/…')
			. ', which does not exist. Use ' . ($sees ? 'target: ' . $this->fxShow($this->fxMenuPath($id)) : 'the address of that page as the target') . ' instead.'];
	}

	/** The address of a menu item, after the site address. Without a language: in its own, or the default one. */
	protected function fxMenuPath(int $id, string $language = ''): string
	{
		[$langs, $default] = $this->fxLanguages();
		if ($langs !== [] && $language === '') {
			$own      = (string) ($this->fxMenuItem($id)['language'] ?? '*');
			$language = in_array($own, $langs, true) ? $own : $default;
		}

		return $this->fxMenuPaths[$id . $language] ??= $this->fxBuildMenuPath($id, $langs === [] ? '' : $language);
	}

	private function fxBuildMenuPath(int $id, string $language): string
	{
		try {
			$uri = Factory::getContainer()->get(SiteRouter::class)->build('index.php?Itemid=' . $id . ($language === '' ? '' : '&lang=' . $language));
			if ($language !== '') {
				$uri->delVar('lang');
			}
			$path = $uri->toString(['path', 'query']);
		} catch (\Throwable) {
			return 'index.php?Itemid=' . $id;
		}
		$base = (string) parse_url($this->fxSiteRoot(), PHP_URL_PATH);
		foreach ([$base . 'api/', $base . 'administrator/', $base, '/'] as $prefix) {
			if (str_starts_with($path, $prefix)) {
				$path = substr($path, strlen($prefix));
				break;
			}
		}
		// The language filter adds the language itself, but not in every kind of request.
		[$langs, $default, $bare] = $this->fxLanguages();
		$part = array_search($language, $langs, true);
		if ($part !== false && !($bare && $language === $default) && $this->fxLanguagePart($path) !== (string) $part) {
			$path = rtrim((string) preg_replace('#^(index\.php(?:/|$))?#', '$1' . $part . '/', $path, 1), '/');
		}

		return $path;
	}

	/** @return array<string, string> compared address => shown address: the home page and the published menu items */
	private function fxLivePages(): array
	{
		if ($this->fxLivePages === null) {
			$db    = $this->db;
			[$langs, $default, $bare] = $this->fxLanguages();
			$items = $db->setQuery($this->fxQuery()->select($db->quoteName(['id', 'language', 'access']))->from($db->quoteName('#__menu'))
				->where($db->quoteName('client_id') . ' = 0')->where($db->quoteName('published') . ' = 1')->where($db->quoteName('type') . ' = ' . $db->quote('component'))->where($this->fxInDates())
				->where($db->quoteName('home') . ' = 0')->order($db->quoteName('lft')), 0, self::MENU_LIMIT + 1)->loadAssocList() ?: [];
			if (count($items) > self::MENU_LIMIT) {
				array_pop($items);
				$this->fxLimit('This site has more than ' . self::MENU_LIMIT . ' menu items. Only the first ' . self::MENU_LIMIT . ' were looked at, so a redirect can take the page of another one without that being named here.');
			}
			$pages = ['' => '/ (the home page)', 'index.php' => '/index.php (the home page)'];
			foreach ($langs as $sef => $language) {
				if ($bare && $language === $default) {
					continue;
				}
				foreach ([$sef, $sef . '/', 'index.php/' . $sef, 'index.php/' . $sef . '/'] as $path) {
					$pages += [$path => '/' . $path . ' (a home page)'];
				}
			}
			foreach ($items as $item) {
				$sees = $this->fxSeesLevel((int) $item['access']);
				foreach ($langs === [] ? [''] : ($item['language'] === '*' ? $langs : array_intersect($langs, [$item['language']])) as $language) {
					$path   = $this->fxMenuPath((int) $item['id'], $language);
					$pages += [$path => $sees ? '/' . $path : self::HIDDEN];
				}
			}
			$this->fxLivePages = [];
			foreach ($pages as $path => $shown) {
				$this->fxLivePages[$this->fxPath((string) $path)] ??= $shown;
			}
		}

		return $this->fxLivePages;
	}

	private function fxIsHome(string $path): bool
	{
		return $path === '' || $path === 'index.php';
	}

	/**
	 * Is there a page at this address? Joomla decides that when it is opened, so this only
	 * knows the home page, menu items and com_content.
	 *
	 * @param int     $item the menu item the visitor is sent to, 0 for none
	 * @param ?string $why  what is wrong with the page when the answer is no
	 *
	 * @return ?bool null when it cannot tell
	 */
	protected function fxIsPage(string $path, int $item = 0, ?string &$why = null): ?bool
	{
		$link = html_entity_decode($path, ENT_COMPAT, 'UTF-8');
		$vars = [];
		$link = str_starts_with($link, '?') ? 'index.php' . $link : $link;
		if ($item === 0 && str_starts_with($link, 'index.php?')) {
			parse_str(substr($link, 10), $vars);
			$vars = array_change_key_case($vars);
			$item = array_keys($vars) === ['itemid'] && is_string($vars['itemid']) ? (int) $vars['itemid'] : 0;
			$home = array_intersect(array_map('strval', array_keys($vars)), ['option', 'view', 'layout', 'task', 'controller', 'id', 'catid', 'itemid', 'format', 'tmpl', 'lang']) === [];
			if ($item === 0 && !$home) {
				$why = $this->fxContentProblem($link);
				$db  = $this->db;

				return $why !== null ? false : ($this->fxCount('#__menu', $db->quoteName('client_id') . ' = 0 AND ' . $db->quoteName('published') . ' = 1 AND ' . $db->quoteName('type') . ' = ' . $db->quote('component') . ' AND ' . $this->fxInDates() . ' AND ' . $db->quoteName('link') . ' = ' . $db->quote($link)) > 0 ?: null);
			}
			if ($item !== 0 && $this->fxMenuItem($item) === null) {
				return null;
			}
			$link = $home ? '' : $link;
		}
		$row = $item !== 0 ? $this->fxMenuItem($item) : $this->fxItemAt($link);
		if ($row !== null) {
			$why = $row['type'] === 'component' ? $this->fxContentProblem((string) $row['link']) : null;

			return $why === null;
		}

		return $this->fxIsHome($link) || isset($this->fxLivePages()[$path]) ? true : null;
	}

	/** The menu item with this address, also when there are more of them than fxLivePages() looks at. */
	private function fxItemAt(string $link): ?array
	{
		$db    = $this->db;
		$app   = Factory::getApplication();
		$link  = (string) preg_replace('/[?#].*$/s', '', $link);
		$route = trim((string) preg_replace('#^index\.php(?:/|$)#', '', $link), '/');
		if ($route !== '' && (!$app->get('sef', 1) || ($route === trim($link, '/') && !$app->get('sef_rewrite', 0)))) {
			return null;
		}
		$langs = $this->fxLanguages()[0];
		$where = [$db->quoteName('client_id') . ' = 0', $db->quoteName('published') . ' = 1', $db->quoteName('type') . ' = ' . $db->quote('component'), $this->fxInDates()];
		if ($langs !== []) {
			$part    = $this->fxLanguagePart($route);
			$where[] = $db->quoteName('language') . ' IN (' . $db->quote('*') . ', ' . $db->quote($this->fxLanguageOf($route)) . ')';
			$route   = isset($langs[$part]) ? ltrim(substr($route, strlen($part)), '/') : $route;
		}
		$where[] = $route === '' ? $db->quoteName('home') . ' = 1' : $db->quoteName('path') . ' IN (' . $db->quote($route) . ', ' . $db->quote((string) preg_replace('/\.html$/i', '', $route)) . ')';

		return $db->setQuery($this->fxQuery()->select($db->quoteName(['id', 'type', 'link']))->from($db->quoteName('#__menu'))->where($where)->order($db->quoteName('language') . ' DESC'), 0, 1)->loadAssoc() ?: null;
	}

	/** Why an address of com_content answers with a 404; null when it does not, or when this is not one. */
	private function fxContentProblem(string $link): ?string
	{
		parse_str((string) preg_replace('/^index\.php\?/', '', $link), $vars);
		$view = $vars['view'] ?? '';
		$id   = is_string($vars['id'] ?? null) ? (int) $vars['id'] : 0;
		if (($vars['option'] ?? '') !== 'com_content' || !in_array($view, ['article', 'category'], true) || ($vars['layout'] ?? '') === 'edit' || $id === 0) {
			return null;
		}
		$db = $this->db;
		if ($view === 'category') {
			return $this->fxCount('#__categories', $db->quoteName('id') . ' = ' . $id . ' AND ' . $db->quoteName('extension') . ' = ' . $db->quote('com_content') . ' AND ' . $db->quoteName('published') . ' = 1') > 0
				? null : 'The category of that page does not exist or is not published.';
		}

		return $this->fxCount('#__content', $db->quoteName('id') . ' = ' . $id . ' AND ' . $db->quoteName('state') . ' IN (1, 2)'
			. ' AND ' . $this->fxInDates()
			. ' AND ' . $db->quoteName('catid') . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__categories') . ' WHERE ' . $db->quoteName('published') . ' > 0)') > 0
			? null : 'The article of that page does not exist or is not published at the moment.';
	}

	/** Compared addresses of the latest entries of the 404 log: real examples to try a pattern on. Not the very long ones. */
	private function fxLogged(): array
	{
		if ($this->fxLogged === null) {
			$db             = $this->db;
			$this->fxLogged = $db->setQuery($this->fxQuery()->select($db->quoteName('error_url'))->from($db->quoteName('#__fix404errorlinks_error404logs'))
				->where('CHAR_LENGTH(' . $db->quoteName('error_url') . ') <= 300')->order($db->quoteName('id') . ' DESC'), 0, self::LOG_LIMIT)->loadColumn() ?: [];
			$total = $this->fxCount('#__fix404errorlinks_error404logs');
			if ($total > count($this->fxLogged)) {
				$this->fxLimit('To look for loops, find_and_replace redirects were tried on ' . count($this->fxLogged) . ' of the ' . $total . ' addresses in the 404 log: the latest ' . self::LOG_LIMIT . ', without those longer than 300 characters.', false);
			}
		}

		return $this->fxLogged;
	}

	// ------------------------------------------------------------- checking

	/**
	 * What this redirect does, next to the others.
	 *
	 * @param array  $row  the redirect as it will be in the table
	 * @param array  $all  all redirects, prepared (this one may be among them)
	 * @param string $try  one more address to try it on
	 *
	 * @return array{loop: ?string, long: bool, open: bool, warnings: string[]} loop: see fxStuck()
	 */
	protected function fxReview(array $row, array $all, ?string $try = null): array
	{
		$out    = ['loop' => null, 'long' => false, 'open' => false, 'warnings' => []];
		$row    = $this->fxPrepared($row);
		$id     = (int) ($row['id'] ?? 0);
		$action = (string) $row['action_type'];
		$target = (string) $row['target_url'];
		$goes   = in_array($action, ['redirect_to_url', 'redirect_to_menu_item'], true);
		$swaps  = $action === 'redirect_to_url' && $row['match_type'] === 'find_and_replace';
		if ($action === 'redirect_to_url') {
			if ($this->fxOutside($target)) {
				$out['warnings'][] = 'This sends visitors to another site: ' . $this->fxShow((string) parse_url($target, PHP_URL_HOST)) . '.';
			}
			$out['open'] = $swaps && !$this->fxFixedStart($row);
			if ((int) $row['action_code'] === 304) {
				$out['warnings'][] = 'With code 304 browsers do not go to the target.';
			}
		}
		if ($action === 'redirect_to_menu_item') {
			$out['warnings'] = $this->fxMenuItem((int) $target) === null ? ['The menu item this goes to does not exist or is not published at the moment.'] : ($this->fxFolderWarning((int) $target) ?: $this->fxLanguageWarning((int) $target, $this->fxVisitorLanguages($row)));
		}
		if ($action === 'error_404') {
			$out['warnings'][] = 'Visitors get code ' . (int) $row['action_code'] . ' with an empty page, not the site\'s error page.';
		}
		$source = (string) $row['source_url'];
		if (($row['_pattern'] || $row['match_type'] !== 'full_url') && preg_match('/[^\x00-\x7F]/', $source)) {
			$out['warnings'][] = 'Addresses with letters such as é or ü are compared in an encoded form, so a part or a pattern with such a letter rarely matches. Try it with dry_run and try_address.';
		}
		if ($row['_pattern'] && preg_match('/\\\\[A-Z]/', $source) && !preg_match('/\\\\[A-Z]/', $row['_source'])) {
			$out['warnings'][] = 'Fix 404 Error Links turns the pattern into small letters, so \D works as \d, \S as \s and \W as \w. Write [^0-9], [^\s] or [^a-z0-9_] instead.';
		}
		if ($row['_pattern'] && str_contains($source, '&')) {
			$out['warnings'][] = 'In a pattern, & does not match the & of an address. Write .* in its place.';
		}
		if (!$row['_pattern'] && str_contains($source, '#')) {
			$out['warnings'][] = 'Browsers do not send the part after #, so this source never matches.';
		}
		if (!in_array($row['match_type'], self::MATCH_TYPES, true)) {
			$out['warnings'][] = 'Match type ' . $this->fxShow((string) $row['match_type']) . ' is unknown, so this redirect never matches.';
		}
		if ((int) $row['state'] !== 1) {
			return $out;
		}

		// A stored redirect that stays as it is: the list is in order already.
		$rules = $id > 0 && isset($all[$id]) && array_diff_assoc($row, $all[$id]) === [] ? $all : $this->fxWith($all, $row);
		if (!$row['_pattern']) {
			$first = $this->fxResolve($row['_source'], $rules);
			if ($first !== null && (int) $first['rule']['id'] !== $id) {
				$out['warnings'][] = $this->fxName((int) $first['rule']['id']) . ' runs earlier and takes this address first.';
			}
		}
		if (!$goes) {
			return $out;
		}
		$starts = $this->fxStarts($row);
		if ($swaps && $starts === []) {
			$out['warnings'][] = 'No example address could be worked out for this pattern, so it was not checked for loops. Try it with dry_run and try_address.';
		}
		if ($try !== null) {
			$starts += [$try => false];
		}
		foreach ($starts as $start => $hidden) {
			$walk = $this->fxFollow((string) $start, $rules, $hidden);
			if ($this->fxStuck($walk) !== null && isset($walk['by'][$id])) {
				$out['loop'] = $this->fxStuck($walk);
				$out['long'] = $walk['end'] === 'long';
				break;
			}
		}

		return $out;
	}

	/** All redirects with this one in its place. A new one runs after those with the same number. */
	protected function fxWith(array $all, array $row): array
	{
		$id                     = (int) ($row['id'] ?? 0);
		$all[$id !== 0 ? $id : 'new'] = ['id' => $id, 'ordering' => (int) ($row['ordering'] ?? 0)] + (isset($row['_source']) ? $row : $this->fxPrepared($row));

		return $this->fxSorted($all);
	}

	/**
	 * Redirects in the order they run. With the same order number that is the order of their
	 * ids; rows of an import get theirs later, in the order of the file: -1, -2 and so on.
	 */
	protected function fxSorted(array $rules): array
	{
		$last = static fn (int $id): int => $id > 0 ? $id : ($id < 0 ? 4294967296 - $id : PHP_INT_MAX);
		uasort($rules, static fn ($a, $b) => [(int) $a['ordering'], $last((int) $a['id'])] <=> [(int) $b['ordering'], $last((int) $b['id'])]);

		return $rules;
	}

	/**
	 * Addresses to follow when looking for a loop of this redirect. With a fixed target
	 * every loop goes through that target. With find_and_replace the target depends on the
	 * address, so examples are tried: ones made from the source, menu pages and logged pages.
	 *
	 * @return array<string, bool> address => is it one this account may not see
	 */
	private function fxStarts(array $row): array
	{
		$starts = array_fill_keys($this->fxMade($row), false);
		if ($row['action_type'] === 'redirect_to_menu_item' || $row['match_type'] !== 'find_and_replace') {
			return $starts + $this->fxTargetPaths($row);
		}
		$known  = 0;
		$begin  = microtime(true);
		foreach ([$this->fxLivePages(), array_flip($this->fxLogged())] as $addresses) {
			foreach ($addresses as $path => $shown) {
				if ($this->fxTried + microtime(true) - $begin > self::TRY_SECONDS) {
					$this->fxLimit('Trying the find_and_replace redirects on known addresses was stopped after ' . self::TRY_SECONDS . ' seconds, so a loop can have been missed. test_fix404_address tries one address.');
					break 2;
				}
				if (isset($starts[$path]) || !$this->fxMatches((string) $path, $row)) {
					continue;
				}
				$starts[$path] = $shown === self::HIDDEN;
				if (++$known >= 30) {
					break 2;
				}
			}
		}
		$this->fxTried += microtime(true) - $begin;

		return $starts;
	}

	/**
	 * Where this redirect leads on this site: one address, or one per language with a menu item as the target.
	 *
	 * @return array<string, bool> as fxStarts()
	 */
	private function fxTargetPaths(array $row): array
	{
		if ($row['action_type'] === 'redirect_to_menu_item') {
			$hidden = !$this->fxSeesMenuItem((int) $row['target_url']);

			return array_fill_keys(array_map(fn ($language) => $this->fxPath($this->fxMenuTarget((int) $row['target_url'], $language)), $this->fxVisitorLanguages($row)), $hidden);
		}

		return $this->fxOutside((string) $row['target_url']) ? [] : [$this->fxPath((string) $row['target_url']) => false];
	}

	/**
	 * Addresses further up from which a visitor now passes more redirects than browsers follow:
	 * a redirect in the middle or at the end can join two rows into one that is too long.
	 *
	 * Works back from the addresses the changed redirects take, over the sources and targets
	 * that are in the list. What find_and_replace makes of an address further up is not known here.
	 *
	 * @param array $rules the redirects after the change
	 * @param bool  $cut   set when there was no time to look at all of them
	 *
	 * @return array<string, bool> as fxStarts()
	 */
	private function fxHeads(array $touched, array $rules, bool &$cut): array
	{
		$stop  = microtime(true) + self::FOLLOW_SECONDS;
		$known = [];
		$from  = [];
		foreach ($rules as $rule) {
			if ((int) $rule['state'] !== 1 || !in_array($rule['action_type'], ['redirect_to_url', 'redirect_to_menu_item'], true) || ($rule['match_type'] === 'find_and_replace' && $rule['action_type'] === 'redirect_to_url')) {
				continue;
			}
			foreach ($this->fxTargetPaths($rule) as $path => $hidden) {
				$known[$path]  = $hidden && ($known[$path] ?? true);
				$from[$path][] = $rule;
			}
		}
		$heads = [];
		$seen  = [];
		foreach ($touched as $one) {
			$whole = $one['_pattern'] === null && $one['match_type'] === 'full_url';
			foreach ($whole ? [$one['_source'] => false] : $known + array_fill_keys($this->fxMade($one), false) as $seed => $hidden) {
				if (microtime(true) > $stop) {
					$cut = true;

					return $heads;
				}
				if (isset($seen[$seed]) || !$this->fxMatches((string) $seed, $one)) {
					continue;
				}
				$seen[$seed] = true;
				$walk        = $this->fxFollow((string) $seed, $rules);
				$back        = self::HOPS + 1 - count(array_column($walk['steps'], 'to'));
				if ($this->fxStuck($walk) !== null) {
					$heads[$seed] = $hidden;
					continue;
				}
				if ($back > self::HOPS) {
					continue;
				}
				$row = [(string) $seed];
				while ($row !== [] && $back-- > 0) {
					$next = [];
					foreach ($row as $path) {
						foreach ($from[$path] ?? [] as $rule) {
							foreach ($this->fxSources($rule, $known) as $source) {
								if (microtime(true) > $stop) {
									$cut = true;

									return $heads;
								}
								$hit = isset($next[$source]) ? null : $this->fxResolve((string) $source, $rules);
								if ($hit !== null && (int) $hit['rule']['id'] === (int) $rule['id'] && !$this->fxOutside($hit['target']) && $this->fxPath($hit['target']) === $path) {
									$next[$source] = true;
								}
							}
						}
					}
					$row = array_map('strval', array_keys($next));
				}
				if ($row !== []) {
					$heads[$row[0]] = $known[$row[0]] ?? false;
				}
			}
		}

		return $heads;
	}

	/** Addresses this redirect takes: its source, or for a pattern the targets in the list that match it and made-up examples. */
	private function fxSources(array $rule, array $known): array
	{
		if ($rule['_pattern'] === null && $rule['match_type'] === 'full_url') {
			return [$rule['_source']];
		}

		return array_merge(array_values(array_filter(array_map('strval', array_keys($known)), fn ($path) => $this->fxMatches($path, $rule))), $this->fxMade($rule));
	}

	/** Made-up addresses that this redirect takes. */
	private function fxMade(array $row): array
	{
		$made = $row['_pattern'] === null ? [$row['_source'], $row['_source'] . 'x', 'x/' . $row['_source'] . '/x'] : $this->fxExamples(str_replace('&amp;', '&', $row['_source']));

		return array_values(array_filter($made, fn ($path) => $this->fxMatches((string) $path, $row)));
	}

	/** Texts this regular expression could match. The caller checks them against the real thing. */
	private function fxExamples(string $pattern): array
	{
		$out = [];
		for ($round = 0; $round < 8; $round++) {
			$at = 0;
			try {
				$out[] = $this->fxExampleOf($pattern, $at, $round);
			} catch (\UnexpectedValueException) {
				return array_unique($out);
			}
		}

		return array_unique($out);
	}

	/** One example up to the closing bracket or the end. Each round takes another alternative; odd rounds leave out what may be left out. */
	private function fxExampleOf(string $pattern, int &$at, int $round): string
	{
		$options = [''];
		while ($at < strlen($pattern) && $pattern[$at] !== ')') {
			$char = $pattern[$at++];
			$atom = $char;
			if ($char === '|') {
				$options[] = '';
				continue;
			}
			if ($char === '^' || $char === '$') {
				continue;
			}
			if ($char === '.') {
				$atom = 'x';
			} elseif ($char === '(') {
				preg_match('/\G(?:\?(?:#[^)]*|[a-z^\-]*(?=\))|[a-z^\-]*:|<?[=!]|[>|]|P?<\w+>|\'\w+\'))?/i', $pattern, $m, 0, $at);
				if (($m[0] ?? '') === '' && in_array($pattern[$at] ?? '', ['?', '*'], true)) {
					throw new \UnexpectedValueException();
				}
				$at  += strlen($m[0] ?? '');
				$atom = $this->fxExampleOf($pattern, $at, $round);
				if (($pattern[$at] ?? '') !== ')') {
					throw new \UnexpectedValueException();
				}
				$at++;
				if (preg_match('/^\?<?[=!]$/', $m[0] ?? '')) {
					$atom = '';
				}
			} elseif ($char === '[' || $char === '\\') {
				if (!preg_match($char === '[' ? '/\G\^?\]?(?:\[:\^?\w+:\]|\\\\.|[^\]\\\\])*\]/s' : '/\G(?:[pP](?:\{\^?\w+\}|\w)|x[0-9a-f]{2}|[^kKQEgpPxouc0-9])/s', $pattern, $m, 0, $at)) {
					throw new \UnexpectedValueException();
				}
				$at  += strlen($m[0]);
				$atom = null;
				if ($char === '\\' && preg_match('/^[bBAzZG]$/', $m[0])) {
					$atom = '';
				}
				foreach ($atom === null ? array_merge(['a', '1', 'x', '-', '_', '/', '.', ' '], array_map('chr', range(33, 126))) : [] as $try) {
					if (@preg_match('~^' . str_replace('~', '\~', $char . $m[0]) . '$~iD', $try) === 1) {
						$atom = $try;
						break;
					}
				}
				if ($atom === null) {
					throw new \UnexpectedValueException();
				}
			}
			$times = 1;
			if (preg_match('/\G(?:([*+?])|\{(\d+)(,\d*)?\})[+?]?/', $pattern, $m, 0, $at)) {
				$at   += strlen($m[0]);
				$least = ($m[2] ?? '') !== '' ? (int) $m[2] : ($m[1] === '+' ? 1 : 0);
				$times = ($m[1] ?? '') === '' && !isset($m[3]) ? $least : max($least, $round % 2 === 0 ? 1 : 0);
				if ($times > 50) {
					throw new \UnexpectedValueException();
				}
			}
			$options[count($options) - 1] .= str_repeat($atom, $times);
			if (strlen($options[count($options) - 1]) > 2000) {
				throw new \UnexpectedValueException();
			}
		}

		return $options[$round % count($options)];
	}

	/** find_and_replace: is the start of the new address surely fixed text of the target? */
	private function fxFixedStart(array $row): bool
	{
		$target = (string) $row['target_url'];
		$start  = strtolower((string) preg_split('/\$|\\\\\d/', $target)[0]);
		// "h${1}" could become https://…, so text that begins like that is not fixed enough.
		if ($row['_pattern'] === null || $start === '' || str_starts_with('https://', $start) || str_starts_with('http://', $start)) {
			return false;
		}

		return str_contains($target, '${') || $this->fxAnchored((string) $row['_source']);
	}

	/** Does every match of this pattern begin at the start of the address? False when in doubt. */
	private function fxAnchored(string $pattern): bool
	{
		if (preg_match('/\\\\[KkQE]|\(\?[a-z\-^]*m|\(\*/i', $pattern)) {
			return false;
		}
		$plain = (string) preg_replace(['/\\\\./s', '/\[\^?\]?(?:\[:\^?\w+:\]|[^\]])*\]/s'], 'x', $pattern);
		do {
			$plain = (string) preg_replace('/\([^()]*\)/s', 'x', $plain, -1, $count);
		} while ($count > 0);
		if (strpbrk($plain, '()[]') !== false) {
			return false;
		}
		foreach (explode('|', $plain) as $part) {
			if (!preg_match('/^\^(?![?*+{])/', $part)) {
				return false;
			}
		}

		return true;
	}

	/** What happens to a page that is there now: null when it still opens. */
	private function fxOutcome(string $path, array $rules): ?array
	{
		$hit = $this->fxResolve($path, $rules);
		if ($hit === null || $hit['rule']['action_type'] === 'do_nothing') {
			return null;
		}
		if ($this->fxIsHome($path)) {
			// index.php → the home page changes nothing for the visitor.
			$walk = $this->fxFollow($path, $rules);
			if (!$walk['loop'] && $walk['end'] === 'page' && $this->fxIsHome($walk['at'])) {
				return null;
			}
		}

		return ['by' => (int) $hit['rule']['id'], 'does' => $hit['rule']['action_type'] === 'error_404' ? 'error ' . (int) $hit['rule']['action_code'] : 'to ' . $hit['target']];
	}

	/**
	 * @param ?array $moved gets the same for pages that were taken before and go elsewhere now
	 *
	 * @return array<int, string> id of the redirect => the pages it takes in $after that opened in $before
	 */
	protected function fxTaken(array $before, array $after, ?array &$moved = null): array
	{
		$moved = [];
		$taken = [];
		$pages = $this->fxLivePages();
		$stop  = microtime(true) + self::PAGE_SECONDS;
		$done  = 0;
		foreach ($pages as $path => $shown) {
			if (microtime(true) > $stop) {
				$this->fxLimit('Looking for live pages the redirects take was stopped after ' . self::PAGE_SECONDS . ' seconds, at ' . $done . ' of ' . count($pages) . ' addresses. The others can be taken without being named here.');
				break;
			}
			$done++;
			$now = $this->fxOutcome((string) $path, $after);
			$then = $now === null ? null : $this->fxOutcome((string) $path, $before);
			if ($now !== null && $then === null) {
				$taken[$now['by']][] = $shown;
			} elseif ($now !== null && $then['does'] !== $now['does']) {
				$moved[$now['by']][] = $shown;
			}
		}
		$moved = array_map(fn (array $pages) => $this->fxPages($pages), $moved);

		return array_map(fn (array $pages) => $this->fxPages($pages), $taken);
	}

	/** Names of pages in one line; those the account cannot see are only counted. */
	private function fxPages(array $pages): string
	{
		$seen   = array_values(array_filter($pages, static fn ($p) => $p !== self::HIDDEN));
		$hidden = count($pages) - count($seen);

		return implode(' and ', array_filter([$this->fxSome($seen), $hidden > 0 ? $hidden . ($hidden === 1 ? ' page' : ' pages') . ' this account cannot see' : '']));
	}

	/**
	 * What a change of the list does to the site as a whole. Taking a redirect away, moving
	 * it or switching it off can open the way for another one, so the outcome is compared.
	 *
	 * @param array $before  all redirects as they are, prepared and in order
	 * @param array $after   all redirects as they will be
	 * @param array $touched the redirects that change, as they were and as they will be
	 *
	 * @return array{loop: ?string, live: array<int, string>, moved: array<int, string>, options: string[]} loop: see fxStuck(), moved: see fxTaken()
	 */
	protected function fxImpact(array $before, array $after, array $touched): array
	{
		$live    = $this->fxTaken($before, $after, $moved);
		$out     = ['loop' => null, 'live' => $live, 'moved' => $moved, 'options' => []];
		$touched = array_map(fn ($r) => isset($r['_source']) ? $r : $this->fxPrepared($r), $touched);
		$cut     = false;
		$starts  = $this->fxHeads($touched, $after, $cut);
		$stop    = microtime(true) + self::FOLLOW_SECONDS;
		foreach ($after as $rule) {
			if ((int) $rule['state'] !== 1 || !in_array($rule['action_type'], ['redirect_to_url', 'redirect_to_menu_item'], true)) {
				continue;
			}
			$swaps = $rule['match_type'] === 'find_and_replace' && $rule['action_type'] === 'redirect_to_url';
			foreach ($swaps ? $this->fxStarts($rule) : $this->fxTargetPaths($rule) as $path => $hidden) {
				if (isset($starts[$path])) {
					continue;
				}
				foreach ($touched as $one) {
					if ($swaps || $this->fxMatches((string) $path, $one)) {
						if (count($starts) >= self::FOLLOW_LIMIT || microtime(true) > $stop) {
							$cut = true;
							break 3;
						}
						$starts[$path] = $hidden;
						break;
					}
				}
			}
		}
		$done = 0;
		$stop = microtime(true) + self::FOLLOW_SECONDS;
		foreach ($starts as $path => $hidden) {
			if (microtime(true) > $stop) {
				$cut = true;
				break;
			}
			$done++;
			$walk = $this->fxFollow((string) $path, $after, $hidden);
			if ($this->fxStuck($walk) !== null && $this->fxStuck($this->fxFollow((string) $path, $before, $hidden)) === null) {
				$out['loop'] = $this->fxStuck($walk);
				$cut         = false;
				break;
			}
		}
		if ($cut) {
			$this->fxLimit('This change touches many redirects. Only ' . $done . ' addresses were followed to look for loops and rows of more than 20 redirects, so one can have been missed. check_fix404_health looks at each redirect.');
		}
		try {
			$stored = $this->fxStored();
		} catch (\Throwable) {
			return $out;
		}
		foreach (['all' => 'redirect_all_404errors_in_one_page', 'danger' => 'danger_strings_redirection'] as $what => $switch) {
			if ($this->fxValue($stored, $switch)) {
				$then = $this->fxDestinationCheck($stored, $what, $before);
				$now  = $this->fxDestinationCheck($stored, $what, $after);
				foreach (array_diff(array_merge($now['loop'] !== null ? [$now['loop']] : [], $now['warnings']), array_merge($then['loop'] !== null ? [$then['loop']] : [], $then['warnings'])) as $text) {
					$out['options'][] = 'The option that redirects ' . ($what === 'all' ? 'all missing pages' : 'visits with a danger string') . ' is on. After this change: ' . $text;
				}
			}
		}

		return $out;
	}

	/** The things of fxImpact() somebody has to agree to, as sentences. */
	protected function fxAsk(array $impact): array
	{
		$ask = array_merge($this->fxMoved($impact), $impact['options']);
		if ($impact['live'] !== []) {
			array_unshift($ask, 'Redirects run on every address, and after this change they also take pages that are live now: ' . implode('; ', array_map(static fn ($id, $pages) => ($id > 0 ? 'redirect ' . $id . ' takes ' : '') . $pages, array_keys($impact['live']), $impact['live'])) . '. Visitors could no longer open them.');
		}

		return $ask;
	}

	/** Pages a redirect takes already, and that go elsewhere after this change. */
	protected function fxMoved(array $impact): array
	{
		return $impact['moved'] === [] ? [] : ['Pages that a redirect takes already go somewhere else after this change: ' . implode('; ', array_map(fn ($id, $pages) => lcfirst($this->fxName($id)) . ' takes ' . $pages, array_keys($impact['moved']), $impact['moved'])) . '.'];
	}

	protected const OPEN = 'With find_and_replace the start of the new address comes from the visitor here, so anyone can make a link on this site that leads to another site. Safer: a regex source that starts with ^ and a target that starts with fixed text.';

	/** "5 warnings and N more": never cut without saying so. */
	protected function fxFirst(string $key, array $items, int $max = 20): array
	{
		return $items === [] ? [] : [$key => array_slice($items, 0, $max)] + (count($items) > $max ? ['more_' . $key => count($items) - $max] : []);
	}

	protected function fxSome(array $items, int $max = 8): string
	{
		$more = count($items) - $max;

		return implode(', ', array_slice($items, 0, $max)) . ($more > 0 ? ' and ' . $more . ' more' : '');
	}

	// --------------------------------------------------------------- writing

	/** Text as the extension's own form stores it. Refuses what Joomla's filter would strip. */
	private function fxFiltered(string $key, string $value): string
	{
		$plain = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$clean = (string) InputFilter::getInstance()->clean($plain, 'string');
		if ($clean !== $plain) {
			throw $this->fxBad($key . ' has HTML in it, which Fix 404 Error Links does not store.');
		}

		return $plain;
	}

	protected function fxSource(string $source, bool $regex): string
	{
		$source = $this->fxFiltered('source', trim($source));
		if ($source === '') {
			throw $this->fxBad('source is empty.');
		}
		if (str_starts_with($source, '/')) {
			throw $this->fxBad('source must not start with a slash: give the part after the site address, for example old-page.');
		}
		if (preg_match('/\s/u', $source)) {
			throw $this->fxBad('source cannot have spaces' . ($regex ? '; use \s in the pattern.' : '. For an address with a space, set regex to true and write \s.'));
		}
		if (preg_match('#^\^?[a-z][a-z0-9+.\-]*://#i', $source)) {
			throw $this->fxBad('source must be the part after the site address, without https:// and the domain.');
		}
		if (mb_strlen($source) > 2048) {
			throw $this->fxBad('source is longer than 2048 characters.');
		}

		return $source;
	}

	protected function fxTargetUrl(string $target, array $row, string $key = 'target'): string
	{
		$target = $this->fxFiltered($key, trim($target));
		if (preg_match('/\s/u', $target)) {
			throw $this->fxBad($key . ' cannot have spaces.');
		}
		if (str_starts_with($target, '/') || str_starts_with($target, '\\')) {
			throw $this->fxBad($key . ' must not start with a slash: give a page of this site as new-page, an empty text for the home page, or a full https:// address.');
		}
		if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $target) && !$this->fxAbsolute($target)) {
			throw $this->fxBad($key . ' must be a page of this site or an address that starts with https:// or http://.');
		}
		if (mb_strlen($target) > 2048) {
			throw $this->fxBad($key . ' is longer than 2048 characters.');
		}
		$replace = ($row['match_type'] ?? '') === 'find_and_replace';
		if ($replace && !empty($row['regex']) && preg_match('/^(?:\$\{?\d|\\\\\d)/', $target)) {
			throw $this->fxBad($key . ' starts with a part of the visited address, so anyone could make a link on this site that leads to another site. Start it with fixed text, for example new/' . mb_substr($target, 0, 60) . '.');
		}
		if ($this->fxAbsolute($target)) {
			preg_match('#^https?://([^/?\#\\\\]*)(.?)#i', $target, $m);
			if ($replace && preg_match('/\$|\\\\\d/', $m[1])) {
				throw $this->fxBad($key . ': the domain cannot come from the visited address, because visitors could then be sent anywhere.');
			}
			if (!preg_match('/^[\p{L}\p{N}](?:[\p{L}\p{N}.\-]*[\p{L}\p{N}])?(?::\d{1,5})?$|^\[[0-9a-f:.]+\](?::\d{1,5})?$/iu', $m[1])) {
				throw $this->fxBad($key . ' has no valid domain name.');
			}
			if ($replace && $m[2] !== '/' && !(!empty($row['regex']) && str_contains($target, '${'))) {
				throw $this->fxBad($key . ': put a / after the domain. Without it the rest of the visited address becomes part of the domain.');
			}
		}

		return $target;
	}

	/** Refuse a pattern that does not compile: Fix 404 Error Links would try it on every page. */
	protected function fxRequirePattern(array $row): void
	{
		if ((int) $row['regex'] !== 1) {
			return;
		}
		$error = null;
		set_error_handler(static function (int $no, string $text) use (&$error): bool {
			$error = $text;

			return true;
		});
		try {
			$ok = preg_match($this->fxPrepared($row)['_pattern'], 'a/b-c?d=1') !== false;
		} finally {
			restore_error_handler();
		}
		if (!$ok) {
			throw $this->fxBad('source is not a valid regular expression: ' . $this->fxShow(trim((string) preg_replace('/^preg_match\(\):\s*/', '', $error ?? preg_last_error_msg()))) . '.');
		}
	}

	/**
	 * A redirect row from a tool's arguments, checked. $old keeps what is left out.
	 *
	 * @param bool $pro  may use what the free edition's form does not offer
	 */
	protected function fxRow(array $arguments, ?array $old, bool $pro): array
	{
		$row = $old ?? [
			'ordering' => 0, 'state' => 1, 'source_url' => '', 'target_url' => '', 'regex' => 0, 'match_type' => 'full_url',
			'source_match_http_code' => 404, 'action_type' => 'redirect_to_url', 'action_code' => 301, 'notes' => '',
		];
		$state = $this->fxChoice($arguments, 'state', ['published', 'unpublished']);
		if ($state !== null) {
			$row['state'] = $state === 'published' ? 1 : 0;
		}
		$row['regex']      = (int) ($this->fxBool($arguments, 'regex') ?? (int) $row['regex'] === 1);
		$row['match_type'] = $this->fxChoice($arguments, 'match_type', $pro ? self::MATCH_TYPES : ['full_url'], self::MATCH_TYPES) ?? $row['match_type'];
		$source            = $this->fxText($arguments, 'source', 2048);
		if ($source !== null) {
			$row['source_url'] = $old !== null && trim($source) === (string) $old['source_url'] ? $old['source_url'] : $this->fxSource($source, $row['regex'] === 1);
		} elseif ($old === null) {
			throw $this->fxBad('source is required.');
		}
		// What stays as it is was accepted before, also when the extension's own screen allows more.
		$kept = $old !== null && $row['source_url'] === (string) $old['source_url'] && $row['regex'] === (int) $old['regex'] && $row['match_type'] === $old['match_type'];
		if (!$kept || ((int) $row['state'] === 1 && (int) $old['state'] !== 1)) {
			$this->fxRequirePattern($row);
		}

		$before = $old === null ? null : (string) $old['action_type'];
		$action = $this->fxChoice($arguments, 'action', $pro ? self::ACTIONS : ['redirect_to_url', 'error_404', 'do_nothing'], self::ACTIONS) ?? $before ?? 'redirect_to_url';
		$new    = $action !== $before;

		$row['action_type'] = $action;
		$target             = $this->fxText($arguments, 'target', 2048);
		$item               = $this->fxInt($arguments, 'target_menu_item', 1, 4294967295);
		if ($target !== null && $action !== 'redirect_to_url') {
			throw $this->fxBad('target is only for the action redirect_to_url; this redirect has ' . $action . '.');
		}
		if ($item !== null && $action !== 'redirect_to_menu_item') {
			throw $this->fxBad('target_menu_item is only for the action redirect_to_menu_item; this redirect has ' . $action . '.');
		}
		if ($action === 'redirect_to_url') {
			if ($target === null && $new) {
				throw $this->fxBad('target is required for the action redirect_to_url. An empty text means the home page.');
			}
			$kept = $kept && !$new && ($target === null || trim($target) === (string) $old['target_url']);
			if (!$kept && ($target !== null || $old === null || $row['match_type'] !== $old['match_type'] || $row['regex'] !== (int) $old['regex'])) {
				$row['target_url'] = $this->fxTargetUrl($target ?? (string) $row['target_url'], $row);
			}
			if (!$kept && $row['target_url'] === $row['source_url']) {
				throw $this->fxBad('source and target are the same.');
			}
		} elseif ($action === 'redirect_to_menu_item') {
			if ($item === null && $new) {
				throw $this->fxBad('target_menu_item is required for the action redirect_to_menu_item.');
			}
			if ($item !== null) {
				$row['target_url'] = (string) $this->fxRequireMenuItem($item, 'target_menu_item');
			}
		} elseif ($new) {
			$row['target_url'] = '';
		}

		$codes = ['error_404' => self::ERROR_CODES, 'do_nothing' => []][$action] ?? self::REDIRECT_CODES;
		$free  = ['error_404' => 404, 'do_nothing' => 0][$action] ?? 301;
		$code  = $this->fxInt($arguments, 'http_code', 100, 599);
		if ($code !== null) {
			$allowed = $pro ? $codes : array_filter([$free]);
			if (!in_array($code, $allowed, true)) {
				throw $this->fxBad($allowed === [] ? 'http_code cannot be set for the action do_nothing.' : 'http_code for the action ' . $action . ' must be ' . implode(', ', $allowed) . '.'
					. (!$pro && in_array($code, $codes, true) ? ' ' . $code . self::PRO_HINT : ''));
			}
			$row['action_code'] = $code;
		} elseif ($new) {
			$row['action_code'] = $free;
		}

		$notes = $this->fxText($arguments, 'notes', 10000);
		if ($notes !== null) {
			$row['notes'] = $this->fxFiltered('notes', $notes);
		}

		return $row;
	}

	/** Another redirect with the same source, match type and regex setting. */
	protected function fxTwin(array $row, array $all): ?int
	{
		$source = $this->fxEncoded((string) $row['source_url']);
		foreach ($all as $other) {
			if ((int) $other['id'] !== (int) ($row['id'] ?? 0) && ($other['_source'] ?? $this->fxEncoded((string) $other['source_url'])) === $source
				&& $other['match_type'] === $row['match_type'] && (int) $other['regex'] === (int) $row['regex'] && (int) $other['state'] !== -2) {
				return (int) $other['id'];
			}
		}

		return null;
	}

	/** The number after the last one, so a new redirect has a certain place: it runs last. */
	protected function fxNextOrder(array $all): int
	{
		return $all === [] ? 0 : min(2147483647, max(array_map(static fn ($r) => (int) $r['ordering'], $all)) + 1);
	}

	/**
	 * Switching a redirect on or off needs Edit State, also as a part of adding, importing or
	 * changing it. A new one for which nobody asked a state comes in as unpublished instead.
	 *
	 * @return ?string what to tell then
	 */
	protected function fxStateAllowed(array &$row, ?array $old, bool $asked): ?string
	{
		if ((int) $row['state'] === (int) ($old['state'] ?? 0) || $this->fxMay('core.edit.state')) {
			return null;
		}
		if ($old === null && !$asked) {
			$row['state'] = 0;

			return 'Unpublished, because the account this AI app acts for lacks the "core.edit.state" permission on com_fix404errorlinks.';
		}
		throw new McpException(-32002, 'Nothing was changed. The account this AI app acts for lacks the "core.edit.state" permission on com_fix404errorlinks, so it cannot ' . ((int) $row['state'] === 1 ? 'publish' : 'unpublish') . ' a redirect.');
	}

	/** Insert, or update only what differs from $old, inside the caller's transaction. Reads it back. */
	protected function fxStore(array $row, ?array $old = null): int
	{
		$row = array_filter($row, static fn ($k) => !str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY);
		$id  = (int) ($row['id'] ?? 0);
		if ($id === 0) {
			$row          += ['hits' => 0, 'last_access' => Factory::getDate()->toSql()];
			$object        = (object) array_diff_key($row, ['id' => 0]);
			$this->db->insertObject('#__fix404errorlinks_redirects', $object);
			$id = (int) $this->db->insertid();
		} else {
			// Leave the counters alone, and every column this change is not about.
			$object = (object) (['id' => $id] + array_filter(array_diff_key($row, ['hits' => 0, 'last_access' => 0]), static fn ($v, $k) => $old === null || (string) ($old[$k] ?? '') !== (string) $v, ARRAY_FILTER_USE_BOTH));
			if (count((array) $object) > 1) {
				$this->db->updateObject('#__fix404errorlinks_redirects', $object, 'id');
			}
		}
		$now = $this->fxRuleRows([$id])[$id];
		foreach ((array) $object as $key => $value) {
			if ($key !== 'id' && (string) $now[$key] !== (string) $value) {
				throw new \RuntimeException('the database did not keep ' . $key . ' as sent. Nothing was changed.');
			}
		}

		return $id;
	}

	/** The arguments the create and update tools share. */
	protected function fxRuleProperties(bool $pro, bool $update): array
	{
		return array_filter([
			'source'           => ['type' => 'string', 'description' => 'The address to catch: the part after the site address, without a slash in front (old-page, index.php/old?id=5). Capitals and small letters count as the same, except in very long addresses.'],
			'match_type'       => $pro
				? ['type' => 'string', 'enum' => self::MATCH_TYPES, 'description' => 'full_url: the whole address. contains_string, start_with, end_with: a part of it. find_and_replace: replace the source by the target inside the address and go there.']
				: ($update ? ['type' => 'string', 'enum' => ['full_url'], 'description' => 'Set a redirect with a Pro match type back to full_url.'] : null),
			'regex'            => ['type' => 'boolean', 'description' => 'The source is a regular expression. It is matched without regard to case, from the start of the address for full_url and start_with, up to the end only for end_with; add $ yourself for full_url.'],
			'action'           => ['type' => 'string', 'enum' => $pro ? self::ACTIONS : ['redirect_to_url', 'error_404', 'do_nothing'],
				'description' => 'redirect_to_url goes to target' . ($pro ? '; redirect_to_menu_item goes to target_menu_item' : '') . '; error_404 answers with an error code and an empty page; do_nothing leaves the address alone, also for later redirects.'],
			'target'           => ['type' => 'string', 'description' => 'For redirect_to_url: a page of this site without a slash in front (new-page), an empty text for the home page, or a full https:// address.'
				. ($pro ? ' With find_and_replace and regex: $1 or ${1} for the first group, ${1//-/+} for that group with hyphens as plus signs.' : '')],
			'target_menu_item' => $pro ? ['type' => 'integer', 'description' => 'For redirect_to_menu_item: the id of a published site menu item (list_menu_items).'] : null,
			'http_code'        => ['type' => 'integer', 'enum' => $pro ? array_merge(self::REDIRECT_CODES, self::ERROR_CODES) : [301, 404],
				'description' => $pro ? 'Redirects: 301 (default), 302, 303, 304, 307, 308. error_404: 404 (default), 400, 401, 403, 410, 418.' : '301 for a redirect, 404 for error_404. These are also the defaults.'],
			'notes'            => ['type' => 'string', 'description' => 'Notes for administrators.'],
			'state'            => ['type' => 'string', 'enum' => ['published', 'unpublished']],
			'confirm'          => ['type' => 'boolean', 'description' => 'true to save a redirect that also takes the home page or a page in a menu, or that could be used to send visitors to other sites.'],
			'dry_run'          => ['type' => 'boolean', 'description' => 'true: check and show the result, save nothing.'],
			'try_address'      => ['type' => 'string', 'description' => 'With dry_run: an address of this site to try the redirect on.'],
		], static fn ($p) => $p !== null);
	}

	/** What the create tools take on top of fxRuleProperties(). */
	protected function fxCreateProperties(): array
	{
		return [
			'error_log_id'     => ['type' => 'integer', 'description' => 'Use the address of this entry of the 404 log as the source (list_fix404_error_logs).'],
			'delete_log_entry' => ['type' => 'boolean', 'description' => 'With error_log_id: delete that log entry once the redirect is saved. Default false.'],
		];
	}

	/** create_…: check, save and answer. */
	protected function fxCreate(array $arguments, bool $pro): array
	{
		$log    = $this->fxInt($arguments, 'error_log_id', 1, 4294967295);
		$delete = $this->fxBool($arguments, 'delete_log_entry') ?? false;
		if ($log !== null) {
			if (isset($arguments['source'])) {
				throw $this->fxBad('Give source or error_log_id, not both.');
			}
			$arguments['source'] = $this->fxDecoded((string) $this->fxLogRows([$log])[$log]['error_url']);
		} elseif ($delete) {
			throw $this->fxBad('delete_log_entry needs error_log_id.');
		}
		if ($delete) {
			$this->fxRequire('core.delete');
		}

		return $this->fxSave($this->fxRow($arguments, null, $pro), null, $arguments, $delete ? $log : null);
	}

	/** update_…: check, save and answer. */
	protected function fxUpdate(array $arguments, bool $pro): array
	{
		$id = $this->fxInt($arguments, 'id', 1, 4294967295) ?? throw $this->fxBad('id is required.');
		if (array_diff_key($arguments, ['id' => 0, 'confirm' => 0, 'dry_run' => 0, 'try_address' => 0]) === []) {
			throw $this->fxBad('Give at least one thing to change.');
		}
		if (array_key_exists('state', $arguments)) {
			$this->fxRequire('core.edit.state');
		}

		$old = $this->fxRuleRows([$id])[$id];

		return $this->fxSave($this->fxRow($arguments, $old, $pro), $old, $arguments);
	}

	private function fxSave(array $row, ?array $old, array $arguments, ?int $log = null): array
	{
		$confirmed = $this->fxConfirmed($arguments);
		$dry       = $this->fxBool($arguments, 'dry_run') ?? false;
		$try       = $this->fxText($arguments, 'try_address', 2048);
		if ($try !== null && !$dry) {
			throw $this->fxBad('try_address needs dry_run: true. For saved redirects use test_fix404_address.');
		}
		$all = $this->fxRules();
		if ($old === null) {
			$row['ordering'] = $this->fxNextOrder($all);
		}
		$note = $this->fxStateAllowed($row, $old, array_key_exists('state', $arguments));
		$twin = $this->fxTwin($row, $all);
		if ($twin !== null) {
			throw $this->fxBad('Redirect ' . $twin . ' already has this source, match type and regex setting. Change that one instead.');
		}
		$review = $this->fxReview($row, $all, $try !== null ? $this->fxPath($try) : null);
		if ($review['loop'] !== null) {
			throw $this->fxBad('This redirect would send visitors ' . $review['loop'] . '. Change the source or the target, or save it as unpublished.');
		}
		$impact = $this->fxImpact($all, $this->fxWith($all, $row), $old !== null ? [$old, $row] : [$row]);
		if ($impact['loop'] !== null) {
			throw $this->fxBad('After this change other redirects would send visitors ' . $impact['loop'] . '.');
		}
		$ask  = $this->fxAsk($impact);
		$same = $old !== null && array_intersect_key($row, $keys = array_flip(['state', 'source_url', 'target_url', 'regex', 'match_type', 'action_type'])) == array_intersect_key($old, $keys);
		if ($review['open'] && !$same && (int) $row['state'] === 1) {
			$ask[] = self::OPEN;
		} elseif ($review['open']) {
			$review['warnings'][] = self::OPEN;
		}
		if ($ask !== [] && !$confirmed && !$dry) {
			throw $this->fxBad(implode(' ', $ask) . ' Send confirm: true to save it anyway.');
		}
		$warnings = array_merge($note !== null ? [$note] : [], $ask, $review['warnings']);
		if (!$this->fxPluginOn('system', 'fix404errorlinks')) {
			$warnings[] = 'The plugin System - Fix 404 Error Links is switched off, so no redirect works at the moment.';
		}
		$warnings = $warnings !== [] ? ['warnings' => $warnings] : [];
		if ($dry) {
			$view = $this->fxRuleView($row + ['id' => 0, 'hits' => 0, 'last_access' => null]);
			if ($view['id'] === 0) {
				unset($view['id']);
			}

			return ['ok' => true, 'saved' => false, 'needs_confirm' => $ask !== [], 'redirect' => $view] + ($try !== null ? ['tried' => $this->fxTry($row, $try)] : []) + $warnings;
		}
		$id = $this->fxAtomic(function () use ($row, $old, $log): int {
			$id = $this->fxStore($row, $old);
			if ($log !== null) {
				$this->db->setQuery($this->fxQuery()->delete($this->db->quoteName('#__fix404errorlinks_error404logs'))->where($this->db->quoteName('id') . ' = ' . $log))->execute();
			}

			return $id;
		});
		$this->fxCleanCache();

		return ['ok' => true, 'saved' => true, 'redirect' => $this->fxRuleView($this->fxRuleRows([$id])[$id])] + ($log !== null ? ['deleted_log_entry' => $log] : []) + $warnings;
	}

	/** One address against one redirect that is not saved. */
	private function fxTry(array $row, string $address): array
	{
		$path = $this->fxPath($address);
		$row  = $this->fxPrepared($row);
		$out  = ['address' => '/' . $this->fxDecoded($path), 'matches' => $this->fxMatches($path, $row)];
		if ($out['matches'] && in_array($row['action_type'], ['redirect_to_url', 'redirect_to_menu_item'], true)) {
			$target = $row['action_type'] === 'redirect_to_menu_item' ? $this->fxMenuTarget((int) $row['target_url'], $this->fxLanguageOf($path)) : $this->fxTarget($path, $row);
			$out   += $row['action_type'] === 'redirect_to_menu_item' && !$this->fxSeesMenuItem((int) $row['target_url']) ? ['goes_to' => self::HIDDEN] : ($target === $path ? ['goes_to' => null, 'why' => 'The target is the same address, so the redirect is passed over.'] : ['goes_to' => $this->fxAbsolute($target) ? $target : '/' . $target]);
		}

		return $out;
	}
}
