<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Logs;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Delete HikaShop log entries with class.log clear() / purge(). */
final class ClearLogsTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'clear_hikashop_logs'; }

	public function getDescription(): string
	{
		return 'Delete HikaShop log entries: mode "purge" applies HikaShop\'s own retention (older than its log_retention_days setting, '
			. 'and anything over its row limit), mode "before" deletes entries older than a date, mode "all" empties the log (needs confirm: true). '
			. 'There is no undo. Modes "before" and "all" need Configure ACL & Options (core.admin) on HikaShop.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'mode'    => ['type' => 'string', 'enum' => ['purge', 'before', 'all']],
				'before'  => ['type' => 'string', 'description' => 'mode before: YYYY-MM-DD.'],
				'confirm' => ['type' => 'boolean'],
			],
			'required' => ['mode'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'log', 'delete', function () use ($arguments, $actor): array {
			if (!$this->hkTableExists('log')) {
				return ['ok' => false, 'error' => 'This HikaShop has no log table.'];
			}

			// The log holds the payment notifications, the record to look at after a dispute or fraud.
			if ((string) $arguments['mode'] !== 'purge' && !$actor->authorise('core.admin', 'com_hikashop')) {
				return ['ok' => false, 'error' => 'Modes "before" and "all" need Configure ACL & Options (core.admin) on HikaShop; mode "purge" (HikaShop\'s own retention) does not. Nothing was deleted.'];
			}

			$log    = $this->hkClass('log');
			$before = $this->hkCount('log');

			switch ((string) $arguments['mode']) {
				case 'purge':
					$n = $log->purge();
					break;
				case 'before':
					$t = $this->hkTime($arguments['before'] ?? null, 'before');

					if ($t === null) {
						return ['ok' => false, 'error' => 'mode before needs before: YYYY-MM-DD. Nothing was deleted.'];
					}

					$n = $log->clear(['log_created < ' . (int) $t]);
					break;
				case 'all':
					if (empty($arguments['confirm'])) {
						return ['ok' => false, 'error' => 'Emptying the whole log needs confirm: true. Nothing was deleted.'];
					}

					$n = $log->clear([]);
					break;
				default:
					return ['ok' => false, 'error' => 'mode must be purge, before or all.'];
			}

			return ['ok' => true, 'deleted' => \is_int($n) ? $n : $before - $this->hkCount('log'), 'left' => $this->hkCount('log')];
		});
	}
}
