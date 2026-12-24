<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Info;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class GetComponentInfoTool extends EngageboxToolBase
{
	public function getName(): string { return 'get_engagebox_component_info'; }

	public function getDescription(): string
	{
		return 'Start here for EngageBox (popups by Tassos Marinos, com_rstbox): version, edition (free, Pro, or unknown when it cannot be read), which of its plugins are on, how many popups there are in each state, and what the free edition leaves out.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$rows   = $this->ebRows();
		$states = [];
		foreach ($rows as $row) {
			$key          = self::$ebStates[(int) $row['published']] ?? 'other';
			$states[$key] = ($states[$key] ?? 0) + 1;
		}
		$component = $this->ebExtensionRow('component', 'com_rstbox');
		$pro       = $this->ebIsPro();

		return ToolResult::json(array_filter([
			'component'  => 'com_rstbox',
			'version'    => $this->ebRowVersion($component),
			'edition'    => $this->ebEdition(),
			'enabled'    => (int) $component['enabled'] === 1,
			'framework'  => ['version' => $this->ebRowVersion($this->ebExtensionRow('plugin', 'nrframework', 'system')), 'enabled' => (int) ($this->ebExtensionRow('plugin', 'nrframework', 'system')['enabled'] ?? 0) === 1],
			'plugins'    => $this->ebPlugins(),
			'popups'     => ['total' => count($rows)] + $states,
			'opens_counted' => array_sum($this->ebOpens()),
			'pro_only'   => $this->ebEdition() !== 'free' ? null : 'The free edition shows popups with your own HTML, opened by page load or by a button, on all pages or by menu item and URL. Other popup types, triggers, animations, display conditions, actions, PHP scripts, background overlays and hiding a popup for a time need EngageBox Pro.',
			'pro_tools'  => $pro ? 'What only EngageBox Pro has (popup types, triggers, behaviour, background, actions, PHP scripts, the other display conditions) is in the add-on MCP for EngageBox Pro.' : null,
		], static fn ($v) => $v !== null));
	}

	protected function ebNeedsEnabled(): bool { return false; }
}
