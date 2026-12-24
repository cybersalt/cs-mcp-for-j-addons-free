<?php
/**
 * @package     MCP for Failed Login Attempts
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

/**
 * The options of Failed Login Attempts: one JSON text in the component's row in #__extensions.
 *
 * RUNS_AS is what the site does while an option was never saved.
 */
trait FailedloginsSettingsTrait
{
	protected const RUNS_AS = [
		'enabled_for_backend'       => true,
		'enabled_for_frontend'      => true,
		'successful_login_attempts' => true,
		'logout_attempts'           => false,
		'notify_me_by_email'        => true,
		'email_address'             => '',
		'save_logs_to_db'           => true,
		'log_retention_enabled'     => true,
		'log_retention_days'        => 180,
		'ip_address'                => true,
		'name'                      => true,
		'username'                  => true,
		'password'                  => false,
		'datetime'                  => true,
		'country'                   => false,
		'browser'                   => false,
		'operating_system'          => false,
		'block_message'             => '',
		'admin_secret_key'          => 'fla',
		'enable_firewall'           => true,
		'lockout_method'            => 'ip',
		'lockout_threshold'         => 3,
		'tracking_window_minutes'   => 60,
		'lockout_duration_minutes'  => 60,
	];

	/** On/off options of the free edition: argument => [stored option, what it does]. */
	protected const SWITCHES = [
		'log_administrator'      => ['enabled_for_backend', 'Watch sign-ins in the administrator.'],
		'log_site'               => ['enabled_for_frontend', 'Watch sign-ins on the site.'],
		'log_successful'         => ['successful_login_attempts', 'Log sign-ins that worked too.'],
		'log_sign_out'           => ['logout_attempts', 'Log sign-outs too.'],
		'save_to_database'       => ['save_logs_to_db', 'Keep the log in the database.'],
		'record_ip_address'      => ['ip_address', 'Log the IP address.'],
		'record_name'            => ['name', 'Log the name of the account.'],
		'record_username'        => ['username', 'Log the user name that was typed.'],
		'record_date'            => ['datetime', 'Log the date and time.'],
		'email_notices'          => ['notify_me_by_email', 'Email a notice about each attempt that is watched.'],
		'delete_old_entries'     => ['log_retention_enabled', 'Remove old log entries once a day.'],
	];

	/** What is saved now. Refuses text that is not a JSON object. */
	protected function flStored(bool $lock = false): array
	{
		$db     = $this->db;
		$sql    = 'SELECT ' . $db->quoteName('params') . ' FROM ' . $db->quoteName('#__extensions') . ' WHERE ' . $db->quoteName('extension_id') . ' = ' . (int) $this->flComponent()['extension_id'];
		$text   = trim((string) $db->setQuery($sql . ($lock ? ' FOR UPDATE' : ''))->loadResult());
		$stored = $text === '' ? [] : json_decode($text, true);
		if (!is_array($stored)) {
			throw $this->flBad('The saved options of Failed Login Attempts are damaged (not valid JSON). Open its options in the Joomla administrator and save them once.');
		}

		return $stored;
	}

	/** The value the site works with: the saved one, or what it does without one. */
	protected function flValue(array $stored, string $key): mixed
	{
		$default = self::RUNS_AS[$key];
		$value   = $stored[$key] ?? null;
		if ($value === null || $value === '' || !is_scalar($value)) {
			return $default;
		}
		if (is_bool($default)) {
			return (int) $value === 1;
		}

		return is_int($default) ? (int) $value : (string) $value;
	}

	/** @return string[] of these options, the ones that were never saved */
	protected function flNeverSaved(array $stored, array $keys): array
	{
		return array_values(array_filter($keys, static fn ($key) => !array_key_exists($key, $stored)));
	}

	/**
	 * Change these options and leave all others as they are. Reads them back.
	 */
	protected function flWriteSettings(array $changes): void
	{
		$db = $this->db;
		// The options screen stores everything as text.
		$changes = array_map(static fn ($v) => is_bool($v) ? ($v ? '1' : '0') : (string) $v, $changes);
		$this->flAtomic(function () use ($db, $changes): void {
			$text = (string) json_encode(array_replace($this->flStored(true), $changes), JSON_THROW_ON_ERROR);
			if (strlen($text) > 65535) {
				throw $this->flBad('With this change the options of Failed Login Attempts no longer fit in their database column.');
			}
			$db->setQuery($this->flQuery()->update($db->quoteName('#__extensions'))->set($db->quoteName('params') . ' = ' . $db->quote($text))
				->where($db->quoteName('extension_id') . ' = ' . (int) $this->flComponent()['extension_id']))->execute();
			$now = $this->flStored();
			foreach ($changes as $key => $value) {
				if (($now[$key] ?? null) !== $value) {
					throw new \RuntimeException('the database did not keep ' . $key . ' as sent. Nothing was changed.');
				}
			}
		});
		$this->flCleanCache();
	}

	/** Where the notices go. The address itself only when asked for. */
	protected function flNoticesView(array $stored, bool $personal): array
	{
		$own = trim((string) $this->flValue($stored, 'email_address'));
		$to  = $own !== '' ? $own : (string) Factory::getApplication()->get('mailfrom', '');

		return ['on' => $this->flValue($stored, 'notify_me_by_email'), 'go_to' => $own !== '' ? 'an address set in the options' : 'the site\'s own address (Global Configuration)']
			+ ($personal ? ['address' => $to] : []);
	}

	/** The free edition's options as they apply. */
	protected function flSettingsView(bool $personal = false): array
	{
		$stored = $this->flStored();
		$out    = [];
		foreach (self::SWITCHES as $name => [$key]) {
			$out[$name] = $this->flValue($stored, $key);
		}
		$message = (string) $this->flValue($stored, 'block_message');

		return [
			'options'                => $out + ['delete_after_days' => $this->flValue($stored, 'log_retention_days')],
			'record_typed_passwords' => $this->flValue($stored, 'password'),
			'email_notices'          => $this->flNoticesView($stored, $personal),
			'block_page'             => ['message' => $message === '' ? 'the built-in message' : $message],
			'never_saved'            => $this->flNeverSaved($stored, array_merge(array_column(self::SWITCHES, 0), ['log_retention_days', 'email_address', 'block_message'])),
		];
	}

	/** What automatic lockout needs from the log and does not get, for this method. */
	protected function flLockoutGaps(array $stored): array
	{
		$gaps = [];
		$on   = fn (string $key): bool => $this->flValue($stored, $key);
		$way  = $this->flValue($stored, 'lockout_method');
		if (!$on('save_logs_to_db')) {
			$gaps[] = 'the log is not kept in the database';
		}
		if (!$on('datetime')) {
			$gaps[] = 'the date is not logged';
		}
		if (!$on('ip_address') && in_array($way, ['ip', 'both'], true)) {
			$gaps[] = 'the IP address is not logged';
		}
		if (!$on('username') && in_array($way, ['user', 'both'], true)) {
			$gaps[] = 'the user name is not logged';
		}
		if (!$on('enabled_for_backend')) {
			$gaps[] = 'sign-ins in the administrator are not watched';
		}
		if (!$on('enabled_for_frontend')) {
			$gaps[] = 'sign-ins on the site are not watched';
		}

		return $gaps;
	}
}
