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

/** HikaShop → System → Plugins → a plugin's setups → Delete (class.plugin delete()). */
final class DeletePluginInstancesTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'delete_hikashop_plugin_instances'; }

	public function getDescription(): string
	{
		return 'Delete setups of HikaShop plugins that can be set up several times (list_hikashop_plugin_instances) through HikaShop\'s own '
			. 'delete. Needs core.admin on HikaShop. There is no undo.';
	}

	public function getInputSchema(): array { return $this->hkDeleteSchema('plugin'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericDelete('plugin', $arguments, $actor);
	}
}
