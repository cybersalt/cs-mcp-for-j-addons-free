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

/** Create or change one record of HikaShop customer addresses (billing and shipping; address_user_id is the HikaShop user_id, not the Joomla id) through HikaShop's own save, so its checks and plugins run. */
final class SaveAddressTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_address'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop customer addresses (billing and shipping; address_user_id is the HikaShop user_id, not the Joomla id) through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. A new address needs address_user_id (HikaShop user_id), address_type (billing / shipping / empty for both), name and street columns, address_country (a zone_namekey such as "country_Canada_38"), address_state (zone_namekey).';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('address', 'A new address needs address_user_id (HikaShop user_id), address_type (billing / shipping / empty for both), name and street columns, address_country (a zone_namekey such as "country_Canada_38"), address_state (zone_namekey).'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('address', $arguments, $actor);
	}
}
