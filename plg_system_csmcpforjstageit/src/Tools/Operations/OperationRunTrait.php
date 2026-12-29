<?php
/**
 * @package     MCP for StageIt
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjstageit\Tools\Operations;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/**
 * Build, push, remove and restore, driven the way StageIt's own console
 * plugin drives them (plugins/console/stageit/src/StageItCli.php runSteps()):
 * vbJson::$cli on, then for each step vbJson::_cliBeginStep($jdata), a fresh
 * step object, a fresh time slice in $GLOBALS['start'], and the step's result
 * caught as vbCliStep. Nothing about the operation is re-implemented.
 *
 * The one difference is that an MCP call is a web request, so instead of
 * running to the end like the console does, a call starts steps only while
 * its time budget lasts, then saves the next step and its jdata under a
 * resume token. continue_stageit_* picks up from there.
 *
 * Where each operation runs, as StageIt's admin runs it:
 *   Deploy         live administrator/, live StageIt options
 *   Sync (push)    the STAGE's administrator/, the stage's options
 *                  (stgAjaxSync: ../ = stage, ../../ = live)
 *   Remove         live administrator/, live options; the optimized class
 *                  unless switched off, as StageItController::remove() picks
 *   RestoreBackup  the STAGE's administrator/, as the administrator client:
 *                  stgAjaxRestoreBackup refuses unless stageIt::_isLive() says
 *                  "stage", and _isLive() only reads the folder that way for
 *                  the administrator client.
 *
 * Step names are limited to the ones StageIt's controller lets each task run
 * (controller.php $steps), so a resume token can't call anything else.
 *
 * Requires the using class to also use StageItBootTrait.
 */
trait OperationRunTrait
{
	/**
	 * 'no_pause_from': once this step is reached the call runs to the end,
	 * whatever the budget. A push copies the stage's files over live's in
	 * syncLiveFiles, the stage's configuration.php among them (stage prefix,
	 * live_site = the stage folder), and only finaliseSync writes live's
	 * values back. In between, live's own API, which these MCP calls come in
	 * through, answers 404. StageIt's admin never sees that window because it
	 * pushes from the stage's admin, and its CLI because it is one process.
	 * Seen on the sandbox 2026-11-03: the call after syncLiveFiles got a 404.
	 * A restore replaces live's files and database the same way.
	 *
	 * pruneBackups only comes when StageIt's Keep Backups option is set (6.7.0+):
	 * finaliseSync hands over to it to delete the backups beyond that number.
	 *
	 * @var array<string, array{steps: string[], where: string, label: string, no_pause_from: ?string}>
	 */
	private static array $STAGEIT_OPS = [
		'Deploy'        => ['steps' => ['init', 'buildStgMap', 'syncStgFiles', 'buildFileMap', 'copyFiles', 'cloneData', 'finaliseStage'], 'where' => 'live', 'label' => 'build', 'no_pause_from' => null],
		'Sync'          => ['steps' => ['init', 'buildStgMap', 'backupFiles', 'backupDb', 'checkBackup', 'prepLiveFiles', 'syncLiveFiles', 'syncLiveData', 'finaliseSync', 'pruneBackups'], 'where' => 'stage', 'label' => 'push', 'no_pause_from' => 'syncLiveFiles'],
		'Remove'        => ['steps' => ['init', 'removeFiles', 'removeDirectories', 'rmDb'], 'where' => 'live', 'label' => 'remove', 'no_pause_from' => null],
		'RestoreBackup' => ['steps' => ['init', 'buildBkMap', 'prepLive', 'restoreFiles', 'restoreDb', 'finaliseRestore'], 'where' => 'stage', 'label' => 'restore', 'no_pause_from' => 'restoreFiles'],
	];

	/** A step that repeats with identical state this many times is stuck (StageItCli::STALL_LIMIT). */
	private static int $STAGEIT_STALL_LIMIT = 300;

	/** An MCP operation left unfinished for longer than this no longer blocks a new one. */
	private static int $STAGEIT_STATE_STALE = 7200;

