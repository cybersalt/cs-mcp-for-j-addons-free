<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Component\Scheduler\Administrator\Scheduler\Scheduler;
use Joomla\Database\ParameterType;

/**
 * Run one of plg_task_proclaim's routines now, through Joomla's own Scheduler
 * (Scheduler::runTask(), what "Run Test" and the scheduler runner use), so the
 * task's lock, log, last-run time and exit code are recorded exactly as a
 * scheduled run would record them. The routine reads the task's own saved
 * options, so it has to exist as a scheduled task.
 */
final class RunTaskTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	/** plg_task_proclaim TASKS_MAP, with what each routine does. */
	private const ROUTINES = [
		'proclaim.analytics'     => 'Analytics: roll raw events up into monthly totals, optionally purge old events and e-mail a report (task options).',
		'proclaim.archive'       => 'Archive: archive published messages older than Proclaim\'s Options → archive timeframe, if "auto archive" is on in Proclaim\'s Options (otherwise it does nothing).',
		'proclaim.backup'        => 'Backup: Cwmbackup::exportdb(2) into Proclaim\'s backup folder (old backups beyond "Files to keep" are deleted).',
		'proclaim.platformstats' => 'Platform stats: fetch play counts from YouTube, Vimeo, Wistia etc. for every stats-capable server (outside services).',
		'proclaim.playlistsync'  => 'Playlist sync: refresh imported YouTube playlists, optionally pushing local changes back to YouTube (task options; outside service).',
		'proclaim.podcast'       => 'Podcast: regenerate every podcast RSS feed file.',
		'proclaim.publish'       => 'Scheduled publishing: publish messages and series whose publish-up date has passed and unpublish/archive those past publish-down.',
	];

	private const STATUS = [0 => 'OK', 1 => 'running', 2 => 'could not lock the task', 3 => 'did not run', 4 => 'could not release the lock', 5 => 'failed (knockout)', 123 => 'will resume', 124 => 'timed out', 125 => 'task not found', 127 => 'routine not found (is "Task - Proclaim" enabled?)', -1 => 'no exit code', -2 => 'invalid exit code'];

	public function getName(): string { return 'run_proclaim_task'; }

	public function getDescription(): string
	{
		return 'Run one of Proclaim\'s scheduled tasks now (System → Scheduled Tasks, plugin "Task - Proclaim"): proclaim.analytics, '
			. 'archive, backup, platformstats, playlistsync, podcast or publish, through Joomla\'s scheduler, with that task\'s saved '
			. 'options, its log and last-run time. Without confirm it lists the Proclaim scheduled tasks (id, routine, enabled, last '
			. 'and next run, last result) and what the routine does; confirm: true runs the one you name by task_id (or routine, '
			. 'when only one task uses it) and returns its exit status. Needs Configure on Proclaim plus the right to run that task '
			. 'in Joomla\'s scheduler.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'routine' => ['type' => 'string', 'enum' => array_keys(self::ROUTINES)],
				'task_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The scheduled task id (from the preview list).'],
				'confirm' => $this->mtConfirmProperty('run the task now'),
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		// platformstats / playlistsync call YouTube and other platforms.
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// Proclaim's Admin Center links Scheduled Tasks; Configure (core.admin) on Proclaim, plus com_scheduler's own run right below.
		$this->pcRequireAdmin($actor, 'Running Proclaim\'s scheduled tasks');

		$routine = (string) ($arguments['routine'] ?? '');
		$taskId  = (int) ($arguments['task_id'] ?? 0);

		if ($routine !== '' && !isset(self::ROUTINES[$routine])) {
			throw new \InvalidArgumentException('routine must be one of ' . implode(', ', array_keys(self::ROUTINES)) . '.');
		}

		$tasks = $this->tasks();

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview'   => true,
				'routines'  => $routine !== '' ? [$routine => self::ROUTINES[$routine]] : self::ROUTINES,
				'tasks'     => array_values($routine !== '' ? array_filter($tasks, static fn (array $t): bool => $t['routine'] === $routine) : $tasks),
				'note'      => $tasks === []
					? 'No Proclaim scheduled task exists yet. Create one in System → Scheduled Tasks → New → "Proclaim ..." (Proclaim\'s setup wizard also creates them). Nothing was run.'
					: 'Nothing was run. Call again with task_id (or a routine used by one task) and confirm: true.',
			]);
		}

		if ($taskId === 0) {
			$matching = array_values(array_filter($tasks, static fn (array $t): bool => $routine !== '' && $t['routine'] === $routine));

			if (\count($matching) !== 1) {
				throw new \InvalidArgumentException(\count($matching) === 0
					? 'No scheduled task uses ' . ($routine ?: 'that routine') . '. Create one in System → Scheduled Tasks first (the routine reads its options from the task). Nothing was run.'
					: 'Several scheduled tasks use ' . $routine . '; pass task_id (ids: ' . implode(', ', array_column($matching, 'id')) . ').');
			}

			$taskId = $matching[0]['id'];
		}

		if (!isset($tasks[$taskId])) {
			throw new \InvalidArgumentException('Scheduled task ' . $taskId . ' is not a Proclaim task (or is trashed). Call without confirm for the list.');
		}

		$scheduler = new Scheduler();
		$record    = $scheduler->fetchTaskRecord($taskId, true);

		// ScheduleRunner::runTestTask(): core.testrun on the task, or its creator with core.create on com_scheduler.
		if ($record === null || !Scheduler::isAuthorizedToRun($record, $actor)) {
			throw new \RuntimeException('Permission denied: running scheduled task ' . $taskId . ' needs "Test Run" on it in System → Scheduled Tasks → Options → Permissions (or being its creator with Create). Nothing was run.');
		}

		$task = $scheduler->runTask(['id' => $taskId, 'allowDisabled' => true, 'allowConcurrent' => false]);

		if ($task === null) {
			throw new \RuntimeException('Joomla\'s scheduler could not start task ' . $taskId . ' (it may be running already, or locked by a run that never finished). Nothing was run.');
		}

		$content = $task->getContent();
		$status  = (int) ($content['status'] ?? -1);
		$after   = $this->tasks()[$taskId] ?? null;

		$this->mtLog('scheduled task ' . $tasks[$taskId]['routine'] . ' #' . $taskId . ' run: ' . (self::STATUS[$status] ?? (string) $status));

		return ToolResult::json([
			'task_id'          => $taskId,
			'routine'          => $tasks[$taskId]['routine'],
			'exit_code'        => $status,
			'result'           => self::STATUS[$status] ?? 'exit code ' . $status,
			'duration_seconds' => isset($content['duration']) ? round((float) $content['duration'], 3) : null,
			'task_after'       => $after,
			'success'          => $status === 0,
			'note'             => 'The routine\'s own messages are in the task log ([site root]/administrator/logs/joomla_scheduler.php, or the task\'s own log file).',
		]);
	}

	/** Every Proclaim scheduled task that is not trashed, by id. */
	private function tasks(): array
	{
		$db      = $this->db;
		$pattern = 'proclaim.%';
		$rows    = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName(['id', 'title', 'type', 'state', 'last_execution', 'next_execution', 'last_exit_code', 'times_executed', 'times_failed', 'locked']))
				->from($db->quoteName('#__scheduler_tasks'))
				->where($db->quoteName('type') . ' LIKE :pattern')
				->where($db->quoteName('state') . ' >= 0')
				->bind(':pattern', $pattern, ParameterType::STRING)
				->order($db->quoteName('id'))
		)->loadAssocList();

		$out = [];

		foreach ($rows ?: [] as $row) {
			$out[(int) $row['id']] = [
				'id'             => (int) $row['id'],
				'title'          => (string) $row['title'],
				'routine'        => (string) $row['type'],
				'enabled'        => (int) $row['state'] === 1,
				'last_run'       => $row['last_execution'],
				'next_run'       => $row['next_execution'],
				'last_result'    => $row['last_execution'] === null ? null : (self::STATUS[(int) $row['last_exit_code']] ?? 'exit code ' . $row['last_exit_code']),
				'times_run'      => (int) $row['times_executed'],
				'times_failed'   => (int) $row['times_failed'],
				'running_now'    => $row['locked'] !== null,
			];
		}

		return $out;
	}
}
