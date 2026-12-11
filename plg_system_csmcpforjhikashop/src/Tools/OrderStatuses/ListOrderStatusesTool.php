<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\OrderStatuses;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** List HikaShop order statuses (namekey, name, colour, published, mail settings; HikaShop → System → Order statuses). */
final class ListOrderStatusesTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'list_hikashop_order_statuses'; }

	public function getDescription(): string
	{
		return 'List HikaShop order statuses (namekey, name, colour, published, mail settings; HikaShop → System → Order statuses). Filters, text search, paging.';
	}

	public function getInputSchema(): array { return $this->hkListSchema('orderstatus'); }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericList('orderstatus', $arguments, $actor);
	}
}
