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
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;

final class CheckHealthTool extends Fix404ToolBase
{
	/** For looking at the redirects one by one. */
	private const SECONDS = 15;

	private const SHOWN = 20;

	private array $found = [];

	public function getName(): string { return 'check_fix404_health'; }

	public function getDescription(): string
	{
		return 'Look for problems with Fix 404 Error Links: plugins that are off, other redirect extensions that get in the way, redirects with an invalid regular expression, loops, duplicates, targets that do not exist, redirects that take live pages, and options that act differently from what the options screen shows. not_checked says what was left out on a very large site. Changes nothing.';
	}

	public function getInputSchema(): array { return $this->fxSchema([]); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->found = [];
		$this->extensions();
		$count = $this->redirects();
		try {
			$this->options();
		} catch (McpException $e) {
			$this->add('error', 'options', $e->getMessage());
		}
		usort($this->found, static fn ($a, $b) => ($a['level'] === 'error' ? 0 : 1) <=> ($b['level'] === 'error' ? 0 : 1));

		return $this->fxAnswer([
			'ok'                => $this->found === [],
			'problems'          => $this->found,
			'checked_redirects' => $count,
		] + ($this->found === [] ? ['note' => 'No problems found' . ($this->fxLimited() !== [] ? ' in what was checked.' : '.')] : []));
	}

	private function add(string $level, string $check, string $message, array $redirects = []): void
	{
		$item = ['level' => $level, 'check' => $check, 'message' => $message];
		if ($redirects !== []) {
			$item['redirects'] = array_slice($redirects, 0, self::SHOWN);
			if (count($redirects) > self::SHOWN) {
				$item['more'] = count($redirects) - self::SHOWN;
			}
		}
		$this->found[] = $item;
	}

	private function extensions(): void
	{
		if (!$this->fxPluginOn('system', 'fix404errorlinks')) {
			$this->add('error', 'system_plugin', 'The plugin System - Fix 404 Error Links is off or missing: no redirect works and no missing page is logged.');
		}
		if (!$this->fxPluginOn('system', 'web357framework')) {
			$this->add('error', 'framework_plugin', 'The plugin System - Web357 Framework is off or missing. Web357 extensions need it.');
		}
		if (!$this->fxPluginOn('ajax', 'fix404errorlinks')) {
			$this->add('error', 'ajax_plugin', 'The plugin Ajax - Fix 404 Error Links is off or missing, so the component\'s own screen cannot load or save.');
		}
		if ($this->fxPluginOn('system', 'redirect')) {
			$this->add('warning', 'core_redirect_plugin', 'Joomla\'s own plugin System - Redirect is on too. Two extensions then handle missing pages. Web357 advises to switch that plugin off.');
		}
		$sh404 = $this->fxExtension('plugin', 'sh404sef', 'system');
		if ($sh404 !== null && (int) $sh404['enabled'] === 1) {
			$this->add('warning', 'sh404sef', 'The plugin of sh404SEF is on. It can answer missing pages before Fix 404 Error Links sees them; check its option for not-found pages.');
		}
		if ((int) ($this->fxExtension('component', 'com_virtuemart')['enabled'] ?? 0) === 1) {
			try {
				$config = (string) $this->db->setQuery($this->fxQuery()->select($this->db->quoteName('config'))->from($this->db->quoteName('#__virtuemart_configs')), 0, 1)->loadResult();
				if (in_array('handle_404="1"', explode('|', $config), true)) {
					$this->add('warning', 'virtuemart', 'VirtueMart\'s option to handle 404 errors is on, so missing shop pages do not reach Fix 404 Error Links.');
				}
			} catch (\Throwable) {
			}
		}
		$ajax = $this->fxVariant(JPATH_PLUGINS . '/ajax/fix404errorlinks/fix404errorlinks.xml');
		$main = $this->fxVariant();
		if ($main === 'unknown') {
			$this->add('warning', 'edition', 'The edition, free or Pro, could not be read from the manifest of the component. Install the package again to restore that file.');
		}
		if ($ajax !== 'unknown' && $main !== 'unknown' && $ajax !== $main) {
			$this->add('warning', 'edition', 'The component is the ' . $main . ' edition and its ajax plugin the ' . $ajax . ' edition. Install the package of the right edition again.');
		}
	}

