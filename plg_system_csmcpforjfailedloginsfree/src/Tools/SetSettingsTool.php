<?php
/**
 * @package     MCP for Failed Login Attempts
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\User\User;

final class SetSettingsTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.admin'];

	/** Switching these off means less is watched or kept. */
	private const LOSSES = [
		'log_administrator' => 'Sign-ins in the administrator would no longer be watched: not logged, no notices, not counted for automatic lockout.',
		'log_site'          => 'Sign-ins on the site would no longer be watched: not logged, no notices, not counted for automatic lockout.',
		'log_successful'    => 'Sign-ins that work would no longer be logged, so a break-in with the right password leaves no entry.',
		'log_sign_out'      => 'Sign-outs would no longer be logged.',
		'save_to_database'  => 'Nothing would be logged in the database any more, and automatic lockout (Pro) would stop, because it counts log entries.',
		'record_ip_address' => 'IP addresses would no longer be logged, and automatic lockout (Pro) of addresses would stop.',
		'record_name'       => 'The name of the account would no longer be logged.',
		'record_username'   => 'User names would no longer be logged, and automatic lockout (Pro) of accounts would stop.',
		'record_date'       => 'The date would no longer be logged. Automatic lockout (Pro) would stop, and entries without a date are removed at the next daily clean-up.',
		'email_notices'     => 'Nobody would get an email about sign-in attempts any more.',
	];

	public function getName(): string { return 'set_failedlogins_settings'; }

	public function getDescription(): string
	{
		return 'Change the options of Failed Login Attempts: which sign-ins are watched, what is logged, email notices and their address, and removal of old entries. What you leave out stays. Logging or notifying less, another email address, removing entries sooner, and anything that makes automatic lockout (Pro) stricter need confirm: true. Logging of typed passwords can be switched off here, never on. Needs the component\'s Configure permission.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema(array_map(static fn ($option) => ['type' => 'boolean', 'description' => $option[1]], self::SWITCHES) + [
			'delete_after_days'      => ['type' => 'integer', 'minimum' => 1, 'maximum' => 3650, 'description' => 'Entries older than this many days are old.'],
			'email_address'          => ['type' => 'string', 'maxLength' => 254, 'description' => 'The one address that gets the notices. Empty: the site\'s own address.'],
			'record_typed_passwords' => ['type' => 'boolean', 'enum' => [false], 'description' => 'false to stop logging the passwords people type. They cannot be switched on here.'],
			'confirm'                => ['type' => 'boolean', 'description' => 'true after the answer said what would change.'],
		]);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$stored = $this->flStored();
		$change = [];
		$ask    = [];
		foreach (self::SWITCHES as $name => [$key]) {
			$value = $this->flBool($arguments, $name);
			if ($value === null) {
				continue;
			}
			$change[$key] = $value;
			if (!$value && isset(self::LOSSES[$name]) && $this->flValue($stored, $key)) {
				$ask[] = self::LOSSES[$name];
			}
		}
		if (($days = $this->flInt($arguments, 'delete_after_days', 1, 3650)) !== null) {
			$change['log_retention_days'] = $days;
		}
		if (($passwords = $this->flBool($arguments, 'record_typed_passwords')) !== null) {
			if ($passwords) {
				throw $this->flBad('This tool does not switch on the logging of typed passwords: they would be stored and emailed as plain text.');
			}
			$change['password'] = false;
		}
		if (($address = $this->flText($arguments, 'email_address', 254)) !== null) {
			$address = trim($address);
			if ($address !== '' && (preg_match('/[\s,;<>]/', $address) || !MailHelper::isEmailAddress($address))) {
				throw $this->flBad('email_address must be one email address, or empty for the site\'s own address.');
			}
			if ($address !== trim((string) $this->flValue($stored, 'email_address'))) {
				$ask[] = 'The notices, with IP addresses and user names, would go to ' . ($address === '' ? 'the site\'s own address (Global Configuration)' : $address) . ' and no longer to the present address.';
			}
			$change['email_address'] = $address;
		}
		if ($change === []) {
			throw $this->flBad('Give at least one option to change.');
		}
		$get    = fn (string $key) => $change[$key] ?? $this->flValue($stored, $key);
		$mailed = $get('notify_me_by_email') && (!$this->flValue($stored, 'notify_me_by_email') || isset($change['email_address']));
		if ($mailed && $get('password')) {
			throw $this->flBad('Logging of typed passwords is on, so the notices would contain them. Send record_typed_passwords: false along with this.');
		}
		$names   = array_combine(array_column(self::SWITCHES, 0), array_keys(self::SWITCHES)) + ['log_retention_days' => 'delete_after_days', 'email_address' => 'email_address', 'password' => 'record_typed_passwords'];
		$changed = array_map(static fn ($key) => $names[$key], $this->flSaveOptions($arguments, $change, $ask));
		$left = isset($change['password']) ? $this->flCount(self::LOG, $this->flPasswordSql()) : 0;

		return ToolResult::json(['ok' => true, 'changed' => $changed] + $this->flSettingsView()
			+ ($left > 0 ? ['warning' => $left . ' log entries still hold a password somebody typed. erase_failedlogins_stored_passwords removes them.'] : []));
	}
}
