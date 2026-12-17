<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Plugins;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** HikaShop → System → Plugins → a plugin's setup → Save (class.plugin save(), which serializes the settings and runs HikaShop's plugin events). */
final class SavePluginInstanceTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_plugin_instance'; }

	public function getDescription(): string
	{
		return 'Create or change a setup of a HikaShop plugin that can be set up several times (e.g. shop opening hours: plugin_type '
			. '"shopclosehours"; user points: "userpoints"): plugin_name, plugin_published, plugin_ordering, plugin_access, and its settings in '
			. 'plugin_params (merged into the current ones; secrets masked on read, a masked value is refused). Needs core.admin on HikaShop. '
			. 'The plugin must be installed (Joomla\'s "hikashop" plugin group).';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('plugin', 'For a new setup give plugin_type (the plugin\'s element, e.g. shopclosehours) and plugin_name.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('plugin', $arguments, $actor, function (object $obj, ?array $before): ?string {
			$type = (string) ($obj->plugin_type ?? ($before['plugin_type'] ?? ''));

			if ($type === '') {
				return 'A new setup needs plugin_type (the HikaShop plugin\'s element, e.g. shopclosehours).';
			}

			if ($before !== null && isset($obj->plugin_type) && $obj->plugin_type !== $before['plugin_type']) {
				return 'plugin_type cannot change on an existing setup.';
			}

			$plugin = hikashop_import('hikashop', $type);

			if (!\is_object($plugin) || empty($plugin->multiple)) {
				return '"' . $type . '" is not an installed HikaShop plugin that takes several setups.';
			}

			// HikaShop's plugin screen also calls the plugin's onPluginConfigurationSave(), but those hooks read the
			// browser form (the user points plugin rebuilds its category points and groups from it), which an MCP
			// call has none of: calling it would empty those settings. The settings given are saved as given.
			return null;
		});
	}
}
