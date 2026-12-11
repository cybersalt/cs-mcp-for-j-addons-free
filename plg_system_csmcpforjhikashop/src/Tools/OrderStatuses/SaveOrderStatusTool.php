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

/** Create or change one record of HikaShop order statuses (namekey, name, colour, published, mail settings; HikaShop → System → Order statuses) through HikaShop's own save, so its checks and plugins run. */
final class SaveOrderStatusTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_order_status'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop order statuses (namekey, name, colour, published, mail settings; HikaShop → System → Order statuses) through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. A new status needs orderstatus_namekey (lower case, unique) and orderstatus_name.';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('orderstatus', 'A new status needs orderstatus_namekey (lower case, unique) and orderstatus_name.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('orderstatus', $arguments, $actor);
	}
}
