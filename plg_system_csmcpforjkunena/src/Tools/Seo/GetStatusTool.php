<?php
/**
 * @package     MCP for CS Kunena SEO
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Seo;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class GetStatusTool extends AbstractTool
{
	use KunenaSeoSupportTrait;

	public function getName(): string { return 'get_kunena_seo_status'; }

	public function getDescription(): string
	{
		return 'Is CS Kunena SEO working on this site? Reports whether the plugin is installed and enabled and its version, '
			. 'the Kunena and Joomla versions, the settings changed from their defaults, and anything that affects its '
			. 'output: Joomla\'s page cache (clear it after a change), and SEO extensions found (4SEO, sh404SEF), which read '
			. 'the corrected canonical. Run check_kunena_seo_page next to see a real page.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->ksRequireManage($actor);

		// Not refuseUnknownArguments(): before core 2.15 it can't read an empty
		// stdClass properties list and throws a TypeError (#74).
		if ($arguments !== []) {
			throw new \InvalidArgumentException('get_kunena_seo_status takes no arguments; got ' . implode(', ', array_keys($arguments)) . '.');
		}

		$row      = $this->ksPluginRow();
		$kunena   = $this->ksKunenaVersion();
		$warnings = [];

		if ($row === null) {
			return ToolResult::json([
				'ok'               => false,
				'plugin_installed' => false,
				'kunena_version'   => $kunena,
				'warnings'         => ['CS Kunena SEO (plg_system_cskunenaseo) is not installed.'],
			]);
		}

		if ((int) $row['enabled'] !== 1) {
			$warnings[] = 'The plugin is installed but switched off, so Kunena pages are unchanged. Turn it on with set_extension_enabled.';
		}

		if ($kunena === null) {
			$warnings[] = 'Kunena is not installed, so the plugin has nothing to do.';
		} elseif ($kunena !== '' && version_compare($kunena, '6.2', '<')) {
			$warnings[] = "Kunena $kunena is older than 6.2, which the plugin was not built for.";
		}

		$changed = [];

		foreach ($this->ksSettingsView($this->ksStoredParams(), $this->ksSchema(), false) as $name => $setting) {
			if (!$setting['is_default']) {
				$changed[$name] = $setting['value'];
			}
		}

		$extensions = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName(['element', 'folder', 'type', 'enabled']))
				->from($this->db->quoteName('#__extensions'))
				->where($this->db->quoteName('element') . ' IN (' . implode(',', array_map([$this->db, 'quote'], ['com_forseo', 'com_sh404sef', 'cache', 'pagecache'])) . ')')
		)->loadAssocList();

		$seo       = [];
		$pageCache = false;

		foreach ($extensions as $ext) {
			if ($ext['element'] === 'com_forseo' && (int) $ext['enabled'] === 1) {
				$seo[] = '4SEO: reads the corrected canonical and description at onBeforeCompileHead, after this plugin. Nothing to set.';
			} elseif ($ext['element'] === 'com_sh404sef' && (int) $ext['enabled'] === 1) {
				$seo[] = 'sh404SEF: may set its own canonical; leave "Replace an existing canonical" off unless its address is wrong.';
			} elseif ($ext['type'] === 'plugin' && $ext['folder'] === 'system' && $ext['element'] === 'cache' && (int) $ext['enabled'] === 1) {
				$pageCache = true;
			}
		}

		if (!$this->ksHasTrustedRoot()) {
			$warnings[] = 'No site address is set (the plugin\'s "Site address" or Joomla\'s $live_site), so canonical and '
				. 'structured-data addresses use the host each visitor asks for. Behind a CDN or with more than one domain, set '
				. 'site_url with set_kunena_seo_settings.';
		}

		if ($pageCache) {
			$warnings[] = 'Joomla\'s page cache is on: pages cached before a settings change keep the old head until the cache is cleared (set_kunena_seo_settings clears it).';
		}

		return ToolResult::json([
			'ok'               => $warnings === [],
			'plugin_installed' => true,
			'plugin_enabled'   => (int) $row['enabled'] === 1,
			'plugin_version'   => $this->ksVersion($row),
			'kunena_version'   => $kunena,
			'joomla_version'   => JVERSION,
			'site_root'        => $this->ksSiteRoot(),
			'changed_settings' => $changed ?: new \stdClass(),
			'page_cache'       => $pageCache,
			'seo_extensions'   => $seo,
			'warnings'         => $warnings,
		]);
	}
}
