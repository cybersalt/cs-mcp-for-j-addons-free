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

final class GetComponentInfoTool extends FailedloginsToolBase
{
	protected const ALWAYS = true;

	private const PLUGINS = [
		['authentication', 'failedloginattempts', 'Watches the sign-ins, writes the log and sends the notices.'],
		['system', 'failedloginattempts', 'Shuts blocked addresses out and removes old log entries.'],
		['user', 'failedloginattempts', 'Logs sign-ins that worked, and sign-outs.'],
		['installer', 'failedloginattempts', 'Adds the licence key when updates are downloaded.'],
		['system', 'web357framework', 'Shared by all Web357 extensions; holds the licence key.'],
	];

	public function getName(): string { return 'get_failedlogins_component_info'; }

	public function getDescription(): string
	{
		return 'What Failed Login Attempts (Web357) is on this site: installed or not, version, free or Pro edition, its plugins, whether a licence key is set (never the key itself), how much is logged and blocked, and what this account may do. Use it first.';
	}

	public function getInputSchema(): array { return $this->flSchema([]); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row = $this->flComponent();
		if ($row === null) {
			return ToolResult::json(['installed' => false, 'note' => 'Failed Login Attempts (com_failedloginattempts, by Web357) is not installed on this site.']);
		}
		$plugins = [];
		foreach (self::PLUGINS as [$folder, $element, $what]) {
			$plugin    = $this->flExtension('plugin', $element, $folder);
			$plugins[] = ['plugin' => $folder . '/' . $element, 'status' => $plugin === null ? 'missing' : ((int) $plugin['enabled'] === 1 ? 'on' : 'off'), 'purpose' => $what];
		}
		$framework = json_decode((string) ($this->flExtension('plugin', 'web357framework', 'system')['params'] ?? ''), true);
		$edition   = $this->flVariant();
		$info      = [
			'installed'       => true,
			'enabled'         => (int) $row['enabled'] === 1,
			'version'         => $this->flVersion(),
			'edition'         => $edition === 'unknown' ? 'could not be read from the component\'s manifest file' : $edition,
			'plugins'         => $plugins,
			'licence_key_set' => is_array($framework) && is_string($framework['apikey'] ?? null) && trim($framework['apikey']) !== '',
			'mail_sending'    => (bool) Factory::getApplication()->get('mailonline', 1) ? 'on' : 'off for the whole site, so no email notices go out',
		];
		try {
			$this->flRequireTables();
			$info['stored'] = [
				'log_entries'       => $this->flCount(self::LOG),
				'blocked_addresses' => ['in_force' => $this->flCount(self::IPS, [$this->flActiveSql()]), 'in_all' => $this->flCount(self::IPS)],
				'locked_accounts'   => ['in_force' => $this->flCount(self::USERS, [$this->flActiveSql()]), 'in_all' => $this->flCount(self::USERS)],
			];
		} catch (McpException $e) {
			$info['problem'] = $e->getMessage();
		}
		foreach (['core.manage', 'core.admin', 'core.create', 'core.edit', 'core.delete', 'core.block'] as $action) {
			$info['this_account_may'][$action] = $this->flMay($action);
		}
		$info['screen'] = 'Components → Failed Login Attempts (administrator/index.php?option=com_failedloginattempts)';

		return ToolResult::json($info);
	}
}
