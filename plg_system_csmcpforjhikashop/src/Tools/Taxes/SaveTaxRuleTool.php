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

/** Create or change one record of HikaShop tax rules (which tax rate applies to which tax category in which zone; HikaShop → System → Taxes → Tax rules) through HikaShop's own save, so its checks and plugins run. */
final class SaveTaxRuleTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_tax_rule'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop tax rules (which tax rate applies to which tax category in which zone; HikaShop → System → Taxes → Tax rules) through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. Columns: tax_namekey (a rate), category_namekey (a tax category), zone_namekey (a zone, or a list of zones), taxation_type (customer type, or a list of them: individual, company_with_vat_number…), taxation_published, taxation_cumulative, taxation_post_code, taxation_date_start / _end (unix), taxation_ordering.';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('taxation', 'Columns: tax_namekey (a rate), category_namekey (a tax category), zone_namekey (a zone, or a list of zones), taxation_type (customer type, or a list of them: individual, company_with_vat_number…), taxation_published, taxation_cumulative, taxation_post_code, taxation_date_start / _end (unix), taxation_ordering.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('taxation', $arguments, $actor);
	}
}