	/**
	 * @param 'Deploy'|'Sync'|'Remove'|'RestoreBackup' $op
	 * @param 'start'|'continue' $mode
	 * @param array<string,mixed> $arguments
	 */
	protected function runOperation(string $op, string $mode, array $arguments, ?User $actor = null): ToolResult
	{
		if (($refusal = $this->stageitRefusal($actor, true)) !== null) {
			return $refusal;
		}

		if (!$this->ensureStageItLoaded()) {
			return $this->notInstalledError();
		}

		if (!$this->stageitHasCliMode()) {
			return $this->cliModeMissingError();
		}

		$cli = $this->stageitCli();

		if ($cli === null) {
			return $this->cliHelperMissingError();
		}

		$def      = self::$STAGEIT_OPS[$op];
		$budget   = $this->resolveTimeBudget(isset($arguments['time_budget']) ? (int) $arguments['time_budget'] : null);
		$warnings = [];
		$who      = $actor !== null ? $actor->username . ' (user ' . (int) $actor->id . ')' : 'an MCP client';

		if ($mode === 'continue') {
			$token = (string) ($arguments['resume_token'] ?? '');
			$state = $this->loadOpState($token);

			if ($state === null) {
				return ToolResult::error('Unknown or expired resume_token. Check get_stageit_status before starting a fresh operation.');
			}

			if (($state['op'] ?? '') !== $op) {
				return ToolResult::error('That token belongs to a different operation (' . ($state['op'] ?? '?') . '). Use continue_stageit_'
					. $this->opToolSuffix((string) ($state['op'] ?? '')) . ' instead.');
			}
		} else {
			if (($busy = $this->activeOpState()) !== null) {
				return $this->stageitJson([
					'ok'    => false,
					'error' => 'Another StageIt ' . self::$STAGEIT_OPS[$busy['op']]['label'] . ' started through MCP at ' . date('Y-m-d H:i:s', (int) $busy['created'])
						. ' has not finished. Finish it with continue_stageit_' . $this->opToolSuffix($busy['op']) . ' (its resume token was in that call\'s result) '
						. 'before starting another; an MCP operation left alone for ' . (self::$STAGEIT_STATE_STALE / 3600) . ' hours stops blocking.',
				], true);
			}

			[$errors, $warnings, $jdata] = $this->startChecks($op, $cli, $arguments);

			if ($errors !== []) {
				return $this->stageitJson(['ok' => false, 'op' => $op, 'blocked_by' => $errors, 'warnings' => $warnings, 'done' => false], true);
			}

			$token = bin2hex(random_bytes(16));
			$state = [
				'op'      => $op,
				'created' => time(),
				// A push can run without a backup: the report only names one that isn't among these.
				'backups_before' => $op === 'Sync' ? array_column($this->stageitBackups(), 'path') : [],
				'by'      => $who,
				'action'  => 'init',
				'jdata'   => $jdata,
				'sig'     => null,
				'repeats' => 0,
				'steps'   => 0,
			];

			// The Build dialog's "Let StageIt adjust RewriteBase" choice (GitHub addons-free #22).
			if ($op === 'Deploy') {
				$state['rewritebase'] = $this->rewriteBasePlan($cli, $arguments);

				if ($state['rewritebase']['note'] !== null) {
					$warnings[] = $state['rewritebase']['note'];
				}
			}

			\vbLog::_audit('MCP: stageit ' . $def['label'] . ' started by ' . $who);
		}

		if (!$cli->lock()) {
			return ToolResult::error('Another StageIt command is running on this site right now. Try again when it has finished.');
		}

		$run = $this->runStepsForBudget($op, $cli, $state, $budget);

		$response = [
			'ok'        => $run['error'] === null,
			'op'        => $op,
			'done'      => $run['done'],
			'progress'  => $run['progress'],
			'msg'       => $run['msg'] !== '' ? $run['msg'] : ($run['done'] ? 'Finished.' : 'In progress.'),
			'steps_run' => $run['steps_run'],
			'elapsed'   => $run['elapsed'],
			'budget'    => $budget,
		];

		if ($warnings !== []) {
			$response['warnings'] = $warnings;
		}

		if ($run['error'] !== null) {
			$this->clearOpState($token);
			\vbLog::_audit('MCP: stageit ' . $def['label'] . ' FAILED at ' . $run['error']['step'] . ': ' . $run['error']['message']);
			\vbLog::_('ERROR: MCP stageit ' . $def['label'] . ' failed at ' . $run['error']['step'] . ': ' . $run['error']['message']);
			$shown                   = $this->stageitSafeError((string) $run['error']['message'], !empty($run['error']['db']), $actor);
			$response['error']       = $shown;
			$response['failed_step'] = $run['error']['step'];
			$response['note']        = 'StageIt stopped. The full error and stack trace are in StageIt\'s error log (com_stageit.log.php in the site\'s log folder). '
				. 'Run get_stageit_status to see what was left behind before trying again.';
			$this->saveLastOp(['op' => $op, 'by' => $state['by'] ?? $who, 'started' => date('c', (int) $state['created']), 'finished' => date('c'),
				'ok' => false, 'failed_step' => $run['error']['step'],
				// Read later by any account with StageIt's Manage right, so never the full database text.
				'error' => $this->stageitSafeError((string) $run['error']['message'], !empty($run['error']['db']), null)]);

			return $this->stageitJson($response, true);
		}

		if ($run['done']) {
			$this->clearOpState($token);
			$check = $this->verifyFinished($op, $cli, $state);
			$response['verified'] = $check;
			$this->saveLastOp(['op' => $op, 'by' => $state['by'] ?? $who, 'started' => date('c', (int) $state['created']), 'finished' => date('c'),
				'ok' => $check['ok'], 'problems' => $check['problems'], 'facts' => $check['facts']]);

			if ($check['ok']) {
				\vbLog::_audit('MCP: stageit ' . $def['label'] . ' finished OK');
			} else {
				\vbLog::_audit('MCP: stageit ' . $def['label'] . ' finished but ' . implode('; ', $check['problems']));
				$response['ok'] = false;

				return $this->stageitJson($response, true);
			}

			return $this->stageitJson($response);
		}

		$this->saveOpState($token, $state);
		$response['resume_token'] = $token;
		$response['next_step']    = $state['action'];
		$response['next_tool']    = 'continue_stageit_' . $this->opToolSuffix($op);
		$response['note']         = 'Not finished. Call ' . $response['next_tool'] . '({resume_token: "' . $token . '"}) until done is true.';

		return $this->stageitJson($response);
	}

