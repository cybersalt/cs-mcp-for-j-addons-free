<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\MassActions;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** List HikaShop mass actions (saved triggers, filters and actions; HikaShop → System → Mass actions). */
final class ListMassActionsTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'list_hikashop_mass_actions'; }

	public function getDescription(): string
	{
		return 'List HikaShop mass actions (saved triggers, filters and actions, decoded; HikaShop → System → Mass actions). Change them with save_hikashop_mass_action, run them with run_hikashop_mass_action. Needs core.admin on HikaShop, like HikaShop. Filters, text search, paging.';
	}

	public function getInputSchema(): array { return $this->hkListSchema('massaction'); }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericList('massaction', $arguments, $actor);
	}
}
