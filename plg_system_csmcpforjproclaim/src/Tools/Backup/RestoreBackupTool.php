<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Backup;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\MaintenanceSupport;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use CWM\Component\Proclaim\Administrator\Helper\Cwmalias;
use CWM\Component\Proclaim\Administrator\Helper\CwmdbHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmmigrationHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmserverMigrationHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmtemplatemigrationHelper;
use CWM\Component\Proclaim\Administrator\Lib\Cwmassets;
use CWM\Component\Proclaim\Administrator\Lib\Cwmrestore;
use CWM\Component\Proclaim\Administrator\Lib\CwmscriptureMigration;
use CWM\Component\Proclaim\Administrator\Table\CwmtemplatecodeTable;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Backup & Restore → Import → "a backup on the server", the same sequence the
 * admin screen's JavaScript drives over CwmbackupController's AJAX tasks, run
 * in one call:
 *
 *   getImportInfoXHR   check it is a Proclaim dump; normaliseGeneratedColumns + splitSqlFast
 *   importBatchXHR     drop Proclaim's own tables (CwmdbHelper::getOwnObjects), run each
 *                      statement Cwmrestore::classifyStatement() allows
 *   postRestoreStepXHR the six data fixes
 *   finalizeImportXHR  schema reset + Joomla's database fix, alias index, AUTO_INCREMENTs,
 *                      Cwmassets::fixAllAssets(), template-code files, integrity check
 *
 * Only a file inside media/com_proclaim/backup can be restored: no uploads, no
 * paths, no URLs. A .sql.zip is read in memory (Proclaim's own server-side
 * restore reads the zip as text and refuses it).
 */
