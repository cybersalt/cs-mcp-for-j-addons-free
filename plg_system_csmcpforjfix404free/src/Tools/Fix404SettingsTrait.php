<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Tools;

\defined('_JEXEC') or die;

/**
 * The options of Fix 404 Error Links: one JSON text in the component's row in #__extensions.
 *
 * RUNS_AS is what the site does while an option was never saved. Fix 404 Error Links'
 * own screen shows bot logging, bot emails and the danger redirect as on until its
 * options are saved for the first time; the site treats those three as off.
 */
trait Fix404SettingsTrait
{
	protected const RUNS_AS = [
		'enable_logging'                          => true,
		'enable_bot_logging'                      => false,
		'danger_strings_logging'                  => true,
		'email_notifications_from_guests'         => true,
		'email_notifications_from_bots'           => false,
		'email_notifications_from_danger_strings' => true,
		'email_recipient'                         => '',
		'send_email_only_once'                    => false,
		'send_email_with_over_x_hits'             => false,
		'send_email_with_over_x_hits_count'       => 5,
		'redirect_all_404errors_in_one_page'      => false,
		'redirect_all_404errors_in_one_page_redirection_type' => 'url',
		'all_404_error_urls_redirects_to_url'     => 'index.php',
		'all_404_error_urls_redirects_to_menuitem' => 0,
		'danger_strings_redirection'              => false,
		'dangerstringslist'                       => "phpmyadmin\nadmin_area\ncheckadmin\nwebmaster\nsysadm",
		'danger_strings_redirection_type'         => 'url',
		'danger_url_redirects_to_url'             => 'index.php',
		'danger_url_redirects_to_menuitem'        => 0,
		'enableGeoIP2Webservice'                  => false,
		'exclude_continents'                      => [],
		'exclude_countries'                       => [],
	];

	/** The options the free edition's screen lets people change. */
	protected const FREE_SETTINGS = [
		'enable_logging'                          => 'Log the missing pages (404) that visitors ask for.',
		'enable_bot_logging'                      => 'Log the missing pages that search engines and other bots ask for too.',
		'danger_strings_logging'                  => 'Log missing pages with a danger string in the address, such as phpmyadmin.',
		'email_notifications_from_guests'         => 'Email a notice when a visitor finds a missing page.',
		'email_notifications_from_bots'           => 'Email a notice when a bot asks for a missing page.',
		'email_notifications_from_danger_strings' => 'Email a notice when a missing page has a danger string in its address.',
	];

	/** What is saved now. Refuses text that is not a JSON object. */
	protected function fxStored(bool $lock = false): array
	{
		$db     = $this->db;
		$sql    = 'SELECT ' . $db->quoteName('params') . ' FROM ' . $db->quoteName('#__extensions') . ' WHERE ' . $db->quoteName('extension_id') . ' = ' . (int) $this->fxComponent()['extension_id'];
		$text   = trim((string) $db->setQuery($sql . ($lock ? ' FOR UPDATE' : ''))->loadResult());
		$stored = $text === '' ? [] : json_decode($text, true);
		if (!is_array($stored)) {
			throw $this->fxBad('The saved options of Fix 404 Error Links are damaged (not valid JSON). Open its options in the Joomla administrator and save them once.');
		}

		return $stored;
	}

	/** The value the site works with: the saved one, or what it does without one. */
	protected function fxValue(array $stored, string $key): mixed
	{
		$default = self::RUNS_AS[$key];
		$value   = $stored[$key] ?? null;
		if ($value === null || $value === '') {
			return $default;
		}
		if (is_bool($default)) {
			return (bool) $value;
		}
		if (is_int($default)) {
			return (int) $value;
		}
		if (is_array($default)) {
			return array_values(array_map('strval', array_filter((array) $value, 'is_scalar')));
		}

		return is_scalar($value) ? (string) $value : $default;
	}

	/** @return array{0: array, 1: string[]} the options that apply now, and those never saved */
	protected function fxEffective(array $keys): array
	{
		$stored = $this->fxStored();
		$values = [];
		$unset  = [];
		foreach ($keys as $key) {
			$values[$key] = $this->fxValue($stored, $key);
			if (!array_key_exists($key, $stored)) {
				$unset[] = $key;
			}
		}

		return [$values, $unset];
	}

