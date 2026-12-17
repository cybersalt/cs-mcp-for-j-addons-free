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

/** HikaShop → System → Plugins, the plugins that take several setups (#__hikashop_plugin: shop opening hours, user points…). */
final class ListPluginInstancesTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'list_hikashop_plugin_instances'; }

	public function getDescription(): string
	{
		return 'List the setups of HikaShop plugins that can be set up several times (HikaShop → System → Plugins, e.g. shop opening hours, '
			. 'user points; plugin_type = the plugin, plugin_params = its settings, secrets masked). Filters, text search, paging.';
	}

	public function getInputSchema(): array { return $this->hkListSchema('plugin'); }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericList('plugin', $arguments, $actor);
	}
}