	/**
	 * What must be true before an operation starts, plus the first jdata.
	 *
	 * @return array{0: string[], 1: string[], 2: array<string,mixed>}
	 */
	private function startChecks(string $op, object $cli, array $arguments): array
	{
		$force = ($arguments['force'] ?? false) === true;

		switch ($op) {
			case 'Sync':
				[$errors, $warnings] = $this->stageitPushChecks($cli, $force, ($arguments['no_backup'] ?? false) === true);

				return [$errors, $warnings, []];

			case 'Remove':
				[$errors, $warnings] = $this->stageitRemoveChecks($cli, $force);

				return [$errors, $warnings, []];

			case 'Deploy':
				$errors   = [];
				$warnings = [];

				if ($cli->isInsideStage()) {
					return [['This is the staging copy. Run StageIt from the live site.'], [], []];
				}

				// Building over a stage replaces it. Same rule as removing one:
				// don't throw away work that never reached live.
				if ($cli->stageExists() && !$cli->pushCompletedSinceBuild()) {
					$msg = 'A staging copy already exists (built ' . ($cli->stageBuiltAt() ? date('Y-m-d H:i:s', (int) $cli->stageBuiltAt()) : 'incompletely')
						. ') and has not been pushed to live since. Building again replaces it with a fresh copy of live.';

					if ($force) {
						$warnings[] = $msg . ' Rebuilding anyway because force was given: changes made on the stage will be lost.';
					} else {
						$errors[] = $msg . ' Push it first (sync_stageit), or pass force: true to rebuild anyway.';
					}
				}

				$unfinished = $cli->unfinishedOperations();

				if ($unfinished) {
					$msg = 'A previous StageIt operation did not finish (' . implode(', ', $unfinished) . ').';

					if ($force) {
						$warnings[] = $msg . ' Continuing because force was given.';
					} else {
						$errors[] = $msg . ' Check the StageIt log, then call again with force: true to continue anyway.';
					}
				}

				foreach ($cli->systemChecks() as $check) {
					if (!$check['ok']) {
						$errors[] = $check['label'] . ': ' . $check['detail'];
					}
				}

				return [$errors, $warnings, []];

			case 'RestoreBackup':
				$name = (string) ($arguments['backup_name'] ?? '');

				if ($name === '' || $name !== basename($name) || str_contains($name, '..') || str_contains($name, '\\')) {
					return [['backup_name must be a plain folder name from list_stageit_backups.'], [], []];
				}

				// Only a finished backup on StageIt's own list, that StageIt's own rule
				// (stgBackupDir::safe(), or _safeBackupFolder() before 6.7.0) accepts.
				// StageIt checks the folder again at every step.
				[$backup, $why] = $this->stageitFindBackup($name);

				if ($backup === null) {
					return [[$why], [], []];
				}

				if (!$cli->stageExists()) {
					return [['StageIt restores a backup from inside the staging copy, and there is no staging copy. Build one first (deploy_stageit).'], [], []];
				}

				// stgAjaxRestoreBackup reads the folder from jdata, as the admin page
				// sends it: a full path since 6.7.0 (it can be outside the website),
				// before that relative to the stage's administrator/ folder.
				return [[], [], ['folder' => $this->stageitHasBackupDir() ? $backup['safe'] : '../../stgbackups/' . $backup['name']]];
		}

		return [['Unknown operation ' . $op], [], []];
	}

