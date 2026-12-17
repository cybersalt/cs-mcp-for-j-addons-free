<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** HikaShop → Configuration → "Check database" (controllers/config.php checkdb: helper.database checkdb() + class.user rebuildOrderStats()). */
final class CheckDatabaseTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'check_hikashop_database'; }

	public function getDescription(): string
	{
		return 'Run HikaShop\'s own "Check database" (Configuration → Check database): compares every HikaShop table with the structure this '
			. 'HikaShop version expects and adds what is missing (tables, columns, keys), then rebuilds the customers\' order totals. Use it '
			. 'after an update that went wrong or when HikaShop reports a missing column. Needs core.admin on HikaShop. No arguments.';
	}

	public function getInputSchema(): array { return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false]; }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->hkRefuseArguments($arguments);

		return $this->hkExec($actor, 'config', 'manage', function (): array {
			ob_start();

			try {
				$results   = (array) hikashop_get('helper.database')->checkdb();
				$customers = (int) $this->hkClass('user')->rebuildOrderStats();
			} finally {
				ob_end_clean();
			}

			$out    = [];
			$counts = [];

			foreach ($results as $r) {
				$type = \is_array($r) ? (string) ($r[0] ?? 'info') : 'info';
				$text = trim(strip_tags(\is_array($r) ? (string) ($r[1] ?? '') : (string) $r));
				$counts[$type] = ($counts[$type] ?? 0) + 1;

				if ($text !== '') {
					$out[] = ['type' => $type, 'message' => $text];
				}
			}

			return ['ok' => !isset($counts['error']), 'summary' => $counts, 'customers_totals_rebuilt' => $customers, 'results' => $out];
		}, true);
	}
}
