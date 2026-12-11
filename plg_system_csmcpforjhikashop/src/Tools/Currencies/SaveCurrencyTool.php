<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Currencies;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Create or change one record of HikaShop currencies (code, symbol, format, exchange rate, published / displayed; HikaShop → System → Currencies) through HikaShop's own save, so its checks and plugins run. */
final class SaveCurrencyTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_currency'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop currencies (code, symbol, format, exchange rate, published / displayed; HikaShop → System → Currencies) through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. currency_rate is the rate against the main currency; currency_format is a PHP money format such as "%n".';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('currency', 'currency_rate is the rate against the main currency; currency_format is a PHP money format such as "%n".'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('currency', $arguments, $actor);
	}
}
