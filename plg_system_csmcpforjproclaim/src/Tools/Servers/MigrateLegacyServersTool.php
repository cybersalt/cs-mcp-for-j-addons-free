<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmserverMigrationHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The Admin Center's legacy server migration (Scan → Configure → Migrate →
 * Cleanup), CwmadminController::serverMigration*XHR() over
 * CwmserverMigrationHelper:
 *
 *   scan     serverMigrationScanXHR(): scanLegacyServers() + getExistingServersByType()
 *   detail   serverMigrationDetailXHR(): getMediaFileDetails()
 *   migrate  serverMigrationCreateServerXHR() (createServerForType()) and the
 *            serverMigrationBatchXHR() loop (getLegacyMediaFileIds() +
 *            migrateMediaBatch()), with the offset rule of
 *            CwmmigrationHelper::migrateLegacyServers(): only failed rows stay
 *            in the pool, so the offset counts failures.
 *   cleanup  serverMigrationCleanupXHR(): unpublishEmptyLegacyServers()
 *
 * CwmadminController is global core.admin: Super Users only.
 */
final class MigrateLegacyServersTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ServerToolTrait;

	public function getName(): string { return 'migrate_proclaim_legacy_servers'; }

	public function getDescription(): string
	{
		return 'Move media files off Proclaim\'s old "legacy" servers onto real server types (YouTube, Vimeo, Local, Direct, Embed, ...), '
			. 'as the Admin Center\'s Server Migration does. action "scan" (default, changes nothing): each legacy server, its media files '
			. 'grouped by detected platform, and the plan (target type, the existing server it would use or the one it would create). '
			. '"detail": the media files of one legacy_server_id + type. "migrate" (confirm: true): moves up to limit files per call, for '
			. 'all groups or one legacy_server_id and/or type, onto target_server_id or else the first published server of the target type, '
			. 'creating "<Type> (Migrated)" when there is none; each file\'s params are rewritten for the new type (Proclaim keeps display '
			. 'settings and drops legacy-only ones). "unknown" files need a target_server_id; "empty" ones (no file) are never moved. '
			. 'Run again until remaining is 0. "cleanup": unpublishes legacy servers left with no media (preview without confirm). '
			. 'Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'action'           => ['type' => 'string', 'enum' => ['scan', 'detail', 'migrate', 'cleanup'], 'default' => 'scan'],
				'legacy_server_id' => ['type' => 'integer', 'description' => 'One legacy server (detail: required).'],
				'type'             => ['type' => 'string', 'description' => 'A detected type from scan (youtube, local, embed, unknown, ...). detail: required.'],
				'target_server_id' => ['type' => 'integer', 'description' => 'migrate: move onto this existing, non-legacy server.'],
				'limit'            => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 100, 'description' => 'detail: rows; migrate: files this call.'],
				'confirm'          => ['type' => 'boolean', 'description' => 'migrate and cleanup: must be true to change anything.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'Legacy server migration');

		return match ((string) ($arguments['action'] ?? 'scan')) {
			'scan'    => ToolResult::json($this->scan()),
			'detail'  => $this->detail($arguments),
			'migrate' => $this->migrate($arguments),
			'cleanup' => $this->cleanup($arguments),
			default   => throw new \InvalidArgumentException('action must be scan, detail, migrate or cleanup.'),
		};
	}

	/** Detected type → the type it moves to (unknown → embed, remote plain files → direct), as the auto-migration decides. */
	private function targetType(string $detected, array $legacyParams): string
	{
		return CwmserverMigrationHelper::resolveTargetType($detected === 'unknown' ? 'embed' : $detected, $legacyParams);
	}

	private function scan(): array
	{
		$existing = CwmserverMigrationHelper::getExistingServersByType();
		$labels   = CwmserverMigrationHelper::getTypeLabels();
		$out      = [];

		foreach (CwmserverMigrationHelper::scanLegacyServers() as $server) {
			$groups = [];

			foreach ($server['types'] as $detected => $count) {
				$group = ['type' => $detected, 'label' => $labels[$detected] ?? $detected, 'files' => (int) $count];

				if ($detected === 'empty') {
					$group['plan'] = 'Not moved: these media files have no file or URL. Look at them with action "detail" and fix or delete them.';
				} else {
					$target                = $this->targetType((string) $detected, (array) $server['params']);
					$group['target_type']  = $target;
					$use                   = $existing[$target][0] ?? null;
					$group['plan']         = $detected === 'unknown'
						? 'Needs a target_server_id (Proclaim could not tell the platform). Look at them with action "detail".'
						: ($use !== null
							? 'Would move onto server ' . $use['id'] . ' "' . $use['server_name'] . '".'
							: 'Would create a new server "' . ($labels[$target] ?? $target) . ' (Migrated)".');
				}

				$groups[] = $group;
			}

			$out[] = [
				'id'          => (int) $server['id'],
				'server_name' => (string) $server['server_name'],
				'state'       => $this->pcStateName((int) $server['published']),
				'host'        => CwmserverMigrationHelper::legacyBase((array) $server['params']),
				'files'       => (int) $server['total'],
				'groups'      => $groups,
			];
		}

		return [
			'legacy_servers'   => $out,
			'pending'          => CwmserverMigrationHelper::countPendingMigration(),
			'existing_servers' => $existing,
			'next'             => $out === [] ? 'No legacy servers: nothing to migrate.' : 'Call with action "migrate" and confirm: true (optionally legacy_server_id, type, target_server_id).',
		];
	}

	private function legacyServer(int $id): array
	{
		$row = $this->pcRow('#__bsms_servers', $id);

		if ($row === null || strtolower((string) $row['type']) !== 'legacy') {
			throw new \InvalidArgumentException('Server ' . $id . ' is not a legacy server. action "scan" lists them.');
		}

		return $row;
	}

	private function detail(array $arguments): ToolResult
	{
		$id   = $this->requirePositiveInt($arguments, 'legacy_server_id');
		$type = $this->requireString($arguments, 'type');
		$this->legacyServer($id);

		$rows = CwmserverMigrationHelper::getMediaFileDetails($id, preg_replace('/[^a-z0-9_-]/', '', strtolower($type)), $this->pcLimit($arguments, 100, 500));

		return ToolResult::json(['legacy_server_id' => $id, 'type' => $type, 'count' => \count($rows), 'media_files' => $this->svScrub($rows)]);
	}

	private function migrate(array $arguments): ToolResult
	{
		if (($arguments['confirm'] ?? false) !== true) {
			throw new \InvalidArgumentException('Migrating moves media files to other servers and rewrites their settings for the new type. '
				. 'Check the plan with action "scan", then call again with confirm: true. Nothing was changed.');
		}

		$onlyServer = (int) ($arguments['legacy_server_id'] ?? 0);
		$onlyType   = isset($arguments['type']) ? strtolower(trim((string) $arguments['type'])) : '';
		$targetId   = (int) ($arguments['target_server_id'] ?? 0);
		$budget     = max(1, min(500, (int) ($arguments['limit'] ?? 100)));
		$target     = null;

		if ($onlyServer > 0) {
			$this->legacyServer($onlyServer);
		}

		if ($targetId > 0) {
			$target = $this->pcRow('#__bsms_servers', $targetId);

			if ($target === null || strtolower((string) $target['type']) === 'legacy') {
				throw new \InvalidArgumentException('target_server_id must be an existing server that is not legacy. Nothing was changed.');
			}
		}

		$existing = CwmserverMigrationHelper::getExistingServersByType();
		$labels   = CwmserverMigrationHelper::getTypeLabels();
		$report   = ['migrated' => 0, 'servers_created' => [], 'moved' => [], 'skipped' => [], 'errors' => []];
		$reuse    = [];

		foreach (CwmserverMigrationHelper::scanLegacyServers() as $server) {
			if (($onlyServer > 0 && (int) $server['id'] !== $onlyServer) || (int) $server['total'] === 0) {
				continue;
			}

			foreach ($server['types'] as $detected => $count) {
				$detected = (string) $detected;

				if (($onlyType !== '' && $detected !== $onlyType) || (int) $count === 0) {
					continue;
				}

				if ($detected === 'empty' || ($detected === 'unknown' && $target === null)) {
					$report['skipped'][] = ['legacy_server_id' => (int) $server['id'], 'type' => $detected, 'files' => (int) $count,
						'reason' => $detected === 'empty' ? 'no file or URL to move' : 'needs target_server_id'];
					continue;
				}

				if ($budget <= 0) {
					break 2;
				}

				// The type the params are rewritten for: the chosen server's, or the detected platform's.
				$targetType = $target !== null ? strtolower((string) $target['type']) : $this->targetType($detected, (array) $server['params']);
				$serverId   = $target !== null ? $targetId : ($reuse[$targetType] ?? (int) ($existing[$targetType][0]['id'] ?? 0));

				if ($serverId <= 0) {
					$name     = ($labels[$targetType] ?? ucfirst($targetType)) . ' (Migrated)';
					$serverId = CwmserverMigrationHelper::createServerForType($targetType, $name);

					$this->pcLog('ADDED', $name, 'server', $serverId);
					$report['servers_created'][] = ['id' => $serverId, 'server_name' => $name, 'type' => $targetType];
				}

				$reuse[$targetType] = $serverId;
				$failed             = 0;
				$movedHere          = 0;

				while ($budget > 0) {
					$ids = CwmserverMigrationHelper::getLegacyMediaFileIds((int) $server['id'], $detected, $failed, min(25, $budget));

					if ($ids === []) {
						break;
					}

					$batch = CwmserverMigrationHelper::migrateMediaBatch($ids, $serverId, $targetType, (array) $server['params']);

					foreach ($ids as $mediaId) {
						if ($this->mediaServer($mediaId) === $serverId) {
							$this->pcLog('UPDATED', '', 'mediafile', $mediaId);
						}
					}

					$movedHere          += $batch['migrated'];
					$report['migrated'] += $batch['migrated'];
					$report['errors']    = array_merge($report['errors'], $this->svScrub($batch['errors']));
					$failed             += \count($ids) - $batch['migrated'];
					$budget             -= \count($ids);

					if ($batch['migrated'] === 0) {
						break;
					}
				}

				$report['moved'][] = ['legacy_server_id' => (int) $server['id'], 'type' => $detected, 'target_server_id' => $serverId, 'target_type' => $targetType, 'files' => $movedHere];
			}
		}

		$left = 0;

		foreach (CwmserverMigrationHelper::scanLegacyServers() as $server) {
			if ($onlyServer > 0 && (int) $server['id'] !== $onlyServer) {
				continue;
			}

			foreach ($server['types'] as $detected => $count) {
				if ($detected !== 'empty' && ($onlyType === '' || $detected === $onlyType)) {
					$left += (int) $count;
				}
			}
		}

		$report['remaining'] = $left;
		$report['next']      = $left > 0
			? 'Call again with the same arguments to move the next ' . min($left, max(1, min(500, (int) ($arguments['limit'] ?? 100)))) . ' (unknown files need target_server_id).'
			: 'Done. action "cleanup" unpublishes legacy servers that are now empty.';

		return ToolResult::json(['ok' => $report['errors'] === []] + $report);
	}

	private function mediaServer(int $mediaId): int
	{
		return (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName('server_id'))
				->from($this->db->quoteName('#__bsms_mediafiles'))
				->where($this->db->quoteName('id') . ' = :id')
				->bind(':id', $mediaId, ParameterType::INTEGER)
		)->loadResult();
	}

	private function cleanup(array $arguments): ToolResult
	{
		$db    = $this->db;
		$empty = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName(['s.id', 's.server_name']))
				->from($db->quoteName('#__bsms_servers', 's'))
				->join('LEFT', $db->quoteName('#__bsms_mediafiles', 'm'), $db->quoteName('m.server_id') . ' = ' . $db->quoteName('s.id'))
				->where($db->quoteName('s.type') . ' = ' . $db->quote('legacy'))
				->where($db->quoteName('s.published') . ' = 1')
				->group($db->quoteName(['s.id', 's.server_name']))
				->having('COUNT(' . $db->quoteName('m.id') . ') = 0')
		)->loadAssocList() ?: [];

		if (($arguments['confirm'] ?? false) !== true) {
			return ToolResult::json([
				'preview'           => true,
				'would_unpublish'   => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'server_name' => (string) $r['server_name']], $empty),
				'next'              => $empty === [] ? 'No published legacy server is empty yet.' : 'Call again with confirm: true to unpublish them.',
			]);
		}

		$result = CwmserverMigrationHelper::unpublishEmptyLegacyServers();

		foreach ($empty as $r) {
			if ((int) ($this->pcRow('#__bsms_servers', (int) $r['id'])['published'] ?? 1) === 0) {
				$this->pcLog('UPDATED', (string) $r['server_name'], 'server', (int) $r['id']);
			}
		}

		return ToolResult::json(['ok' => true, 'unpublished' => $result['unpublished'], 'still_in_use' => $result['skipped'],
			'servers' => array_map(static fn (array $r): int => (int) $r['id'], $empty)]);
	}
}
