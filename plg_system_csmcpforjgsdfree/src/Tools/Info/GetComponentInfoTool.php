<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Info;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\GsdToolBase;
use Joomla\CMS\User\User;

final class GetComponentInfoTool extends GsdToolBase
{
	public function getName(): string { return 'get_gsd_component_info'; }

	public function getDescription(): string
	{
		return 'Start here for Google Structured Data (com_gsd, by Tassos Marinos), which adds JSON-LD markup for search engines to pages: version, edition (free, Pro, or unknown when it cannot be read), its plugins and integrations, how many items there are in each state, and what the free edition leaves out.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->gsSchema([]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$rows   = $this->gsRows();
		$states = [];
		foreach ($rows as $row) {
			$key          = self::$gsStates[(int) $row['state']] ?? 'other';
			$states[$key] = ($states[$key] ?? 0) + 1;
		}
		$component = $this->gsExtensionRow('component', 'com_gsd');
		$framework = $this->gsExtensionRow('plugin', 'nrframework', 'system');
		$edition   = $this->gsEdition();

		return ToolResult::json(array_filter([
			'component'       => 'com_gsd',
			'version'         => $this->gsVersion(),
			'edition'         => $edition,
			'enabled'         => (int) $component['enabled'] === 1,
			'framework'       => ['version' => $this->gsRowVersion($framework), 'enabled' => (int) ($framework['enabled'] ?? 0) === 1],
			'plugins'         => $this->gsPlugins(),
			'integrations_on' => array_keys(array_filter($this->gsIntegrationStates())),
			'items'           => ['total' => count($rows)] + $states,
			'settings_saved'  => $this->gsConfig() !== null,
			'pro_only'        => $edition !== 'free' ? null : 'The free edition prints article markup for Joomla articles, breadcrumbs and basic site details. Other content types (product, event, recipe, FAQ and so on), other integrations, CSS selectors, custom code, address and contact details, the schema cleaner and Markdown pages need Google Structured Data Pro.',
			'pro_tools'       => $edition !== 'Pro' ? null : 'What only Google Structured Data Pro has is in the add-on MCP for Google Structured Data Pro.',
		], static fn ($v) => $v !== null));
	}

	protected function gsNeedsEnabled(): bool { return false; }
}