	/** Change these options and leave all others as they are. Reads them back. */
	protected function fxWriteSettings(array $changes): void
	{
		$db = $this->db;
		$this->fxAtomic(function () use ($db, $changes): void {
			$stored = array_replace($this->fxStored(true), $changes);
			$text   = (string) json_encode($stored, JSON_THROW_ON_ERROR);
			if (strlen($text) > 65535) {
				throw $this->fxBad('With this change the options of Fix 404 Error Links no longer fit in their database column.');
			}
			$db->setQuery($this->fxQuery()->update($db->quoteName('#__extensions'))->set($db->quoteName('params') . ' = ' . $db->quote($text))
				->where($db->quoteName('extension_id') . ' = ' . (int) $this->fxComponent()['extension_id']))->execute();
			$now = $this->fxStored();
			foreach ($changes as $key => $value) {
				if (($now[$key] ?? null) !== $value) {
					throw new \RuntimeException('the database did not keep ' . $key . ' as sent. Nothing was changed.');
				}
			}
		});
		$this->fxCleanCache();
	}

	/** @return string[] lines of a text option, without empty ones */
	protected function fxLines(string $text): array
	{
		return array_values(array_unique(array_filter(array_map('trim', explode("\n", str_replace("\r", "\n", $text))), static fn ($l) => $l !== '')));
	}

	/** Where "redirect all" or the danger redirect sends people. $what is all or danger. */
	protected function fxDestination(array $stored, string $what): array
	{
		[$type, $url, $menu] = $this->fxDestinationKeys($what);
		if ($this->fxValue($stored, $type) === 'menuitem') {
			return ['target_type' => 'menu_item', 'menu_item' => $this->fxMenuItemView((int) $this->fxValue($stored, $menu))];
		}
		$to = (string) $this->fxValue($stored, $url);

		return ['target_type' => 'url', 'target' => $to, 'outside' => $this->fxOutside($to)];
	}

	private function fxDestinationKeys(string $what): array
	{
		return $what === 'all'
			? ['redirect_all_404errors_in_one_page_redirection_type', 'all_404_error_urls_redirects_to_url', 'all_404_error_urls_redirects_to_menuitem']
			: ['danger_strings_redirection_type', 'danger_url_redirects_to_url', 'danger_url_redirects_to_menuitem'];
	}

	/** The changes for a destination from target / target_menu_item. */
	protected function fxDestinationChange(array $arguments, string $what): array
	{
		[$type, $url, $menu] = $this->fxDestinationKeys($what);
		$target              = $this->fxText($arguments, 'target', 2048);
		$item                = $this->fxInt($arguments, 'target_menu_item', 1, 4294967295);
		if ($target !== null && $item !== null) {
			throw $this->fxBad('Give target or target_menu_item, not both.');
		}
		if ($item !== null) {
			return [$type => 'menuitem', $menu => $this->fxRequireMenuItem($item, 'target_menu_item')];
		}
		if ($target === null) {
			return [];
		}
		$target = $this->fxTargetUrl($target, []);

		// An empty text would mean "not set" and go to index.php, which is the home page too.
		return [$type => 'url', $url => $target === '' ? 'index.php' : $target];
	}

	/** The option that acts on a missing page: danger, all, or null for the site's own 404 page. */
	protected function fxOnMissing(array $stored, string $path, ?string &$word = null): ?string
	{
		foreach ($this->fxLines((string) $this->fxValue($stored, 'dangerstringslist')) as $text) {
			if (str_contains($path, $text)) {
				$word = $text;
				break;
			}
		}

		return $word !== null && $this->fxValue($stored, 'danger_strings_redirection') ? 'danger' : ($this->fxValue($stored, 'redirect_all_404errors_in_one_page') ? 'all' : null);
	}

	/**
	 * Problems with a destination that is switched on. The redirects run on that address
	 * too, and when the page they end at is missing, these options act again.
	 *
	 * @return array{loop: ?string, warnings: string[]} loop: visitors surely go round in circles
	 */
	protected function fxDestinationCheck(array $stored, string $what, array $rules): array
	{
		$out  = ['loop' => null, 'warnings' => []];
		$view = $this->fxDestination($stored, $what);
		$item = $view['target_type'] === 'menu_item' && !isset($view['menu_item']['problem']) ? $this->fxMenuItem((int) $view['menu_item']['id']) : null;
		// A menu item is opened in the language of the visited address: look at each of them.
		$langs = $item === null || $this->fxLanguages()[0] === [] ? [''] : array_values($this->fxLanguages()[0]);
		if ($item !== null && $this->fxFolder() === '' && ($text = $this->fxLanguageWarning((int) $item['id'])) !== []) {
			$out['warnings'] = [$text[0] . ($what === 'all' ? ' Until then those visitors go round in circles.' : '')];
			$langs           = array_intersect($langs, [$item['language']]);
		}
		foreach ($langs as $language) {
			$one             = $this->fxDestinationWalk($stored, $what, $rules, $language);
			$out['loop']   ??= $one['loop'];
			$out['warnings'] = array_values(array_unique(array_merge($out['warnings'], $one['warnings'])));
		}

		return $out;
	}

