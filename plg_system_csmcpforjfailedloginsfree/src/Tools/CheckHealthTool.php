<?php
/**
 * @package     MCP for Failed Login Attempts
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;

final class CheckHealthTool extends FailedloginsToolBase
{
	private const MAX_IDS = 20;

	private array $found = [];
	private array $notes = [];

	public function getName(): string { return 'check_failedlogins_health'; }

	public function getDescription(): string
	{
		return 'Look for problems and risks in Failed Login Attempts: typed passwords in the log or in notices, plugins that are off or in the wrong order, blocks that shut out the server, this connection, or people who sign in, blocks that can never work, automatic lockout that cannot count, and notices that do not go out. Names blocks by id only. The options are only checked for accounts with the component\'s Configure permission; without it ok is null, never true. Changes nothing.';
	}

	public function getInputSchema(): array { return $this->flSchema([]); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->found = [];
		$this->notes = [];
		$all         = $this->flMay('core.admin');
		$this->extensions();
		$this->proxy();
		$held = $this->flCount(self::LOG, $this->flPasswordSql());
		if ($all) {
			try {
				$this->options($this->flStored(), $held);
			} catch (McpException $e) {
				$this->add('error', 'options', $e->getMessage());
			}
		} else {
			$this->notes[] = 'Checked: the plugins and their order, the edition, a proxy in front of the site, passwords in the log, and the blocks. Not checked: the options, because this account lacks the component\'s Configure permission.';
			if ($held > 0) {
				$this->add('error', 'typed_passwords', $held . ' log entries hold a password somebody typed, as plain text. erase_failedlogins_stored_passwords removes them; it needs the Delete and Configure permissions.');
			}
		}
		$count = $this->blocks();
		usort($this->found, static fn ($a, $b) => ($a['level'] === 'error' ? 0 : 1) <=> ($b['level'] === 'error' ? 0 : 1));

		// Without the options nobody can say that all is well: null, not true.
		return ToolResult::json(['ok' => $this->found !== [] ? false : ($all ? true : null), 'problems' => $this->found, 'checked_blocks' => $count]
			+ ($this->notes !== [] ? ['notes' => $this->notes] : []) + ($this->found === [] ? ['note' => $all ? 'No problems found.' : 'Only partly checked. No problems in the part that was checked.'] : []));
	}

	private function add(string $level, string $check, string $message, array $blocks = []): void
	{
		$this->found[] = ['level' => $level, 'check' => $check, 'message' => $message] + ($blocks !== [] ? ['blocks_in_all' => count($blocks), 'blocks' => array_slice($blocks, 0, self::MAX_IDS)] : []);
	}

	private function extensions(): void
	{
		if (!$this->flPluginOn('authentication', 'failedloginattempts')) {
			$this->add('error', 'authentication_plugin', 'The plugin Authentication - Failed Login Attempts is off or missing: no sign-in is watched or logged.');
		}
		if (!$this->flPluginOn('system', 'failedloginattempts')) {
			$this->add('error', 'system_plugin', 'The plugin System - Failed Login Attempts is off or missing: blocked addresses are not shut out, and old log entries stay.');
		}
		if (!$this->flPluginOn('user', 'failedloginattempts')) {
			$this->add('warning', 'user_plugin', 'The plugin User - Failed Login Attempts is off or missing: sign-ins that work and sign-outs are not logged.');
		}
		if (!$this->flPluginOn('system', 'web357framework')) {
			$this->add('error', 'framework_plugin', 'The plugin System - Web357 Framework is off or missing. Web357 extensions need it.');
		}
		$main   = $this->flVariant();
		$plugin = $this->flVariant(JPATH_PLUGINS . '/authentication/failedloginattempts/failedloginattempts.xml');
		if ($main === 'unknown') {
			$this->add('warning', 'edition', 'The edition could not be read from the component\'s manifest file. Reinstall the extension.');
		} elseif ($plugin !== 'unknown' && $plugin !== $main) {
			$this->add('warning', 'edition', 'The component is the ' . $main . ' edition and its sign-in plugin the ' . $plugin . ' edition. Install the package of the right edition again.');
		}
		$own = $this->flExtension('plugin', 'failedloginattempts', 'authentication');
		if ($own === null || (int) $own['enabled'] !== 1) {
			return;
		}
		$db    = $this->db;
		$first = $db->setQuery($this->flQuery()->select($db->quoteName('element'))->from($db->quoteName('#__extensions'))
			->where([$db->quoteName('type') . " = 'plugin'", $db->quoteName('folder') . " = 'authentication'", $db->quoteName('enabled') . ' = 1', $db->quoteName('element') . " <> 'failedloginattempts'",
				'(' . $db->quoteName('ordering') . ' < ' . (int) $own['ordering'] . ' OR (' . $db->quoteName('ordering') . ' = ' . (int) $own['ordering'] . ' AND ' . $db->quoteName('extension_id') . ' < ' . (int) $own['extension_id'] . '))'])
			->order($db->quoteName(['ordering', 'extension_id'])))->loadColumn() ?: [];
		if ($first !== []) {
			$this->add('warning', 'plugin_order', 'These sign-in plugins run before Failed Login Attempts: ' . implode(', ', $first) . '. fix_failedlogins_plugin_order puts its own plugin first, as Web357 asks for.');
		}
	}

	private function proxy(): void
	{
		$proxy = $this->flProxy();
		if ($proxy === 'known') {
			$this->add($this->flIsPro() ? 'error' : 'warning', 'proxy', $this->flProxyText($proxy) . ($this->flIsPro() ? ' So automatic lockout of addresses blocks the proxy\'s address and not the one that guesses passwords.' : '') . ' Do not block addresses from the log here.');
		} elseif ($proxy === 'hidden') {
			$this->add('error', 'proxy', $this->flProxyText($proxy));
		}
	}

	private function options(array $stored, int $held): void
	{
		$on    = fn (string $key): bool => $this->flValue($stored, $key);
		$mails = $on('notify_me_by_email');
		if ($on('password')) {
			$this->add('error', 'typed_passwords', 'Typed passwords are being logged as plain text' . ($mails ? ' and emailed in the notices' : '') . '; that includes slips by real users. ' . $held . ' entries hold one. Switch it off with set_failedlogins_settings (record_typed_passwords: false), then use erase_failedlogins_stored_passwords.');
		} elseif ($held > 0) {
			$this->add('error', 'typed_passwords', $held . ' log entries hold a password somebody typed, as plain text. The option is off now; erase_failedlogins_stored_passwords removes them.');
		}
		$app = Factory::getApplication();
		if ($mails && !(bool) $app->get('mailonline', 1)) {
			$this->add('warning', 'mail_off', 'Email notices are on, but Joomla\'s mail sending is off in Global Configuration, so none go out.');
		} elseif ($mails && trim((string) $this->flValue($stored, 'email_address')) === '' && trim((string) $app->get('mailfrom', '')) === '') {
			$this->add('warning', 'mail_address', 'Email notices are on, but there is no address for them: none in the options and none in Global Configuration.');
		}
		if (!$on('datetime') && $on('save_logs_to_db') && $on('log_retention_enabled')) {
			$this->add('warning', 'no_date', 'The date is not logged, and entries without a date count as old: the daily clean-up removes the whole log.');
		}
		if ((string) $this->flValue($stored, 'admin_secret_key') === self::RUNS_AS['admin_secret_key']) {
			if ($this->flIsPro()) {
				$this->add('warning', 'default_key', 'The secret key for the administrator is not set, so the built-in one is in use, the same on every site. Set your own with admin_secret_key in set_failedlogins_lockout_options.');
			} else {
				$this->notes[] = 'The secret key for the administrator is the built-in one. Setting your own is a feature of the Pro edition.';
			}
		}
		$locks   = $this->flCount(self::USERS, [$this->flActiveSql()]);
		$lockout = $this->flIsPro() && $on('enable_firewall');
		if ($locks > 0 || ($lockout && in_array($this->flValue($stored, 'lockout_method'), ['user', 'both'], true))) {
			if (($note = $this->flLockNote()) !== null) {
				$this->add('warning', 'account_locks', $note . ($locks > 0 ? ' Locks in force: ' . $locks . '.' : ''));
			}
		}
		if (!$this->flIsPro()) {
			return;
		}
		if (!$lockout) {
			$this->add('warning', 'lockout_off', 'Automatic lockout is off: nobody is blocked for guessing passwords. Switch it on with set_failedlogins_lockout_options.');
		} else {
			$gaps = $this->flLockoutGaps($stored);
			if ($gaps !== []) {
				$this->add('warning', 'lockout_gaps', 'Automatic lockout counts log entries, but ' . implode(', and ', $gaps) . '. It misses attempts, or never blocks anybody.');
			}
			// The window is counted from the database's clock; the entries carry the site's time.
			$ahead  = (int) round((strtotime((string) $this->db->setQuery('SELECT NOW()')->loadResult() . ' UTC') - strtotime($this->flNow(true) . ' UTC')) / 60);
			$window = (int) $this->flValue($stored, 'tracking_window_minutes');
			if ($ahead >= $window) {
				$this->add('error', 'clock', 'The database clock is ' . $ahead . ' minutes ahead of the site\'s time zone and automatic lockout looks back ' . $window . ' minutes, so it never finds an attempt and never blocks anybody. Set the same time zone for both, or a window of more than ' . $ahead . ' minutes.');
			} elseif (abs($ahead) > 5) {
				$this->add('warning', 'clock', 'The database clock is ' . abs($ahead) . ' minutes ' . ($ahead > 0 ? 'ahead of' : 'behind') . ' the site\'s time zone, so automatic lockout looks back ' . ($window - $ahead) . ' minutes instead of ' . $window . '.');
			}
		}
		if ($on('country') && !is_file(JPATH_PLUGINS . '/system/web357framework/geoip/dbip-country-lite.mmdb')) {
			$this->add('warning', 'country_data', 'Countries are being logged, but the country database of the Web357 Framework is not on this server, so they stay unknown. Check its settings in the plugin System - Web357 Framework.');
		}
	}

	private function blocks(): int
	{
		$db    = $this->db;
		$rows  = $db->setQuery($this->flQuery()->select($db->quoteName(['id', 'ip_address']))->from($db->quoteName(self::IPS))->where($this->flActiveSql())->order($db->quoteName('id')))->loadAssocList('id', 'ip_address') ?: [];
		$lists = array_fill_keys(['own', 'server', 'dead', 'people', 'private'], []);
		$used  = $rows === [] ? [] : ($db->setQuery($this->flQuery()->select('DISTINCT ' . $db->quoteName('ip_address'))->from($db->quoteName(self::LOG))->where($db->quoteName('status') . ' = ' . $db->quote(self::STATUS['signed_in'])))->loadColumn() ?: []);
		$own   = array_map('strval', array_keys($this->flProtected()));
		foreach ($rows as $id => $block) {
			$block = (string) $block;
			if (array_filter($own, fn ($a) => $this->flMatches($block, $a)) !== []) {
				$lists['own'][] = $id;
			}
			if ($this->flIsLoopback($block)) {
				$lists['server'][] = $id;
			}
			try {
				$dead = $this->flParseAddress($block) !== $block;
			} catch (McpException) {
				$dead = true;
			}
			if ($dead) {
				$lists['dead'][] = $id;
				continue;
			}
			if (array_filter($used, fn ($a) => $this->flMatches($block, (string) $a)) !== []) {
				$lists['people'][] = $id;
			}
			if (!str_contains($block, '*') && $this->flIsPrivate($block) && !$this->flIsLoopback($block)) {
				$lists['private'][] = $id;
			}
		}
		foreach ([
			'own'     => ['error', 'These blocks cover the address of this server, or the one this AI app comes from.'],
			'server'  => ['error', 'These blocks cover the server itself (loopback). Scheduled jobs can fail, and behind a local proxy everybody is shut out.'],
			'people'  => ['warning', 'People signed in successfully from addresses these blocks cover.'],
			'private' => ['warning', 'These blocks are on private or reserved addresses: often an office network or a proxy with many people behind it.'],
			'dead'    => ['warning', 'These blocks never match anybody, because the address is not written the way the server reports it. update_failedlogins_blocked_ip with the right address repairs them.'],
		] as $key => [$level, $message]) {
			if ($lists[$key] !== []) {
				$this->add($level, 'block_' . $key, $message, $lists[$key]);
			}
		}

		return count($rows);
	}
}
