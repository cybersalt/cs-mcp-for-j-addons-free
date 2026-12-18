<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Images;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\MaintenanceSupport;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use CWM\Component\Proclaim\Administrator\Helper\CwmImageCleanup;
use CWM\Component\Proclaim\Administrator\Helper\CwmImageMigration;
use Joomla\CMS\User\User;

/**
 * Admin Center → Images, the action buttons. One batch per call, the same
 * batch the admin screen's JavaScript asks for, through the same helper:
 *
 *   migrate                  getMigrationBatchXHR + migrateRecordXHR
 *   webp                     migrateToWebPXHR       regenerate_thumbs  regenerateThumbsXHR
 *   recover                  recoverBareIdFoldersXHR relink            relinkBatchXHR
 *   clear_unresolvable       clearUnresolvableXHR
 *   delete_orphaned_folders  deleteOrphanedFoldersXHR (after a fresh findOrphanedFolders())
 *   delete_legacy_folders    deleteLegacyFoldersXHR   (after a fresh getLegacyFolderReport())
 *   fix_type_names           repairImageTypesXHR      (10.7.16: CwmImageTypeRepair::repairBatch(), cursor "after")
 */
final class RunImageTaskTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	private const TASKS = ['migrate', 'webp', 'regenerate_thumbs', 'delete_orphaned_folders', 'recover', 'relink', 'clear_unresolvable', 'delete_legacy_folders', 'fix_type_names'];
	private const TYPES = ['studies', 'teachers', 'series'];

	public function getName(): string { return 'run_proclaim_image_task'; }

	public function getDescription(): string
	{
		return 'Run one of Proclaim\'s image tools (Administration → Images), one batch per call. Batched tasks (migrate, '
			. 'webp, regenerate_thumbs, recover, relink) work on type studies, teachers or series and return remaining: call '
			. 'again until it is 0 (regenerate_thumbs: pass the returned next_offset). delete_orphaned_folders and '
			. 'delete_legacy_folders delete files, clear_unresolvable blanks the image field of records whose file is missing '
			. '(logged to a CSV, see get_proclaim_image_status cleared_log); these three re-scan first and only act on what that '
			. 'fresh scan finds (optionally narrowed by paths). fix_type_names (Proclaim 10.7.16+) renames images whose file name '
			. 'doesn\'t match their type (a JPEG named .png) and updates the messages, series, teachers, podcasts and locations '
			. 'that use them, limit per call (up to 100); pass the returned last as after to continue. Without confirm every task only previews; confirm: true runs it. '
			. 'Check counts with get_proclaim_image_status. Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'task'    => ['type' => 'string', 'enum' => self::TASKS],
				'type'    => ['type' => 'string', 'enum' => self::TYPES, 'description' => 'Batched tasks: which records. Required for them.'],
				'limit'   => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 10, 'description' => 'Batched tasks: records per call (Proclaim uses 10; at most 50). fix_type_names: images per call (default 25, at most 100).'],
				'offset'  => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'regenerate_thumbs: where to resume.'],
				'size'    => ['type' => 'integer', 'minimum' => 0, 'maximum' => 2000, 'default' => 0, 'description' => 'regenerate_thumbs: thumbnail width override in px (0 = Proclaim\'s setting).'],
				'paths'   => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 100, 'description' => 'delete_* tasks: only these relative folder paths (as get_proclaim_image_status lists them). fix_type_names: only these image paths (as the preview\'s this_batch lists them), so confirm renames exactly what was previewed. Default: everything the fresh scan finds (fix_type_names: the next batch after "after").'],
				'after'   => ['type' => 'string', 'description' => 'fix_type_names: continue after this image path (the previous call\'s last).'],
				'confirm' => $this->mtConfirmProperty('run the task'),
			],
			'required'             => ['task'],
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
		// The image tools are CwmadminController tasks (global core.admin); several delete files.
		$this->pcRequireSuperUser($actor, 'Proclaim\'s image tools');

		$task = (string) ($arguments['task'] ?? '');

		if (!\in_array($task, self::TASKS, true)) {
			throw new \InvalidArgumentException('task must be one of ' . implode(', ', self::TASKS) . '.');
		}

		$batched = \in_array($task, ['migrate', 'webp', 'regenerate_thumbs', 'recover', 'relink'], true);
		$type    = (string) ($arguments['type'] ?? '');
		$limit   = max(1, min($task === 'fix_type_names' ? 100 : 50, (int) ($arguments['limit'] ?? ($task === 'fix_type_names' ? 25 : 10))));

		if ($batched && !\in_array($type, self::TYPES, true)) {
			throw new \InvalidArgumentException($task . ' needs type: studies, teachers or series.');
		}

		$confirmed = $this->mtConfirmed($arguments);

		$result = match ($task) {
			'migrate'                 => $this->migrate($type, $limit, $confirmed),
			'webp'                    => $confirmed ? CwmImageMigration::migrateToWebP($type, $limit) : ['would_convert' => CwmImageMigration::getWebPMigrationCounts()[$type] ?? 0],
			'regenerate_thumbs'       => $confirmed
				? CwmImageMigration::regenerateThumbnails($type, $limit, max(0, (int) ($arguments['offset'] ?? 0)), max(0, (int) ($arguments['size'] ?? 0)))
				: ['would_regenerate' => CwmImageMigration::getThumbRegenerationCounts()[$type] ?? 0],
			'recover'                 => $confirmed ? CwmImageMigration::recoverBareIdFolders($type, $limit) : ['would_recover' => CwmImageMigration::getRecoveryCounts()[$type] ?? 0],
			'relink'                  => $confirmed ? CwmImageMigration::relinkBatch($type, $limit) : ['would_relink' => CwmImageMigration::getRelinkCounts()[$type] ?? 0],
			'clear_unresolvable'      => $this->clearUnresolvable($confirmed),
			'delete_orphaned_folders' => $this->deleteOrphans((array) ($arguments['paths'] ?? []), $confirmed),
			'delete_legacy_folders'   => $this->deleteLegacy((array) ($arguments['paths'] ?? []), $confirmed),
			'fix_type_names'          => $this->fixTypeNames((string) ($arguments['after'] ?? ''), $limit, $confirmed, (array) ($arguments['paths'] ?? [])),
		};

		if ($task === 'regenerate_thumbs' && $confirmed) {
			$processed             = (int) ($result['processed'] ?? 0) + (int) ($result['errors'] ?? 0);
			$result['next_offset'] = ((int) ($result['remaining'] ?? 0)) > 0 ? max(0, (int) ($arguments['offset'] ?? 0)) + $processed : null;
		}

		if (!$confirmed) {
			$result = ['preview' => true] + $result + ['note' => 'Nothing was changed. Call again with confirm: true to run this batch.'];
		} else {
			$this->mtLog('image task ' . $task . ($type !== '' ? ' (' . $type . ')' : ''));
		}

		return ToolResult::json($this->mtRelativeAll(['task' => $task] + ($type !== '' ? ['type' => $type] : []) + $result));
	}

	/** getMigrationBatchXHR + one migrateRecordXHR per record (CwmImageMigration::migrateRecordById()). */
	private function migrate(string $type, int $limit, bool $confirmed): array
	{
		$batch = CwmImageMigration::getBatch($type, $limit);
		$items = [];

		foreach ((array) $batch['records'] as $record) {
			$record = (array) $record;
			$items[] = ['id' => (int) ($record['id'] ?? 0), 'image' => (string) ($record['image_path'] ?? $record['original_path'] ?? '')];
		}

		if (!$confirmed) {
			return ['would_migrate' => \count($items) + (int) $batch['remaining'], 'this_batch' => $items];
		}

		$done   = 0;
		$failed = [];

		foreach ($items as $item) {
			$r = CwmImageMigration::migrateRecordById($type, $item['id']);

			if (!empty($r['success'])) {
				$done++;
			} else {
				$failed[] = ['id' => $item['id'], 'error' => (string) ($r['error'] ?? 'failed')];
			}
		}

		return [
			'migrated'  => $done,
			'failed'    => $failed,
			'remaining' => (int) (CwmImageMigration::getMigrationCounts()[$type] ?? 0),
			'note'      => $failed !== [] ? 'Records that fail stay in the list; Proclaim\'s screen skips them on the next batch. Missing source files can be cleared with clear_unresolvable.' : '',
		];
	}

	/** Fix Image File Names (10.7.16): one batch of CwmImageTypeRepair::repairBatch(). */
	private function fixTypeNames(string $after, int $limit, bool $confirmed, array $paths = []): array
	{
		$repair = '\CWM\Component\Proclaim\Administrator\Helper\CwmImageTypeRepair';

		if (!class_exists($repair)) {
			throw new \RuntimeException('Fix Image File Names came with Proclaim 10.7.16. Update Proclaim first.');
		}

		if (str_contains($after, '..') || str_contains($after, "\0")) {
			throw new \InvalidArgumentException('after must be an image path as the previous call returned it.');
		}

		if (!$confirmed) {
			$pending = array_filter($repair::find($this->db), static fn ($path): bool => $after === '' || strcmp((string) $path, $after) > 0, ARRAY_FILTER_USE_KEY);
			$batch   = [];

			foreach (\array_slice($pending, 0, $limit, true) as $path => $item) {
				$batch[] = ['path' => (string) $path, 'real_type' => (string) $item['extension'], 'used_by' => \count((array) $item['refs']), 'cannot_rename' => $repair::blocker((string) $path, (string) $item['extension'])];
			}

			return ['would_rename' => \count($pending), 'this_batch' => $batch, 'next' => 'To rename exactly this batch, call again with confirm: true and paths: the this_batch paths.'];
		}

		// Exactly the previewed images: each must still be one the fresh scan finds
		// (Proclaim re-checks its blockers in repair()); others are reported, not renamed.
		if ($paths !== []) {
			$found  = $repair::find($this->db);
			$result = ['renamed' => 0, 'failed' => [], 'not_found' => []];

			foreach (array_values(array_unique(array_map(static fn ($p): string => trim((string) $p), $paths))) as $path) {
				if ($path === '' || str_contains($path, '..') || str_contains($path, "\0") || !isset($found[$path])) {
					$result['not_found'][] = $path;
					continue;
				}

				$reason = $repair::repair($this->db, $path, (string) $found[$path]['extension'], (array) $found[$path]['refs']);

				if ($reason === null) {
					$result['renamed']++;
				} else {
					$result['failed'][] = ['path' => $path, 'reason' => $reason];
				}
			}

			$result['remaining'] = max(0, \count($found) - $result['renamed']);

			return $result;
		}

		$result = $repair::repairBatch($this->db, $after, $limit);

		return [
			'renamed'   => (int) ($result['renamed'] ?? 0),
			'failed'    => array_values((array) ($result['failed'] ?? [])),
			'last'      => (string) ($result['last'] ?? $after),
			'remaining' => (int) ($result['remaining'] ?? 0),
			'next'      => (int) ($result['remaining'] ?? 0) > 0 ? 'Call again with after: the returned last.' : 'Done.',
		];
	}

	private function clearUnresolvable(bool $confirmed): array
	{
		$found = CwmImageMigration::getUnresolvableRecords();

		if (!$confirmed) {
			return ['would_clear' => (int) ($found['count'] ?? 0), 'records' => \array_slice((array) ($found['records'] ?? []), 0, 100)];
		}

		$result = CwmImageMigration::clearUnresolvableImages();

		return ['cleared' => (int) ($result['cleared'] ?? 0), 'log' => $this->mtRelative(CwmImageMigration::getClearedLogPath()), 'still_unresolvable' => (int) (CwmImageMigration::getUnresolvableRecords()['count'] ?? 0)];
	}

	/** Only folders the fresh scan reports as orphaned, narrowed by $paths when given. */
	private function deleteOrphans(array $paths, bool $confirmed): array
	{
		$found = [];

		foreach (CwmImageCleanup::findOrphanedFolders() as $orphans) {
			foreach ((array) $orphans as $orphan) {
				$found[(string) $orphan['path']] = $orphan;
			}
		}

		[$target, $notFound] = $this->narrow($found, $paths);

		if (!$confirmed || $target === []) {
			return ['would_delete' => array_values(array_intersect_key($found, array_flip($target))), 'not_in_fresh_scan' => $notFound];
		}

		$result = CwmImageCleanup::deleteOrphans($target);
		$left   = [];

		foreach (CwmImageCleanup::findOrphanedFolders() as $orphans) {
			foreach ((array) $orphans as $orphan) {
				if (\in_array($orphan['path'], $target, true)) {
					$left[] = $orphan['path'];
				}
			}
		}

		return ['deleted' => (int) ($result['deleted'] ?? 0), 'errors' => (array) ($result['errors'] ?? []), 'still_there' => $left, 'not_in_fresh_scan' => $notFound];
	}

	/** Only folders the fresh legacy report lists, narrowed by $paths when given. */
	private function deleteLegacy(array $paths, bool $confirmed): array
	{
		$found = [];

		foreach ((array) (CwmImageMigration::getLegacyFolderReport()['folders'] ?? []) as $folder) {
			$found[(string) $folder['path']] = ['path' => $folder['path'], 'files' => $folder['files'] ?? null, 'size' => $folder['size'] ?? null];
		}

		[$target, $notFound] = $this->narrow($found, $paths);

		if (!$confirmed || $target === []) {
			return ['would_delete_files_in' => array_values(array_intersect_key($found, array_flip($target))), 'not_in_fresh_scan' => $notFound, 'note_on_scope' => 'Only image files directly in each folder are deleted, not sub-folders.'];
		}

		$result = CwmImageMigration::deleteLegacyFiles($target);

		return ['deleted_files' => (int) ($result['deleted'] ?? 0), 'errors' => (array) ($result['errors'] ?? []), 'not_in_fresh_scan' => $notFound];
	}

	private function narrow(array $found, array $paths): array
	{
		if ($paths === []) {
			return [array_keys($found), []];
		}

		$paths = array_values(array_unique(array_map(static fn ($p): string => trim(str_replace('\\', '/', (string) $p), '/'), $paths)));

		return [array_values(array_intersect($paths, array_keys($found))), array_values(array_diff($paths, array_keys($found)))];
	}
}
