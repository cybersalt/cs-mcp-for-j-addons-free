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

/** One of HikaShop's Joomla plugins: its settings (masked) and what each setting is, from its manifest. */
final class GetPluginSettingsTool extends AbstractTool
{
	use HikashopBootTrait;
	use PluginsTrait;

	public function getName(): string { return 'get_hikashop_plugin_settings'; }

	public function getDescription(): string
	{
		return 'Read the settings of one of HikaShop\'s Joomla plugins (list_hikashop_plugins): current values (API keys, passwords and '
			. 'other secrets masked; reveal: true shows them, needs core.admin on HikaShop) and every setting the plugin offers with its '
			. 'type, label, default and choices. E.g. the Mass action plugin (system / hikashopmassaction): api, api_key, mcp_enable, mcp_slug; '
			. 'the UCP plugin (system / hikashop_ucp): api_keys, mcp_enabled, base_path, Google Pay, trusted platforms. Needs access to Joomla\'s '
			. 'Plugins screen too, as Joomla does for plugin settings.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'extension_id' => ['type' => 'integer'],
				'folder'       => ['type' => 'string', 'description' => 'With element, instead of extension_id.'],
				'element'      => ['type' => 'string'],
				'reveal'       => ['type' => 'boolean', 'description' => 'Show secrets in full (needs core.admin on HikaShop).'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'plugins', 'view', function () use ($arguments, $actor): array {
			$this->hkPluginReadGuard($actor);
			$reveal = $this->hkMayReveal($arguments, $actor);
			$row    = $this->hkPluginRow($arguments);
			$this->hkPluginLanguage((string) $row['folder'], (string) $row['element']);
			$fields = $this->hkPluginFields((string) $row['folder'], (string) $row['element']);
			$params = json_decode((string) $row['params'], true);

			return [
				'extension_id' => (int) $row['extension_id'],
				'folder'       => $row['folder'],
				'element'      => $row['element'],
				'name'         => \Joomla\CMS\Language\Text::_((string) $row['name']),
				'enabled'      => (int) $row['enabled'],
				'settings'     => $this->hkMaskParams(\is_array($params) ? $params : [], $reveal, $this->hkPluginSecretFields($fields)),
				'fields'       => $fields,
			];
		});
	}
}
