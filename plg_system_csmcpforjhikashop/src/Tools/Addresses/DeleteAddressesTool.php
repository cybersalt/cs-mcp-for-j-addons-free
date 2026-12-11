<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Addresses;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Delete records of HikaShop customer addresses (billing and shipping; address_user_id is the HikaShop user_id, not the Joomla id) through HikaShop's own delete. */
final class DeleteAddressesTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'delete_hikashop_addresses'; }

	public function getDescription(): string
	{
		return 'Delete records of HikaShop customer addresses (billing and shipping; address_user_id is the HikaShop user_id, not the Joomla id) through HikaShop\'s own delete. There is no undo.';
	}

	public function getInputSchema(): array { return $this->hkDeleteSchema('address'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericDelete('address', $arguments, $actor);
	}
}