	/** fxDestinationCheck() for visitors in one language. */
	private function fxDestinationWalk(array $stored, string $what, array $rules, string $language): array
	{
		$out  = ['loop' => null, 'warnings' => []];
		$seen = [];
		$sure = true;
		while (true) {
			$view = $this->fxDestination($stored, $what);
			$item = $view['target_type'] === 'menu_item' ? (int) $view['menu_item']['id'] : null;
			if (isset($view['menu_item']['problem'])) {
				$text = 'The menu item visitors are sent to does not exist or is not published at the moment.';
				if ($what === 'all' && $item > 0 && $this->fxResolve($this->fxPath($this->fxMenuPath($item, $language)), $rules) === null) {
					$out['loop'] = $text . ' So they go round in circles.';
				} else {
					$out['warnings'][] = $text;
				}

				return $out;
			}
			if ($item !== null && ($folder = $this->fxFolderWarning($item)) !== []) {
				$out['warnings'] = $folder;

				return $out;
			}
			if ($item === null && $view['outside']) {
				$out['warnings'][] = 'Visitors are sent to another site: ' . $this->fxShow((string) parse_url($view['target'], PHP_URL_HOST)) . '.';

				return $out;
			}
			$shown = $item === null ? $this->fxShow('/' . $view['target']) : 'menu item ' . $item;
			$walk  = $this->fxFollow($this->fxPath($item === null ? $view['target'] : $this->fxMenuPath($item, $language)), $rules, $item !== null && !$this->fxSeesMenuItem($item));
			$last  = $walk['steps'] === [] ? null : $walk['steps'][count($walk['steps']) - 1];
			if ($this->fxStuck($walk) !== null) {
				$out['loop'] = 'Redirects send visitors of ' . $shown . ' ' . $this->fxStuck($walk) . '.';

				return $out;
			}
			if ($walk['end'] === 'outside') {
				$out['warnings'][] = $this->fxName($last['redirect']) . ' sends ' . $shown . ' on to another site: ' . $this->fxShow((string) $last['to']) . '.';

				return $out;
			}
			if ($walk['end'] === 'error') {
				$out['warnings'][] = $this->fxName($last['redirect']) . ' answers there with code ' . $last['http_code'] . ' and an empty page.';

				return $out;
			}
			$why  = null;
			$page = $this->fxIsPage($walk['at'], $item !== null && $last === null ? $item : 0, $why) ?? ($item !== null && $last === null ? true : null);
			if ($page === true) {
				return $out;
			}
			$sure = $sure && $page === false;
			$to   = $last !== null && isset($last['to']) ? 'Redirects lead from ' . $shown . ' to ' . $this->fxShow($last['to']) . '. ' : '';
			$name = $to !== '' ? $last['to'] : ($walk['hidden'] ? self::HIDDEN : '/' . $this->fxDecoded($walk['at']));
			$next = $this->fxOnMissing($stored, $walk['at']);
			if ($next === null || isset($seen[$walk['at']])) {
				$text = $to . ($page === false ? 'Visitors are sent to ' . ($to === '' && $item !== null ? $shown : $this->fxShow($name)) . '. ' . $why . ' So they '
					: (str_starts_with($walk['at'], 'index.php?') ? 'Whether there is a page at ' . $this->fxShow($name) . ' could not be checked.' : 'No menu item has the address ' . $this->fxShow($name) . '.') . ' If that page does not exist, visitors ')
					. ($next === null ? 'get the 404 page of the site there.' : 'go round in circles.');
				if ($sure && $next !== null) {
					$out['loop'] = $text;
				} else {
					$out['warnings'][] = $text . ($page === false ? '' : ' Open it in a browser to check.');
				}

				return $out;
			}
			$seen[$walk['at']] = true;
			$what              = $next;
			$language          = $this->fxLanguageOf($walk['at']);
		}
	}
}
