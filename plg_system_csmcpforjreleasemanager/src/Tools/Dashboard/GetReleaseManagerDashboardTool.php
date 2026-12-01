<?php
/**
 * @package     MCP for Cybersalt Release Manager
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\Dashboard;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\ReleaseManagerTrait;
use Joomla\CMS\User\User;

/**
 * Release Manager's Dashboard: the same counts (from its own DashboardModel),
 * the recent activity and the "Link your account" panel's state. The panel's
 * installation id and email hash are left out: together they are this
 * store's own download key for Release Manager's updates.
 */
final class GetReleaseManagerDashboardTool extends AbstractTool
{
	use ReleaseManagerTrait;

	public function getName(): string { return 'get_release_manager_dashboard'; }

	public function getDescription(): string
	{
		return 'Release Manager\'s Dashboard in one call: active, unlinked and reported installations, published packages and versions, '
			. 'total downloads, active blacklist entries, sites that checked for updates today, refused checks and downloads today, '
			. 'the most recent activity-log entries (recent_limit, default 10) and whether this store\'s Release Manager is linked '
			. 'to a Cybersalt account for its own updates (the "Link your account" panel; change it with set_release_manager_account_link).';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'recent_limit' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100, 'description' => 'How many recent activity entries to include (0 = none). Default 10.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($refusal = $this->requireReleaseManager($actor)) {
			return $refusal;
		}

		$model = $this->csrmModel('Dashboard');
		$limit = max(0, min(100, (int) ($arguments['recent_limit'] ?? 10)));

		$recent = [];

		if ($limit > 0) {
			foreach ($model->getRecentActivity($limit) as $entry) {
				$recent[] = [
					'id'              => (int) $entry->id,
					'event_type'      => (string) $entry->event_type,
					'result'          => (string) $entry->result,
					'domain'          => (string) ($entry->domain ?? ''),
					'ip_address'      => (string) ($entry->ip_address ?? ''),
					'package_id'      => $entry->package_id === null ? null : (int) $entry->package_id,
					'installation_id' => (string) ($entry->installation_id ?? ''),
					'created'         => (string) $entry->created,
				];
			}
		}

		return ToolResult::json([
			'stats'           => (array) $model->getStats(),
			'recent_activity' => $recent,
			'account_link'    => $this->csrmAccountLinkState(),
		]);
	}
}
