<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Integrations;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\GsdToolBase;
use Joomla\CMS\User\User;

final class ListIntegrationsTool extends GsdToolBase
{
	public function getName(): string { return 'list_gsd_integrations'; }

	public function getDescription(): string
	{
		return 'Lists the integrations of Google Structured Data (Joomla Content; with Pro also menu items, shops, event and directory extensions): which are on, whether the extension each one is for is on this site, its views and rules, and its settings. takes_out_own_markup says that Google Structured Data takes out the structured data that extension prints itself. Settings need the Edit permission on Plugins.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->gsSchema(['all' => ['type' => 'boolean', 'description' => 'true also lists integrations for extensions this site does not have. Default false.']]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$all  = $this->gsBool($arguments['all'] ?? false, 'all');
		$free = $this->gsEdition() === 'free';
		$out  = [];
		$hide = 0;
		$read = $actor->authorise('core.manage', 'com_plugins') && $actor->authorise('core.edit', 'com_plugins');
		foreach ($this->gsIntegrationStates() as $name => $on) {
			$there = $this->gsComponentThere($name);
			if (!$all && !$there && !$on) {
				$hide++;
				continue;
			}
			$line = ['integration' => $name, 'on' => $on, 'extension_installed' => $there] + ($free && $name !== 'content' ? ['needs' => 'Google Structured Data Pro'] : []);
			if ($on && $there && (!$free || $name === 'content')) {
				try {
					$views = $this->gsViews($name);
				} catch (\Throwable) {
					$views = [];
				}
				foreach (array_keys($views) as $view) {
					$line['views'][$view] = ['rules' => array_map(static fn ($d) => $d['label'], $this->gsRuleDefs($name, (string) $view))];
				}
			}
			$settings = $read ? $this->gsIntegrationSettings($name) : [];
			if ($settings !== []) {
				$line['settings'] = $settings;
				if ($on && $this->gsTakesOut($settings) !== []) {
					$line['takes_out_own_markup'] = true;
				}
			}
			$out[] = $line;
		}

		return ToolResult::json(['integrations' => $out] + ($read ? [] : ['settings' => 'Left out: this account does not have the Edit permission on Plugins.']) + ($hide > 0 ? ['not_listed' => "$hide more, for extensions this site does not have; send all true to see them."] : []));
	}
}
