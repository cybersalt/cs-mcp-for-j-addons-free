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

/** Delete records of HikaShop characteristics and their values (a characteristic has characteristic_parent_id 0; a value has its characteristic as parent; HikaShop → Products → Characteristics) through HikaShop's own delete. */
final class DeleteCharacteristicsTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'delete_hikashop_characteristics'; }

	public function getDescription(): string
	{
		return 'Delete records of HikaShop characteristics and their values (a characteristic has characteristic_parent_id 0; a value has its characteristic as parent; HikaShop → Products → Characteristics) through HikaShop\'s own delete. There is no undo.';
	}

	public function getInputSchema(): array { return $this->hkDeleteSchema('characteristic'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericDelete('characteristic', $arguments, $actor);
	}
}
