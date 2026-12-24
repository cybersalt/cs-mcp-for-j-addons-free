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
use Joomla\CMS\User\User;

final class CheckAccessTool extends FailedloginsToolBase
{
	public function getName(): string { return 'check_failedlogins_access'; }

	public function getDescription(): string
	{
		return 'Find out why somebody cannot get in: whether an IP address or a user account is blocked by Failed Login Attempts, by which entries, until when, and how it failed lately. Give ip_address, username, or both. Without the permission to manage users in Joomla, this tool leaves out whether an account with that name exists, its id, and why its sign-ins failed; the log still shows results to every account that may read it. Changes nothing.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema([
			'ip_address' => ['type' => 'string', 'maxLength' => 45, 'description' => 'One IPv4 or IPv6 address.'],
			'username'   => ['type' => 'string', 'maxLength' => 150, 'description' => 'The user name of the account, in full.'],
		]);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$db      = $this->db;
		$address = $this->flText($arguments, 'ip_address', 45);
		$name    = $this->flText($arguments, 'username', 150);
		if ($address === null && $name === null) {
			throw $this->flBad('Give ip_address, username, or both.');
		}
		$recent = function (string $column, string $value, bool $why = true) use ($db): array {
			$is   = $db->quoteName($column) . ' = ' . $db->quote($value);
			$last = $this->flLogView($this->flLogRows($why ? [$is] : [$is, $this->flFailedSql()], 5, 0), false);

			return [
				'failed_in_7_days' => $this->flCount(self::LOG, [$is, $this->flFailedSql(), $db->quoteName('datetime') . ' >= ' . $db->quote($this->flCutoff(7))]),
				'last_attempts'    => $why ? $last : array_map(static fn ($entry) => ['result' => 'failed'] + $entry, $last),
			];
		};
		$out = [];
		if ($address !== null) {
			$address = $this->flParseAddress($address);
			if (str_contains($address, '*')) {
				throw $this->flBad('ip_address must be one address here, without *.');
			}
			$blocks            = $this->flBlocksOn($address);
			$out['ip_address'] = [
				'ip_address' => $address,
				'blocked'    => $blocks !== [],
				'by'         => array_map(fn ($row) => $this->flBlockView($row, true), $blocks),
			] + $recent('ip_address', $address);
			if ($blocks !== []) {
				$out['ip_address']['effect'] = $this->flPluginOn('system', 'failedloginattempts')
					? 'The whole site answers with an error page from this address. In the administrator only the address with the secret key opens the login page.'
					: 'The plugin System - Failed Login Attempts is off, so the site does not act on this block.';
			}
		}
		if ($name !== null) {
			// Without rights on Users the answer must not tell whether the name exists.
			$told  = $this->flMay('core.manage', 'com_users');
			$user  = $db->setQuery($this->flQuery()->select($db->quoteName(['id', 'block']))->from($db->quoteName('#__users'))->where($db->quoteName('username') . ' = ' . $db->quote($name)))->loadAssoc() ?: null;
			$locks = $user === null ? [] : ($db->setQuery($this->flQuery()->select('*')->from($db->quoteName(self::USERS))->where([$db->quoteName('user_id') . ' = ' . (int) $user['id'], $this->flActiveSql()]))->loadAssocList() ?: []);
			$out['account'] = ($told ? ['exists' => $user !== null] + ($user !== null ? ['user_id' => (int) $user['id'], 'blocked_in_joomla' => (int) $user['block'] === 1] : []) : [])
				+ ['locked' => $locks !== [], 'by' => array_map(fn ($row) => $this->flBlockView($row, false), $locks)] + $recent('username', $name, $told);
			if (!$told) {
				$out['account']['not_told'] = 'Whether an account with this name exists, and why its sign-ins failed: this tool leaves that out without the permission to manage users in Joomla.';
			}
			if ($locks !== [] && ($note = $this->flLockNote()) !== null) {
				$out['account']['effect'] = $note;
			}
		}

		return ToolResult::json($out + ['note' => 'Block times are UTC; log times are in the site\'s time zone.']);
	}
}
