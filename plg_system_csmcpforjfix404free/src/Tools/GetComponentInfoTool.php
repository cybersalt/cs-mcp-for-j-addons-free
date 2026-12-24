<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;

final class GetComponentInfoTool extends Fix404ToolBase
{
	protected const ALWAYS = true;

	private const PLUGINS = [
		['system', 'fix404errorlinks', 'Runs the redirects and logs missing pages. Nothing works without it.'],
		['ajax', 'fix404errorlinks', 'The component\'s own screen needs it.'],
		['installer', 'fix404errorlinks', 'Adds the licence key when updates are downloaded.'],
		['system', 'web357framework', 'Shared by all Web357 extensions; holds the licence key.'],
	];

	public function getName(): string { return 'get_fix404_component_info'; }

	public function getDescription(): string
	{
		return 'What Fix 404 Error Links (Web357) is on this site: installed or not, version, free or Pro edition, its plugins, whether a licence key is set (never the key itself), how much is stored, and what this account may do. Use it first.';
	}

	public function getInputSchema(): array { return $this->fxSchema([]); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row = $this->fxComponent();
		if ($row === null) {
			return ToolResult::json(['installed' => false, 'note' => 'Fix 404 Error Links (com_fix404errorlinks, by Web357) is not installed on this site.']);
		}
		$plugins = [];
		foreach (self::PLUGINS as [$folder, $element, $what]) {
			$plugin    = $this->fxExtension('plugin', $element, $folder);
			$plugins[] = ['plugin' => $folder . '/' . $element, 'status' => $plugin === null ? 'missing' : ((int) $plugin['enabled'] === 1 ? 'on' : 'off'), 'purpose' => $what];
		}
		$framework = json_decode((string) ($this->fxExtension('plugin', 'web357framework', 'system')['params'] ?? ''), true);
		$info      = [
			'installed'       => true,
			'enabled'         => (int) $row['enabled'] === 1,
			'version'         => (string) ((json_decode((string) $row['manifest_cache'], true) ?: [])['version'] ?? 'unknown'),
			'edition'         => $this->fxVariant(),
			'plugins'         => $plugins,
			'licence_key_set' => is_array($framework) && is_string($framework['apikey'] ?? null) && trim($framework['apikey']) !== '',
			'mail_sending'    => (bool) Factory::getApplication()->get('mailonline', 1) ? 'on' : 'off for the whole site, so no email notices go out',
		];
		try {
			$this->fxRequireTables();
			$info['stored'] = [
				'log_entries'           => $this->fxCount('#__fix404errorlinks_error404logs'),
				'redirects'             => $this->fxCount('#__fix404errorlinks_redirects'),
				'published_redirects'   => $this->fxCount('#__fix404errorlinks_redirects', $this->db->quoteName('state') . ' = 1'),
			];
		} catch (\Throwable $e) {
			$info['problem'] = 'The database tables of Fix 404 Error Links are missing. Reinstall the extension to create them again.';
		}
		foreach (['core.manage', 'core.create', 'core.edit', 'core.edit.state', 'core.delete'] as $action) {
			$info['this_account_may'][$action] = $this->fxMay($action);
		}
		if ($info['edition'] === 'unknown') {
			$info['edition_note'] = 'The edition could not be read from the manifest of the component. Installing Fix 404 Error Links again restores that file.';
		}
		$info['screen'] = 'Components → Fix 404 Error Links (administrator/index.php?option=com_fix404errorlinks)';
		$info['note']   = 'Redirects made here are separate from Joomla\'s own Redirects component, which has its own tools (list_redirects and others).';

		return ToolResult::json($info);
	}
}