	/**
	 * StageItCli::runSteps(), stopping before a step that would start after
	 * the budget. Updates $state in place for the next call.
	 *
	 * @return array{done: bool, progress: int, msg: string, steps_run: string[], elapsed: float, error: ?array{step: string, message: string}}
	 */
	private function runStepsForBudget(string $op, object $cli, array &$state, int $budget): array
	{
		$def     = self::$STAGEIT_OPS[$op];
		$started = microtime(true);
		$out    = ['done' => false, 'progress' => 0, 'msg' => '', 'steps_run' => [], 'elapsed' => 0.0, 'error' => null];
		$cwd     = $def['where'] === 'stage' ? $cli->stageRoot() . '/administrator' : JPATH_ADMINISTRATOR;

		if (!is_dir($cwd)) {
			$out['error'] = ['step' => (string) $state['action'], 'message' => 'Folder not found: ' . $cwd];

			return $out;
		}

		$ran = [];

		@set_time_limit(0);
		@ignore_user_abort(true);

		// Core handles JSON-RPC batches, so later tools in this request inherit
		// whatever the run leaves behind: put it all back afterwards.
		$savedGlobals = $this->saveRunGlobals();

		// A push copies the stage's StageIt over live's part-way through, and a
		// restore the backup's, which can be an older one without these files:
		// load every class the run needs before that happens (StageItCli::preload()).
		foreach (['vbJson', 'vbAjax', 'vbFiles', 'vbLog', 'vbParams', 'vbDb', 'vbAssist', 'vbCliStep', 'stgAjaxSync', 'stgAjaxDeploy', 'stgAjaxRemove',
			'stgAjaxRemoveOptimized', 'stgAjaxRestoreBackup', 'stgFilemanFix', 'stgAkeebaBypass', 'stgStats', 'stgRobots',
			'stgBackupDir', 'stgStageDir', 'stgStageAddress', 'stgCopyRules', 'stgHostBlocks', 'stgAkeebaFolders', 'stgAkeebaStage', 'stgNotCopied'] as $preload) {
			class_exists($preload);
		}

		if ($def['where'] === 'stage') {
			$cli->useStageParams();
		} else {
			$cli->useLiveParams();
		}

		$class = 'stgAjax' . $op;

		if ($op === 'Remove') {
			$config = \vbParams::_getParams();
			$class  = (!isset($config->enable_optimized_removal) || $config->enable_optimized_removal) && class_exists('stgAjaxRemoveOptimized')
				? 'stgAjaxRemoveOptimized' : 'stgAjaxRemove';
		}

		$oldCwd = getcwd();

		// StageIt's "../" paths mean the site root only from this folder. From
		// anywhere else they point at the wrong site, so never start a step.
		if (!@chdir($cwd)) {
			$this->restoreRunGlobals($savedGlobals);
			$cli->useLiveParams();
			$out['error'] = ['step' => (string) $state['action'], 'message' => 'Could not change to ' . $cwd];

			return $out;
		}

		$_GET['task'] = $op;
		\vbJson::$cli = true;

		try {
			while (true) {
				$action = (string) $state['action'];

				if (!\in_array($action, $def['steps'], true)) {
					$out['error'] = ['step' => $action, 'message' => 'StageIt has no "' . $action . '" step for this operation.'];
					break;
				}

				$noPause = $def['no_pause_from'] !== null
					&& array_search($action, $def['steps'], true) >= array_search($def['no_pause_from'], $def['steps'], true);

				if ($ran !== [] && !$noPause && microtime(true) - $started >= $budget) {
					break;
				}

				\vbJson::_cliBeginStep(\is_array($state['jdata']) ? $state['jdata'] : []);
				$_GET['action']   = $action;

				// What stageit.js adds to the build's first request when the RewriteBase box is ticked:
				// init leaves a marker that finaliseStage reads (stgAjaxDeploy::_handleHtaccessFix()).
				unset($_GET['rewritebase_fix']);

				if ($op === 'Deploy' && $action === 'init' && !empty($state['rewritebase']['fix'])) {
					$_GET['rewritebase_fix'] = '1';
				}

				$GLOBALS['start'] = microtime(true);
				$vars             = null;

				try {
					$runStep = static function () use ($class, $action): void {
						$step = new $class();
						$step->$action();
					};

					if ($op === 'RestoreBackup') {
						$this->asAdministratorClient($runStep);
					} else {
						$runStep();
					}
				} catch (\vbCliStep $signal) {
					$vars = $signal->vars;
				} catch (\Throwable $e) {
					$out['error'] = ['step' => $action, 'message' => $e->getMessage(), 'db' => $this->stageitIsDbError($e)];
					break;
				}

				$ran[] = $action;
				$state['steps']++;

				if ($vars === null) {
					$out['error'] = ['step' => $action, 'message' => 'The step ended without reporting a result.'];
					break;
				}

				if (!empty($vars['error'])) {
					$short        = preg_replace('/^StageIt Error:\s*/', '', explode("\n\nStack Trace:", (string) $vars['error'])[0]);
					$out['error'] = ['step' => $action, 'message' => trim((string) $short)];
					break;
				}

				$out['progress'] = (int) round((float) $vars['progress']);
				$out['msg']      = trim(html_entity_decode(strip_tags((string) $vars['msg']), ENT_QUOTES));
				$next            = (string) $vars['action'];

				if ($out['progress'] >= 100 || $next === '0') {
					$out['done'] = true;
					break;
				}

				if ($next === '') {
					$out['error'] = ['step' => $action, 'message' => 'The step did not say what to do next.'];
					break;
				}

				$jdata = \is_array($vars['jdata']) ? $vars['jdata'] : [];
				$sig   = md5($next . json_encode($jdata));

				if ($sig === $state['sig']) {
					if (++$state['repeats'] >= self::$STAGEIT_STALL_LIMIT) {
						$out['error'] = ['step' => $next, 'message' => 'No progress after ' . self::$STAGEIT_STALL_LIMIT . ' attempts; check the StageIt log.'];
						break;
					}
				} else {
					$state['sig']     = $sig;
					$state['repeats'] = 0;
				}

				$state['action'] = $next;
				$state['jdata']  = $jdata;
			}
		} finally {
			\vbJson::$cli = false;

			if ($oldCwd !== false) {
				@chdir($oldCwd);
			}

			$cli->useLiveParams();
			$this->restoreRunGlobals($savedGlobals);
		}

		$out['steps_run'] = $ran;
		$out['elapsed']   = round(microtime(true) - $started, 3);

		return $out;
	}

