<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Fields;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Create or change one record of HikaShop custom fields (on products, categories, addresses, users, orders, order items, entries; HikaShop → Display → Custom fields). */
final class SaveFieldTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_field'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop custom fields (on products, categories, addresses, users, orders, order items, entries; HikaShop → Display → Custom fields). Needs core.admin on HikaShop, like HikaShop through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. A new field needs field_table (product, category, address, user, order, item, entry), field_realname, field_namekey (lower case), field_type (text, textarea, singledropdown, radio, checkbox, date, zone…), field_published, field_frontcomp / field_backend. field_value lists the choices as HikaShop stores them.';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('field', 'A new field needs field_table (product, category, address, user, order, item, entry), field_realname, field_namekey (lower case), field_type (text, textarea, singledropdown, radio, checkbox, date, zone…), field_published, field_frontcomp / field_backend. field_value lists the choices as HikaShop stores them.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('field', $arguments, $actor);
	}
}
