<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Taxes;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Create or change one record of HikaShop tax rates (tax_namekey + tax_rate as a fraction, 0. */
final class SaveTaxRateTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_tax_rate'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop tax rates (tax_namekey + tax_rate as a fraction, 0.2 = 20%; HikaShop → System → Taxes → Tax rates) through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. Give id = the tax_namekey to change a rate, or leave id out and put tax_namekey + tax_rate in data to create one.';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('tax', 'Give id = the tax_namekey to change a rate, or leave id out and put tax_namekey + tax_rate in data to create one.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('tax', $arguments, $actor);
	}
}
