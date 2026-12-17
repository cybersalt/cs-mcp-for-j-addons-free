<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Addons\CWMAddon;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * The add-ons' "fetchStats" action (CWMAddon::handleAjaxAction() →
 * fetchPlatformStats()), which the Analytics screen's sync button calls through
 * CwmserverController::addonAjax(), and which the "Proclaim Platform Stats Sync"
 * scheduled task runs for every stats-capable server
 * (CWMAddon::getStatsCapableServers()). addonAjax asks core.manage, and since
 * 10.7.16 Create or Edit on Proclaim for this action.
 */
final class SyncPlatformStatsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ServerToolTrait;

	public function getName(): string { return 'sync_proclaim_platform_stats'; }

	public function getDescription(): string
	{
		return 'Fetch view counts (and likes/comments where the platform gives them) for the videos on YouTube, Vimeo or Wistia servers and '
			. 'store them in Proclaim\'s platform statistics, as the Analytics screen\'s sync button and the "Proclaim Platform Stats Sync" '
			. 'scheduled task do. server_id for one server, or leave it out for every published stats-capable server. batch_limit caps the '
			. 'videos per server (default 500); "remaining" says how many are left for another run. Spends YouTube API quota (1 unit per 50 '
			. 'videos). Contacts the platforms.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'server_id'   => ['type' => 'integer', 'description' => 'One server; omit for all stats-capable servers.'],
				'batch_limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5000, 'default' => 500],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		// Proclaim 10.7.16 counts fetchStats as content work: Create or Edit on Proclaim.
		if (!$actor->authorise('core.create', 'com_proclaim') && !$actor->authorise('core.edit', 'com_proclaim')) {
			throw new \RuntimeException('Permission denied: syncing platform statistics needs Create or Edit on Proclaim, as Proclaim asks for it.');
		}

		$batch    = max(1, min(5000, (int) ($arguments['batch_limit'] ?? 500)));
		$serverId = (int) ($arguments['server_id'] ?? 0);
		$servers  = [];

		if ($serverId > 0) {
			$row  = $this->svServerRow($serverId, $actor);
			$addon = $this->svAddon((string) $row['type']);

			if ($addon === null || !$addon->supportsStats()) {
				throw new \InvalidArgumentException('A ' . $row['type'] . ' server has no platform statistics in Proclaim (YouTube, Vimeo and Wistia do).');
			}

			$servers[] = ['id' => $serverId, 'server_name' => (string) $row['server_name'], 'type' => (string) $row['type'], 'access' => (int) $row['access']];
		} else {
			foreach (CWMAddon::getStatsCapableServers() as $srv) {
				$row = $this->pcRow('#__bsms_servers', (int) $srv['id']);

				try {
					$this->pcRequireCampusAccess($actor, $row ?? [], 'Server ' . $srv['id']);
				} catch (\RuntimeException) {
					continue;
				}

				$servers[] = $srv;
			}
		}

		if ($servers === []) {
			return ToolResult::json(['ok' => true, 'servers' => [], 'message' => 'No published YouTube, Vimeo or Wistia server to sync.']);
		}

		$out    = [];
		$synced = 0;

		foreach ($servers as $srv) {
			$addon = $this->svAddon((string) $srv['type']);
			$res   = $addon !== null
				? $this->svRunAction($addon, 'fetchStats', ['server_id' => (int) $srv['id'], 'batch_limit' => $batch])
				: ['success' => false, 'error' => 'Unknown server type'];

			$synced += (int) ($res['synced'] ?? 0);
			$out[]   = ['server_id' => (int) $srv['id'], 'server_name' => (string) ($srv['server_name'] ?? ''), 'type' => (string) $srv['type']] + $res;

			if (!empty($res['success']) && (int) ($res['synced'] ?? 0) > 0) {
				$this->pcLog('UPDATED', (string) ($srv['server_name'] ?? ''), 'server', (int) $srv['id']);
			}
		}

		return ToolResult::json(['ok' => true, 'synced_total' => $synced, 'servers' => $out]);
	}
}
