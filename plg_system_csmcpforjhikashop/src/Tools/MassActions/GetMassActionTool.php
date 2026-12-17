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

/** One record of HikaShop mass actions (saved triggers, filters and actions; HikaShop → System → Mass actions). */
final class GetMassActionTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'get_hikashop_mass_action'; }

	public function getDescription(): string
	{
		return 'One record of HikaShop mass actions (saved triggers, filters and actions, decoded, in the form save_hikashop_mass_action takes; secret-looking settings masked; HikaShop → System → Mass actions). Needs core.admin on HikaShop, like HikaShop.';
	}

	public function getInputSchema(): array { return $this->hkGetSchema('massaction'); }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericGet('massaction', $arguments, $actor);
	}
}
