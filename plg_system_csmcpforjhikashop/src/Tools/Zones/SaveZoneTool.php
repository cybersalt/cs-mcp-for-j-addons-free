<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Zones;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Create or change one record of HikaShop zones (countries, states, tax and shipping zones; HikaShop → System → Zones) through HikaShop's own save, so its checks and plugins run. */
final class SaveZoneTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_zone'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop zones (countries, states, tax and shipping zones; HikaShop → System → Zones) through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. For a new zone give zone_name, zone_name_english, zone_type (country, state, tax, ship, payment, discount…) and zone_published; HikaShop makes zone_namekey (change it afterwards if needed). Sub-zones: set_hikashop_sub_zones.';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('zone', 'For a new zone give zone_name, zone_name_english, zone_type (country, state, tax, ship, payment, discount…) and zone_published; HikaShop makes zone_namekey (change it afterwards if needed). Sub-zones: set_hikashop_sub_zones.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('zone', $arguments, $actor);
	}
}