	/**
	 * What a run changes for the rest of the request: the superglobals StageIt
	 * reads its step from, $GLOBALS['start'], the error settings vbAjax sets
	 * when it loads, the connection's foreign_key_checks if a step stops between
	 * turning them off and on, and the sql_mode StageIt sets before every statement.
	 *
	 * @return array<string,mixed>
	 */
	private function saveRunGlobals(): array
	{
		$saved = [
			'get'        => $_GET,
			'post'       => $_POST,
			'has_start'  => \array_key_exists('start', $GLOBALS),
			'start'      => $GLOBALS['start'] ?? null,
			'reporting'  => error_reporting(),
			'display'    => ini_get('display_errors'),
			'key_checks' => null,
			'sql_mode'   => null,
		];

		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);
			$saved['key_checks'] = (int) $db->setQuery('SELECT @@SESSION.foreign_key_checks')->loadResult();
			$saved['sql_mode']   = (string) $db->setQuery('SELECT @@SESSION.sql_mode')->loadResult();
		} catch (\Throwable $e) {
			// Nothing to put back then.
		}

		return $saved;
	}

	/** @param array<string,mixed> $saved From saveRunGlobals(). */
	private function restoreRunGlobals(array $saved): void
	{
		$_GET  = $saved['get'];
		$_POST = $saved['post'];

		if ($saved['has_start']) {
			$GLOBALS['start'] = $saved['start'];
		} else {
			unset($GLOBALS['start']);
		}

		error_reporting($saved['reporting']);

		if ($saved['display'] !== false) {
			@ini_set('display_errors', (string) $saved['display']);
		}

		if ($saved['key_checks'] !== null) {
			try {
				$db = Factory::getContainer()->get(DatabaseInterface::class);
				$db->setQuery('SET foreign_key_checks = ' . (int) $saved['key_checks'])->execute();
				$db->setQuery('SET SESSION sql_mode = ' . $db->quote((string) $saved['sql_mode']))->execute();
			} catch (\Throwable $e) {
				// The connection is gone, and the setting with it.
			}
		}
	}

	/**
	 * After a finished run, check the end state the admin buttons leave,
	 * as `stageit:remove` does after removing.
	 *
	 * @return array{ok: bool, problems: string[], facts: array<string,mixed>}
	 */
	private function verifyFinished(string $op, object $cli, array $state): array
	{
		$problems = [];
		$facts    = [];

		switch ($op) {
			case 'Deploy':
				$facts = [
					'stage_complete' => $cli->stageComplete(),
					'stage_dbprefix' => $cli->stageConfigValue('dbprefix'),
					'stg_tables'     => \count($cli->stgTables()),
				];

				if (!$facts['stage_complete']) {
					$problems[] = 'the staging copy has no configuration.php';
				}

				if ($facts['stage_dbprefix'] !== \stageIt::_getStgPrefix() . $cli->livePrefix()) {
					$problems[] = 'the staging copy\'s database prefix is "' . $facts['stage_dbprefix'] . '"';
				}

				if ($facts['stg_tables'] === 0) {
					$problems[] = 'no ' . \stageIt::_getStgPrefix() . ' tables were created';
				}

				if ($facts['stage_complete']) {
					[$facts['rewritebase'], $rbProblem] = $this->rewriteBaseOutcome($cli, $state['rewritebase'] ?? null);

					if ($rbProblem !== null) {
						$problems[] = $rbProblem;
					}

					[$facts['inner_page'], $pageProblem] = $this->checkStageInnerPage($cli);

					if ($pageProblem !== null) {
						$problems[] = $pageProblem;
					}
				}
				break;

			case 'Sync':
				$push    = $cli->lastPush();
				$made    = array_values(array_diff(array_column($this->stageitBackups(), 'path'), (array) ($state['backups_before'] ?? [])));
				$facts   = [
					'last_push'     => $push !== null ? date('c', (int) $push['time']) : null,
					'live_dbprefix' => $cli->liveConfigValue('dbprefix'),
					// Only the backup this push made, never an older one.
					'backup'        => $made ? $this->stageitShortPath($made[0]) : null,
				];

				if ($push === null || (int) $push['time'] < (int) $state['created']) {
					$problems[] = 'StageIt did not record the push as completed (' . $this->stageitShortPath($this->stageitBackupRoot()) . '/last-push.php)';
				}

				if ($facts['live_dbprefix'] !== $cli->livePrefix()) {
					$problems[] = 'live\'s configuration.php now has database prefix "' . $facts['live_dbprefix'] . '"';
				}
				break;

			case 'Remove':
				$facts = ['stage_folder_left' => is_dir($cli->stageRoot()), 'stg_tables_left' => \count($cli->stgTables())];

				if ($facts['stage_folder_left']) {
					$problems[] = $cli->stageRoot() . '/ still exists';
				}

				if ($facts['stg_tables_left'] > 0) {
					$problems[] = $facts['stg_tables_left'] . ' ' . \stageIt::_getStgPrefix() . ' tables remain';
				}
				break;
		}

		return ['ok' => $problems === [], 'problems' => $problems, 'facts' => $facts];
	}

	// -----------------------------------------------------------------------
	// RewriteBase of the staging copy (GitHub addons-free #22)
	// -----------------------------------------------------------------------

	/**
	 * Whether this build should point the copy's RewriteBase at the staging
	 * folder. StageIt's admin decides it in the Build dialog: its Options
	 * preference "fix" (always) / "skip" (never) / "ask" (the dialog's box).
	 * An MCP call can't show the box, so "ask" means fix, as the box is meant
	 * for exactly this case; fix_rewritebase overrides "ask" and "skip".
	 *
	 * @return array{live: ?string, expected: ?string, preference: string, own_address: bool, fix: bool, asked: ?bool, note: ?string}
	 */
	private function rewriteBasePlan(object $cli, array $arguments): array
	{
		$cli->useLiveParams();
		$config     = \vbParams::_getParams();
		$preference = (string) ($config->htaccess_rewritebase_preference ?? 'ask');
		$asked      = \array_key_exists('fix_rewritebase', $arguments) ? $arguments['fix_rewritebase'] === true : null;
		$live       = $this->readRewriteBase(rtrim($cli->liveRoot(), '/\\') . '/.htaccess');
		$ownAddress = class_exists('stgStageAddress') && method_exists('stgStageAddress', 'url') && \stgStageAddress::url() !== '';
		$expected   = $live !== null ? $live . rtrim((string) \stageIt::_getStgFolder(), '/') . '/' : null;

		$fix = $live !== null && !$ownAddress && match (true) {
			$preference === 'fix' => true,
			$asked !== null       => $asked,
			default               => $preference !== 'skip',
		};

		$note = null;

		if ($live !== null && !$ownAddress && !$fix) {
			$note = 'The live .htaccess sets "RewriteBase ' . $live . '" and this build leaves the copy\'s RewriteBase as it is ('
				. ($asked === false ? 'fix_rewritebase is false' : 'StageIt\'s Options say never adjust it')
				. '), so the copy\'s inner pages will probably give 404. Pass fix_rewritebase: true to have it set to "' . $expected . '".';
		} elseif ($live !== null && !$ownAddress && $asked === false && $preference === 'fix') {
			$note = 'fix_rewritebase is false, but StageIt\'s Options say always adjust RewriteBase, so StageIt sets the copy\'s to "' . $expected . '" anyway.';
		}

		return ['live' => $live, 'expected' => $expected, 'preference' => $preference, 'own_address' => $ownAddress, 'fix' => $fix, 'asked' => $asked, 'note' => $note];
	}

	/** The first uncommented RewriteBase in an .htaccess, normalised to "/…/" (as stgHtaccessFix reads it), or null. */
	private function readRewriteBase(string $file): ?string
	{
		if (!is_file($file) || !is_readable($file)) {
			return null;
		}

		foreach (preg_split('/\r\n|\r|\n/', (string) file_get_contents($file)) as $line) {
			$line = trim($line);

			if ($line !== '' && $line[0] !== '#' && preg_match('/^RewriteBase\s+(\S+)\s*$/i', $line, $m)) {
				return '/' . trim($m[1], '/') . ($m[1] === '/' ? '' : '/');
			}
		}

		return null;
	}

	/**
	 * After the build: what the copy's RewriteBase is. If this build was meant
	 * to fix it and StageIt didn't (its "never" preference, or a StageIt
	 * without the runtime choice), apply StageIt's own stgHtaccessFix to the copy.
	 *
	 * @return array{0: array<string,mixed>, 1: ?string} facts, problem
	 */
	private function rewriteBaseOutcome(object $cli, ?array $plan): array
	{
		if ($plan === null || $plan['live'] === null) {
			return [['live' => null, 'note' => 'The live .htaccess sets no RewriteBase, so there was nothing to adjust.'], null];
		}

		$stageFile = rtrim($cli->stageRoot(), '/\\') . '/.htaccess';
		$stage     = $this->readRewriteBase($stageFile);
		$facts     = ['live' => $plan['live'], 'stage' => $stage, 'expected' => $plan['expected'], 'preference' => $plan['preference'], 'own_address' => $plan['own_address']];

		if ($plan['own_address']) {
			$facts['note'] = 'The stage has its own address, so its RewriteBase stays "' . $plan['live'] . '" (StageIt does the same).';

			return [$facts, null];
		}

		if ($plan['fix'] && $stage !== $plan['expected'] && $stage !== null && class_exists('stgHtaccessFix') && method_exists('stgHtaccessFix', '_apply')) {
			$cli->useLiveParams();
			\stgHtaccessFix::_apply();
			$stage             = $this->readRewriteBase($stageFile);
			$facts['stage']    = $stage;
			$facts['fixed_by'] = 'MCP for StageIt, with StageIt\'s own stgHtaccessFix';
		}

		$facts['adjusted'] = $stage === $plan['expected'];

		if ($plan['fix'] && $stage !== $plan['expected']) {
			return [$facts, 'the copy\'s .htaccess has "RewriteBase ' . ($stage ?? '(none)') . '", not "' . $plan['expected'] . '", so its inner pages may give 404'];
		}

		if (!$plan['fix']) {
			$facts['note'] = $plan['note'];
		}

		return [$facts, null];
	}

	/**
	 * Fetch one inner page (a published public menu item) of the copy, and the
	 * same page on live for comparison. Only a 404 on the copy where live gives
	 * 200 counts as a problem: a server that can't call itself, or a stage
	 * behind a login, is reported but not failed.
	 *
	 * @return array{0: array<string,mixed>, 1: ?string} facts, problem
	 */
	private function checkStageInnerPage(object $cli): array
	{
		try {
			$app = Factory::getApplication();

			if (!(int) $app->get('sef', 1) || !(int) $app->get('sef_rewrite', 0)) {
				return [['checked' => false, 'note' => 'URL rewriting is off in Global Configuration (pages go through index.php), so the copy\'s pages don\'t depend on RewriteBase.'], null];
			}

			// The first few public menu items: one may redirect (a login page, a menu alias), so the check uses the first that opens on live.
			$db    = Factory::getContainer()->get(DatabaseInterface::class);
			$paths = $db->setQuery(
				$db->getQuery(true)
					->select($db->quoteName('path'))
					->from($db->quoteName('#__menu'))
					->where($db->quoteName('client_id') . ' = 0')
					->where($db->quoteName('published') . ' = 1')
					->where($db->quoteName('home') . ' = 0')
					->where($db->quoteName('access') . ' = 1')
					->where($db->quoteName('type') . ' = ' . $db->quote('component'))
					->where($db->quoteName('language') . ' = ' . $db->quote('*'))
					->where($db->quoteName('path') . ' <> ' . $db->quote(''))
					->order($db->quoteName('lft') . ' ASC'),
				0,
				3
			)->loadColumn();

			if (!$paths) {
				return [['checked' => false, 'note' => 'No published public menu item to fetch.'], null];
			}

			$ownAddress = class_exists('stgStageAddress') && method_exists('stgStageAddress', 'url') ? (string) \stgStageAddress::url() : '';
			$liveBase   = rtrim(\Joomla\CMS\Uri\Uri::root(), '/') . '/';
			$stageBase  = $ownAddress !== '' ? $ownAddress . '/' : $liveBase . rtrim((string) \stageIt::_getStgFolder(), '/') . '/';

			// With live_site empty, Uri::root() takes its host (and port) from this request's Host header, and a stage
			// with its own address names any host. Every connection goes to the address and port this request arrived
			// on (CONNECT_TO with an empty host and port matches them all), with no redirects, so the check can only
			// call this server.
			$serverAddr = (string) ($_SERVER['SERVER_ADDR'] ?? '');
			$serverPort = (int) ($_SERVER['SERVER_PORT'] ?? 0);
			$hostsOk    = true;

			foreach ([$liveBase, $stageBase] as $base) {
				$hostsOk = $hostsOk && \in_array(parse_url($base, PHP_URL_SCHEME), ['http', 'https'], true)
					&& preg_match('/^[A-Za-z0-9.-]+$/', (string) parse_url($base, PHP_URL_HOST));
			}

			if (!$hostsOk || !filter_var($serverAddr, FILTER_VALIDATE_IP) || $serverPort < 1 || $serverPort > 65535 || !\defined('CURLOPT_CONNECT_TO') || !\function_exists('curl_init')) {
				return [['checked' => false, 'note' => 'The inner-page check needs cURL, the server\'s own address and a plain host name, so it was skipped. Open the stage URL to check it.'], null];
			}

			$http   = (new \Joomla\Http\HttpFactory())->getHttp([
				'follow_location' => false,
				'transport.curl'  => [
					\CURLOPT_CONNECT_TO => ['::' . (str_contains($serverAddr, ':') ? '[' . $serverAddr . ']' : $serverAddr) . ':' . $serverPort],
				] + (\defined('CURLOPT_PROTOCOLS_STR') ? [\CURLOPT_PROTOCOLS_STR => 'http,https'] : [\CURLOPT_PROTOCOLS => \CURLPROTO_HTTP | \CURLPROTO_HTTPS]),
			], 'curl');
			$status = static function (string $url) use ($http): ?int {
				try {
					return (int) $http->get($url, ['User-Agent' => 'MCP for StageIt post-build check'], 4)->getStatusCode();
				} catch (\Throwable $e) {
					return null;
				}
			};

			foreach ($paths as $path) {
				$route = implode('/', array_map('rawurlencode', explode('/', (string) $path)));
				$facts = ['checked' => true, 'live_url' => $liveBase . $route, 'live_status' => $status($liveBase . $route), 'stage_url' => $stageBase . $route];

				if ($facts['live_status'] === 200 || $facts['live_status'] === null) {
					break;
				}
			}

			$facts['stage_status'] = $status($facts['stage_url']);

			if ($facts['stage_status'] === null || $facts['live_status'] === null) {
				$facts['note'] = 'The site could not fetch its own pages from the server (common on local or firewalled servers). Open the stage URL to check it.';
			} elseif ($facts['live_status'] >= 300 && $facts['live_status'] < 400) {
				$facts['note'] = 'Live\'s page answered with a redirect, which this check doesn\'t follow, so it couldn\'t compare the two. Open the stage URL to check it.';
			} elseif ($facts['stage_status'] === 404 && $facts['live_status'] === 200) {
				return [$facts, 'an inner page of the copy gives 404 (' . $facts['stage_url'] . ') while live\'s gives 200: check the copy\'s .htaccess RewriteBase'];
			}

			return [$facts, null];
		} catch (\Throwable $e) {
			return [['checked' => false, 'note' => 'The inner-page check could not run.'], null];
		}
	}

	/**
	 * Run $fn with an AdministratorApplication as the global application, so
	 * StageIt's stageIt::_isAdmin() is true and _isLive() reads the folder as
	 * the admin page does. Only the restore needs it.
	 */
	private function asAdministratorClient(callable $fn): void
	{
		$original = Factory::$application;
		$level    = ob_get_level();

		try {
			$container = Factory::getContainer();
			$admin     = new \Joomla\CMS\Application\AdministratorApplication($original->getInput(), $container->get('config'), null, $container);
			$admin->setDispatcher($container->get(\Joomla\Event\DispatcherInterface::class));
			$admin->setSession($container->get(\Joomla\Session\SessionInterface::class));
			$admin->loadIdentity($original->getIdentity());
			Factory::$application = $admin;

			$fn();
		} finally {
			Factory::$application = $original;

			while (ob_get_level() > $level) {
				ob_end_clean();
			}
		}
	}

	private function opToolSuffix(string $op): string
	{
		return $op === 'RestoreBackup' ? 'restore' : strtolower($op);
	}

	// -----------------------------------------------------------------------
	// Resume state, between MCP calls
	// -----------------------------------------------------------------------

	private function stateFilePath(string $token): string
	{
		return JPATH_ADMINISTRATOR . '/logs/stageit_mcp_state_' . $token . '.php';
	}

	/** Saved as PHP with a die() guard, like StageIt's own last-push.php, in case the log folder is web-reachable. */
	private function saveOpState(string $token, array $state): void
	{
		$state['updated'] = time();
		@mkdir(\dirname($this->stateFilePath($token)), 0755, true);
		file_put_contents($this->stateFilePath($token), "<?php die('Forbidden.'); ?>\n" . json_encode($state, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG));
	}

	private function loadOpState(string $token): ?array
	{
		if (!preg_match('/^[a-f0-9]{32}$/', $token) || !is_file($this->stateFilePath($token))) {
			return null;
		}

		$lines = explode("\n", (string) file_get_contents($this->stateFilePath($token)), 2);
		$state = json_decode($lines[1] ?? '', true);

		return \is_array($state) && isset($state['op'], $state['action'], self::$STAGEIT_OPS[$state['op']]) ? $state : null;
	}

	private function clearOpState(string $token): void
	{
		if (preg_match('/^[a-f0-9]{32}$/', $token)) {
			@unlink($this->stateFilePath($token));
		}
	}

	/** The newest unfinished MCP operation that is not stale, if any. */
	private function activeOpState(): ?array
	{
		$active = null;

		foreach ((array) glob(JPATH_ADMINISTRATOR . '/logs/stageit_mcp_state_*.php') as $file) {
			if (!preg_match('/stageit_mcp_state_([a-f0-9]{32})\.php$/', (string) $file, $m)) {
				continue;
			}

			$state = $this->loadOpState($m[1]);

			if ($state !== null && time() - (int) ($state['updated'] ?? $state['created']) < self::$STAGEIT_STATE_STALE
				&& ($active === null || (int) $state['created'] > (int) $active['created'])) {
				$active = $state;
			}
		}

		return $active;
	}
}
