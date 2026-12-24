<?php
/**
 * @package     MCP for JLogs
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class GetComponentInfoTool extends JlogsToolBase
{
	protected const ALWAYS = true;

	private const PLUGINS = [
		['system', 'web357framework', 'Shared by all Web357 extensions; holds the licence key. JLogs\' own screen does not open without it.'],
		['installer', 'jlogs', 'Adds the licence key when updates are downloaded.'],
	];

	public function getName(): string { return 'get_jlogs_component_info'; }

	public function getDescription(): string
	{
		return 'What JLogs (Web357) is on this site: installed or not, version, free or Pro edition, its plugins, whether a licence key is set (never the key itself), the log folder with the number and size of the files, and what this account may do. Use it first.';
	}

	public function getInputSchema(): array { return $this->jlSchema([]); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row = $this->jlComponent();
		if ($row === null) {
			return ToolResult::json(['installed' => false, 'note' => 'JLogs (com_jlogs, by Web357) is not installed on this site.']);
		}
		$plugins = [];
		foreach (self::PLUGINS as [$folder, $element, $what]) {
			$plugin    = $this->jlExtension('plugin', $element, $folder);
			$plugins[] = ['plugin' => $folder . '/' . $element, 'status' => $plugin === null ? 'missing' : ((int) $plugin['enabled'] === 1 ? 'on' : 'off'), 'purpose' => $what];
		}
		$framework = json_decode((string) ($this->jlExtension('plugin', 'web357framework', 'system')['params'] ?? ''), true);
		$info      = [
			'installed'       => true,
			'enabled'         => (int) $row['enabled'] === 1,
			'version'         => (string) ((json_decode((string) $row['manifest_cache'], true) ?: [])['version'] ?? 'unknown'),
			'edition'         => $this->jlVariant(),
			'plugins'         => $plugins,
			'licence_key_set' => is_array($framework) && is_string($framework['apikey'] ?? null) && trim($framework['apikey']) !== '',
		];
		if ($info['edition'] === 'unknown') {
			$info['edition_note'] = 'The edition could not be read from the manifest of the component. Installing JLogs again restores that file.';
		}
		try {
			$files       = $this->jlFiles();
			$size        = array_sum(array_column($files, 'bytes'));
			$info['log'] = ['folder' => $this->jlFolderName($this->jlFolder()), 'files' => count($files), 'size' => $this->jlSize($size), 'bytes' => $size];
		} catch (McpException $e) {
			$info['log'] = ['problem' => $e->getMessage()];
		}
		foreach (['core.manage' => 'read', 'core.admin' => 'options', 'core.clear' => 'empty', 'core.delete' => 'delete'] as $action => $what) {
			$info['this_account_may'][$what] = $this->jlMay($action) && ($what === 'read' || $this->jlMay('core.admin'));
		}
		$info['screen'] = 'Components → JLogs (administrator/index.php?option=com_jlogs)';
		$info['note']   = 'Emptying and deleting log files and the date format are features of the Pro edition, with their tools in the add-on MCP for JLogs Pro.';

		return $this->jlAnswer($info);
	}
}
