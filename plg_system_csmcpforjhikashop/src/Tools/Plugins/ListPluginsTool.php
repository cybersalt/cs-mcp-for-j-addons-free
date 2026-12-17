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

/** HikaShop → System → Plugins: HikaShop's own Joomla plugins and whether each is on. */
final class ListPluginsTool extends AbstractTool
{
	use HikashopBootTrait;
	use PluginsTrait;

	public function getName(): string { return 'list_hikashop_plugins'; }

	public function getDescription(): string
	{
		return 'List HikaShop\'s own Joomla plugins (HikaShop → System → Plugins: the hikashop, hikashoppayment and hikashopshipping groups '
			. 'and the system / search / finder plugins HikaShop installs, e.g. the Mass action plugin with HikaShop\'s admin MCP server, the '
			. 'UCP plugin for AI shopping agents, the user plugin that loads WebMCP on shop pages, and on Business the Google / OpenAI feed). '
			. 'Read or change their settings with get_ / set_hikashop_plugin_settings.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'folder'  => ['type' => 'string', 'description' => 'Only this plugin group (hikashop, hikashoppayment, hikashopshipping, system…).'],
				'enabled' => ['type' => 'boolean'],
				'search'  => ['type' => 'string', 'description' => 'Text in the element or name.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'plugins', 'view', function () use ($arguments): array {
			$db    = $this->db;
			$where = [$this->hkPluginWhere()];

			if (!empty($arguments['folder'])) {
				$where[] = 'folder = ' . $db->quote((string) $arguments['folder']);
			}

			if (isset($arguments['enabled'])) {
				$where[] = 'enabled = ' . (!empty($arguments['enabled']) ? 1 : 0);
			}

			if (!empty($arguments['search'])) {
				$like    = $db->quote($this->hkLike((string) $arguments['search']));
				$where[] = '(element LIKE ' . $like . ' OR name LIKE ' . $like . ')';
			}

			$rows  = $db->setQuery('SELECT extension_id, name, folder, element, enabled, params FROM #__extensions WHERE (' . implode(') AND (', $where) . ') ORDER BY folder, ordering, element')->loadAssocList() ?: [];
			$items = [];

			foreach ($rows as $r) {
				$this->hkPluginLanguage((string) $r['folder'], (string) $r['element']);
				$items[] = [
					'extension_id' => (int) $r['extension_id'],
					'folder'       => $r['folder'],
					'element'      => $r['element'],
					'name'         => \Joomla\CMS\Language\Text::_((string) $r['name']),
					'enabled'      => (int) $r['enabled'],
					'settings'     => \count($this->hkPluginFields((string) $r['folder'], (string) $r['element'])),
				];
			}

			return ['total' => \count($items), 'items' => $items];
		});
	}
}
