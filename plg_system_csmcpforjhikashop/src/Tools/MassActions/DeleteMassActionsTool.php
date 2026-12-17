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

/** HikaShop → System → Mass actions → Delete (class.massaction delete(): also its schedule and its "done" list). */
final class DeleteMassActionsTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'delete_hikashop_mass_actions'; }

	public function getDescription(): string
	{
		return 'Delete HikaShop mass actions (HikaShop → System → Mass actions) through HikaShop\'s own delete, which also drops their '
			. 'schedules and their list of records already handled. Needs core.admin on HikaShop, as HikaShop. There is no undo.';
	}

	public function getInputSchema(): array { return $this->hkDeleteSchema('massaction'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericDelete('massaction', $arguments, $actor);
	}
}
