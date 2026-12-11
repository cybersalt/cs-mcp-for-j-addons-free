<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Characteristics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Create or change one record of HikaShop characteristics and their values (a characteristic has characteristic_parent_id 0; a value has its characteristic as parent; HikaShop → Products → Characteristics) through HikaShop's own save, so its checks and plugins run. */
final class SaveCharacteristicTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_characteristic'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop characteristics and their values (a characteristic has characteristic_parent_id 0; a value has its characteristic as parent; HikaShop → Products → Characteristics) through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. A characteristic: characteristic_value (its name), characteristic_parent_id 0. A value: characteristic_parent_id = the characteristic, characteristic_value, characteristic_ordering.';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('characteristic', 'A characteristic: characteristic_value (its name), characteristic_parent_id 0. A value: characteristic_parent_id = the characteristic, characteristic_value, characteristic_ordering.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('characteristic', $arguments, $actor);
	}
}