	private function redirects(): int
	{
		$rules  = $this->fxRules();
		$free   = $this->fxVariant() === 'free';
		$lists  = array_fill_keys(['regex', 'type', 'menu', 'folder', 'language', 'twin', 'loop', 'long', 'live', 'pro', 'open'], []);
		$seen   = [];
		$checks = 0;
		$cut    = false;
		$stop   = microtime(true) + self::SECONDS;
		$takes  = $this->fxTaken([], $rules);
		foreach ($rules as $id => $rule) {
			$on  = (int) $rule['state'] === 1;
			$key = $rule['match_type'] . "\0" . (int) $rule['regex'] . "\0" . $rule['_source'];
			if (isset($seen[$key])) {
				$lists['twin'][] = $id;
			}
			$seen[$key] = true;
			if ($free && $this->fxProParts($rule) !== []) {
				$lists['pro'][] = $id;
			}
			if ($rule['_pattern'] !== null && @preg_match($rule['_pattern'], 'a') === false) {
				$lists['regex'][] = $id;
				continue;
			}
			if (!in_array($rule['match_type'], self::MATCH_TYPES, true) || !in_array($rule['action_type'], self::ACTIONS, true)) {
				$lists['type'][] = $id;
			}
			if ($rule['action_type'] === 'redirect_to_menu_item' && $this->fxMenuItem((int) $rule['target_url']) === null) {
				$lists['menu'][] = $id;
				continue;
			}
			if ($rule['action_type'] === 'redirect_to_menu_item' && $this->fxFolder() !== '') {
				$lists['folder'][] = $id;
			} elseif ($rule['action_type'] === 'redirect_to_menu_item' && $this->fxLanguageWarning((int) $rule['target_url'], $this->fxVisitorLanguages($rule)) !== []) {
				$lists['language'][] = $id;
			}
			if (!$on) {
				continue;
			}
			// Trying one redirect goes through all others: quick on normal sites, not always with thousands.
			if ($cut || microtime(true) > $stop) {
				$cut = true;
				continue;
			}
			$checks++;
			$review = $this->fxReview($rule, $rules);
			if ($review['loop'] !== null) {
				$lists[$review['long'] ? 'long' : 'loop'][] = $id;
			}
			if (isset($takes[$id])) {
				$lists['live'][] = $id;
			}
			if ($review['open']) {
				$lists['open'][] = $id;
			}
		}
		foreach ([
			'regex' => ['error', 'invalid_regex', 'These redirects have an invalid regular expression. The site tries it on every page and never matches.'],
			'loop'  => ['error', 'loop', 'These redirects send visitors round in circles.'],
			'long'  => ['error', 'long_chain', 'These redirects are the start of more than 20 redirects in a row. Browsers give up then. Send them to the last address at once.'],
			'menu'  => ['error', 'menu_item', 'The menu item these redirects go to does not exist or is not published at the moment.'],
			'folder' => ['error', 'menu_item_in_folder', 'This site runs in a folder, and there redirects to a menu item lead to a page that does not exist. Use the address as the target instead.'],
			'language' => ['warning', 'menu_item_language', 'These redirects go to a menu item in one language, but they also take addresses in another language. From there they lead to a page that does not exist. Use the address as the target instead.'],
			'live'  => ['warning', 'live_pages', 'These redirects also take the home page or pages in a menu. See test_fix404_address.'],
			'open'  => ['warning', 'open_target', 'With these find_and_replace redirects anyone can make a link on this site that leads to another site.'],
			'twin'  => ['warning', 'duplicate', 'These redirects have the same source as an earlier one, so they never run (or, with the same order number, one of them does not).'],
			'type'  => ['warning', 'unknown_type', 'These redirects have a match type or action Fix 404 Error Links does not know.'],
			'pro'   => ['warning', 'pro_values', 'These redirects use Pro features on the free edition. They work, but the free edition\'s form cannot show or save them properly.'],
		] as $key => [$level, $check, $message]) {
			if ($lists[$key] !== []) {
				$this->add($level, $check, $message, $lists[$key]);
			}
		}
		if ($cut) {
			$this->add('warning', 'many_redirects', 'This took too long, so only the first ' . $checks . ' published redirects were checked for loops, live pages and open targets.');
		}

		return count($rules);
	}

	private function options(): void
	{
		$stored = $this->fxStored();
		$differ = array_diff_key(['enable_bot_logging' => 0, 'email_notifications_from_bots' => 0, 'danger_strings_redirection' => 0], $stored);
		if ($differ !== []) {
			$this->add('warning', 'options_never_saved', 'These options were never saved: ' . implode(', ', array_keys($differ)) . '. The options screen shows them as on, but the site treats them as off until they are saved.');
		}
		foreach (['all' => 'redirect_all_404errors_in_one_page', 'danger' => 'danger_strings_redirection'] as $what => $switch) {
			if ($this->fxValue($stored, $switch)) {
				$check = $this->fxDestinationCheck($stored, $what, $this->fxRules());
				if ($check['loop'] !== null) {
					$this->add('error', $switch, $check['loop']);
				}
				foreach ($check['warnings'] as $warning) {
					$this->add('warning', $switch, $warning);
				}
			}
		}
		$mails = array_filter(['email_notifications_from_guests', 'email_notifications_from_bots', 'email_notifications_from_danger_strings'], fn ($k) => $this->fxValue($stored, $k));
		if ($mails !== [] && !(bool) Factory::getApplication()->get('mailonline', 1)) {
			$this->add('warning', 'mail_off', 'Email notices are on, but Joomla\'s mail sending is off in Global Configuration, so none go out.');
		}
	}
}
