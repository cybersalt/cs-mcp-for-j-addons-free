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

/** List HikaShop characteristics and their values (a characteristic has characteristic_parent_id 0; a value has its characteristic as parent; HikaShop → Products → Characteristics). */
final class ListCharacteristicsTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'list_hikashop_characteristics'; }

	public function getDescription(): string
	{
		return 'List HikaShop characteristics and their values (a characteristic has characteristic_parent_id 0; a value has its characteristic as parent; HikaShop → Products → Characteristics). Filters, text search, paging.';
	}

	public function getInputSchema(): array { return $this->hkListSchema('characteristic'); }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericList('characteristic', $arguments, $actor);
	}
}