final class RestoreBackupTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;
	use BackupSupport;

	/** Refuse dumps bigger than this once unpacked; the admin screen batches those over many requests. */
	private const MAX_SQL_BYTES = 268435456;

	public function getName(): string { return 'restore_proclaim_backup'; }

	public function getDescription(): string
	{
		return 'Restore Proclaim from one of its own backups on the server (a name from list_proclaim_backups), like Backup & '
			. 'Restore → Import. WARNING: this DROPS every Proclaim table and replaces all messages, media files, teachers, '
			. 'series, servers, podcasts, templates and comments with the backup\'s, and also restores Proclaim\'s Options, its '
			. 'scheduled tasks and its custom permissions. Anything added since the backup is lost. Without confirm it checks the '
			. 'file and previews what it holds; confirm: true restores it, then runs Proclaim\'s post-restore repairs. Take '
			. 'create_proclaim_backup first. Super Users only; files outside Proclaim\'s backup folder are refused.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'file'    => ['type' => 'string', 'description' => 'Bare file name from list_proclaim_backups.'],
				'confirm' => $this->mtConfirmProperty('drop Proclaim\'s tables and restore this backup'),
			],
			'required'             => ['file'],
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
		// Replaces every Proclaim table, its Options and its permissions: Super Users only (Admin Center gate).
		$this->pcRequireSuperUser($actor, 'Restoring a Proclaim backup');

		$name = basename(trim((string) ($arguments['file'] ?? '')));
		$path = $this->bkResolve((string) ($arguments['file'] ?? ''));

		if (\function_exists('set_time_limit')) {
			@set_time_limit(900);
		}

		$sql = $this->readDump($path);

		// getImportInfoXHR() / Cwmrestore::installdb(): it must be a Proclaim dump, and not a pre-7 one.
		if (substr_count($sql, '#__bsms_studies') === 0) {
			throw new \InvalidArgumentException($name . ' is not a Proclaim backup (it has no #__bsms_studies table). Nothing was changed.');
		}

		$normalised = Cwmrestore::normaliseGeneratedColumns($sql);
		$queries    = Cwmrestore::splitSqlFast($normalised['sql']);
		unset($sql);

		foreach ($normalised['restore'] as $restore) {
			$queries[] = $restore;
		}

		$plan = ['allowed' => 0, 'preserved' => 0, 'session' => 0, 'rejected' => 0];
		$made = [];

		foreach ($queries as $query) {
			$query = trim((string) $query);

			if ($query === '' || $query[0] === '#') {
				continue;
			}

			$verdict = Cwmrestore::classifyStatement($query);
			$plan[$verdict] = ($plan[$verdict] ?? 0) + 1;

			if ($verdict === Cwmrestore::STATEMENT_ALLOWED && preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([#\w]+)`?/i', $query, $m)) {
				$made[] = $m[1];
			}
		}

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview'               => true,
				'file'                  => $name,
				'size_bytes'            => (int) filesize($path),
				'statements'            => $plan,
				'tables_in_backup'      => array_values(array_unique($made)),
				'tables_that_get_dropped' => array_column(CwmdbHelper::getOwnObjects(), 'name'),
				'current_counts'        => $this->counts(),
				'note'                  => 'Nothing was changed. "rejected" statements target tables outside Proclaim and are skipped, '
					. '"preserved" ones belong to the shared scripture library and are left alone. Restoring replaces everything '
					. 'counted above. Take create_proclaim_backup first, then call again with confirm: true.',
			]);
		}

		$db = $this->db;

		// importBatchXHR() batch 0: drop Proclaim's own tables first.
		foreach (CwmdbHelper::getOwnObjects() as $object) {
			$db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName($object['name']))->execute();
		}

		$executed = 0;
		$skipped  = 0;
		$errors   = [];

		foreach ($queries as $query) {
			$query = trim((string) $query);

			if ($query === '' || $query[0] === '#') {
				continue;
			}

			if (Cwmrestore::classifyStatement($query) !== Cwmrestore::STATEMENT_ALLOWED) {
				$skipped++;
				continue;
			}

			try {
				$db->setQuery($query)->execute();
				$executed++;
			} catch (\Throwable $e) {
				$errors[] = ['statement' => substr(preg_replace('/\s+/', ' ', $query) ?? '', 0, 160), 'error' => $this->exceptionTextForClient($e, $this->app()->getIdentity())];
			}
		}

		unset($queries);
		$steps = $this->postRestore();

		$this->pcTakeQueuedMessages();
		$this->mtLog('backup restored: ' . $name . ' (' . $executed . ' statements, ' . \count($errors) . ' failed)');

		return ToolResult::json([
			'file'                => $name,
			'statements_executed' => $executed,
			'statements_skipped'  => $skipped,
			'statements_failed'   => \count($errors),
			'errors'              => \array_slice($errors, 0, 20),
			'post_restore'        => $steps,
			'counts_now'          => $this->counts(),
			'success'             => $errors === [],
			'note'                => $errors === []
				? 'Restored. Media files themselves are not in a backup: check that the files the restored records point at exist on this server.'
				: 'Some statements failed after Proclaim\'s tables were dropped, so data may be missing. Restore again or restore a newer backup.',
		]);
	}

	/** The SQL text of a .sql file, or of the single .sql inside a .sql.zip, read without extracting to disk. */
	private function readDump(string $path): string
	{
		if (!str_ends_with(strtolower($path), '.zip')) {
			if (filesize($path) > self::MAX_SQL_BYTES) {
				throw new \RuntimeException('This backup is larger than 256 MB; restore it from Proclaim\'s Backup & Restore screen, which imports in batches.');
			}

			$sql = file_get_contents($path);

			if ($sql === false) {
				throw new \RuntimeException('The backup file could not be read.');
			}

			return $sql;
		}

		if (!class_exists(\ZipArchive::class)) {
			throw new \RuntimeException('PHP\'s zip extension is missing, so a .zip backup cannot be read here.');
		}

		$zip = new \ZipArchive();

		if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
			throw new \RuntimeException('The backup zip could not be opened.');
		}

		try {
			for ($i = 0; $i < $zip->numFiles; $i++) {
				$stat = $zip->statIndex($i);

				if (!\is_array($stat) || !str_ends_with(strtolower((string) $stat['name']), '.sql')) {
					continue;
				}

				if ((int) $stat['size'] > self::MAX_SQL_BYTES) {
					throw new \RuntimeException('This backup is larger than 256 MB once unzipped; restore it from Proclaim\'s Backup & Restore screen, which imports in batches.');
				}

				$sql = $zip->getFromIndex($i);

				if ($sql === false) {
					throw new \RuntimeException('The .sql file inside the zip could not be read.');
				}

				return $sql;
			}
		} finally {
			$zip->close();
		}

		throw new \InvalidArgumentException('The zip holds no .sql file, so it is not a Proclaim backup. Nothing was changed.');
	}

	/** postRestoreStepXHR (lines 806-828) then finalizeImportXHR (lines 898-940), each step on its own. */
	private function postRestore(): array
	{
		$steps = [];
		$run   = static function (string $label, callable $fn) use (&$steps): void {
			try {
				$result         = $fn();
				$steps[$label] = \is_int($result) || \is_bool($result) ? $result : 'done';
			} catch (\Throwable $e) {
				$steps[$label] = 'failed: ' . $e->getMessage();
			}
		};

		$run('fix teacher aliases', static fn () => CwmmigrationHelper::fixTeacherAliases());
		$run('populate study-teacher links', static fn () => CwmmigrationHelper::populateStudyTeachers());
		$run('migrate scripture references', static fn () => CwmscriptureMigration::migrate());
		$run('seed Bible translations', static fn () => CwmmigrationHelper::seedBibleTranslations());
		$run('fix media file legacy paths', static fn () => CwmmigrationHelper::fixMediafileLegacyPaths());
		$run('migrate template defaults', static fn () => (new CwmtemplatemigrationHelper())->migrateAll());
		$run('reset schema version and run Joomla database fix', fn () => $this->fixSchema());
		$run('correct AUTO_INCREMENT counters', static fn () => Cwmrestore::correctAutoIncrements());
		$run('fix permission assets', static fn () => Cwmassets::fixAllAssets());
		$run('recreate template-code layout files', fn () => $this->recreateTemplatecodes());

		try {
			$steps['integrity'] = Cwmrestore::verifyRestoreIntegrity();
		} catch (\Throwable $e) {
			$steps['integrity'] = 'failed: ' . $e->getMessage();
		}

		try {
			$steps['servers_needing_migration'] = CwmserverMigrationHelper::countPendingMigration();
		} catch (\Throwable) {
		}

		return $steps;
	}

	/** CwmbackupController::fixSchemaAfterRestore(), lines 969-1016. */
	private function fixSchema(): bool
	{
		$db  = $this->db;
		$cid = (int) $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName('extension_id'))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('element') . ' = ' . $db->quote('com_proclaim'))
				->where($db->quoteName('type') . ' = ' . $db->quote('component'))
		)->loadResult();

		if ($cid < 1) {
			return false;
		}

		$db->setQuery($db->getQuery(true)->delete($db->quoteName('#__schemas'))->where($db->quoteName('extension_id') . ' = :cid')->bind(':cid', $cid, ParameterType::INTEGER))->execute();
		$version = '0.0.0';
		$db->setQuery(
			$db->getQuery(true)
				->insert($db->quoteName('#__schemas'))
				->columns([$db->quoteName('extension_id'), $db->quoteName('version_id')])
				->values(':cid, :version')
				->bind(':cid', $cid, ParameterType::INTEGER)
				->bind(':version', $version)
		)->execute();

		$model = $this->app()->bootComponent('com_installer')->getMVCFactory()->createModel('Database', 'Administrator', ['ignore_request' => true]);
		$model->fix([$cid]);

		Cwmalias::reportRenames($db, Cwmalias::ensureAllUniqueAliases($db));

		return true;
	}

	/** CwmbackupController::recreateTemplatecodeFiles(), lines 1117-1194, through CwmtemplatecodeTable. */
	private function recreateTemplatecodes(): int
	{
		$created = 0;
		$records = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName(['id', 'type', 'filename', 'templatecode']))
				->from($this->db->quoteName('#__bsms_templatecode'))
				->where($this->db->quoteName('published') . ' = 1')
		)->loadObjectList();

		foreach ($records ?: [] as $record) {
			$type = (int) $record->type;

			if (
				!isset(CwmtemplatecodeTable::LAYOUT_DIRECTORIES[$type])
				|| CwmtemplatecodeTable::isShippedLayout($type, $record->filename)
				|| CwmtemplatecodeTable::layoutPathForRecord($type, $record->filename) === null
			) {
				continue;
			}

			if (CwmtemplatecodeTable::writeLayout($type, $record->filename, (string) $record->templatecode)) {
				$created++;
			}
		}

		return $created;
	}

	/** Rows per Proclaim table right now. */
	private function counts(): array
	{
		$out = [];

		foreach (CwmdbHelper::getOwnObjects() as $object) {
			try {
				$out[str_replace('#__bsms_', '', $object['name'])] = (int) $this->db->setQuery(
					$this->db->getQuery(true)->select('COUNT(*)')->from($this->db->quoteName($object['name']))
				)->loadResult();
			} catch (\Throwable) {
			}
		}

		return $out;
	}
}
