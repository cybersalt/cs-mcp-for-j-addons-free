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
use CWM\Component\Proclaim\Administrator\Helper\CwmdbHelper;
use Joomla\CMS\User\User;

/**
 * Admin Center → Convert, and the older migration tasks still on
 * CwmadminController:
 *
 *   convert_sermonspeaker  convertSermonSpeaker() → Cwmssconvert::convertSS()   (adds to Proclaim)
 *   convert_preachit       convertPreachIt()      → CwmpIconvert::convertPI()   (empties messages, teachers,
 *                                                  media files, podcasts, locations and series first)
 *   copy_tables            doimport() with oldprefix → copyTables() lines 759-802, reproduced
 *   reset_database         dbReset()              → CwmdbHelper::resetdb(): uninstall SQL, then install SQL
 *
 * import / export on the same controller are the server-file restore and the
 * backup export: restore_proclaim_backup and create_proclaim_backup.
 */
final class RunMigrationTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	private const TASKS = ['status', 'convert_sermonspeaker', 'convert_preachit', 'copy_tables', 'reset_database'];

	private const SS_TABLES = ['sermon_sermons', 'sermon_speakers', 'sermon_series'];
	private const PI_TABLES = ['pistudies', 'piteachers', 'piseries', 'pifilepath', 'pipodcast', 'picomments', 'piministry'];

	/** What convertPI() truncates before it imports. */
	private const PI_EMPTIES = ['#__bsms_studies', '#__bsms_teachers', '#__bsms_mediafiles', '#__bsms_podcast', '#__bsms_locations', '#__bsms_series'];

	private const PHRASE_REPLACE = 'REPLACE PROCLAIM DATA';
	private const PHRASE_RESET   = 'DELETE ALL PROCLAIM DATA';

	public function getName(): string { return 'run_proclaim_migration'; }

	public function getDescription(): string
	{
		return 'Proclaim\'s data migrations. task "status" (default) reports whether SermonSpeaker or PreachIt data, or Proclaim '
			. 'tables under another table prefix, exist. "convert_sermonspeaker" adds SermonSpeaker\'s sermons, speakers and series '
			. 'to Proclaim. "convert_preachit" FIRST EMPTIES Proclaim\'s messages, teachers, media files, podcasts, locations and '
			. 'series, then imports PreachIt. "copy_tables" REPLACES every Proclaim table with the copy under old_prefix. '
			. '"reset_database" DELETES ALL PROCLAIM DATA and recreates empty tables. All need confirm: true; the last three also '
			. 'need confirm_phrase ("' . self::PHRASE_REPLACE . '", or "' . self::PHRASE_RESET . '" for reset_database). Take '
			. 'create_proclaim_backup first. Tasks whose source tables are missing are refused. Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'task'           => ['type' => 'string', 'enum' => self::TASKS, 'default' => 'status'],
				'old_prefix'     => ['type' => 'string', 'description' => 'copy_tables: the other table prefix holding Proclaim tables, e.g. "jos_".'],
				'confirm'        => $this->mtConfirmProperty('run the migration'),
				'confirm_phrase' => ['type' => 'string', 'description' => 'convert_preachit / copy_tables: "' . self::PHRASE_REPLACE . '"; reset_database: "' . self::PHRASE_RESET . '".'],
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
		// CwmadminController::execute(): global core.admin (dbReset checks it again itself).
		$this->pcRequireSuperUser($actor, 'Proclaim\'s data migrations');

		$task   = (string) ($arguments['task'] ?? 'status');
		$tables = array_map('strtolower', $this->db->getTableList());
		$prefix = strtolower($this->db->getPrefix());

		if (!\in_array($task, self::TASKS, true)) {
			throw new \InvalidArgumentException('task must be one of ' . implode(', ', self::TASKS) . '.');
		}

		$missing = static fn (array $names): array => array_values(array_filter($names, static fn (string $t): bool => !\in_array($prefix . $t, $tables, true)));

		if ($task === 'status') {
			return ToolResult::json([
				'sermonspeaker' => ['tables_found' => $missing(self::SS_TABLES) === [], 'missing' => $missing(self::SS_TABLES), 'rows' => $this->rows(self::SS_TABLES, $tables, $prefix)],
				'preachit'      => ['tables_found' => $missing(self::PI_TABLES) === [], 'missing' => $missing(self::PI_TABLES), 'rows' => $this->rows(self::PI_TABLES, $tables, $prefix)],
				'other_prefixes_with_proclaim_tables' => $this->otherPrefixes($tables, $prefix),
				'proclaim_rows_now' => $this->rows(['bsms_studies', 'bsms_teachers', 'bsms_series', 'bsms_mediafiles'], $tables, $prefix),
			]);
		}

		$plan = match ($task) {
			'convert_sermonspeaker' => $this->requireTables($missing(self::SS_TABLES), 'SermonSpeaker') + [
				'adds' => $this->rows(self::SS_TABLES, $tables, $prefix),
				'note' => 'Adds a server record for this site plus SermonSpeaker\'s speakers, series and sermons; existing Proclaim data is kept.',
			],
			'convert_preachit' => $this->requireTables($missing(self::PI_TABLES), 'PreachIt') + [
				'empties_first' => $this->rows(array_map(static fn (string $t): string => substr($t, 3), self::PI_EMPTIES), $tables, $prefix),
				'imports'       => $this->rows(self::PI_TABLES, $tables, $prefix),
				'note'          => 'convertPI() TRUNCATES the Proclaim tables listed under empties_first, rewrites every server\'s path to this host, then imports PreachIt.',
			],
			'copy_tables'      => $this->planCopy((string) ($arguments['old_prefix'] ?? ''), $tables, $prefix),
			'reset_database'   => [
				'deletes' => $this->rows(array_map(static fn (array $o): string => substr((string) $o['name'], 3), CwmdbHelper::getObjects()), $tables, $prefix),
				'note'    => 'Runs Proclaim\'s uninstall SQL (drops every Proclaim table) and then its install SQL (empty tables with Proclaim\'s defaults). All messages, media records, teachers, series, servers, podcasts, templates and settings in those tables are gone.',
			],
		};

		$phrase = $task === 'reset_database' ? self::PHRASE_RESET : self::PHRASE_REPLACE;
		$needs  = \in_array($task, ['convert_preachit', 'copy_tables', 'reset_database'], true);

		if (!$this->mtConfirmed($arguments) || ($needs && ($arguments['confirm_phrase'] ?? '') !== $phrase)) {
			return ToolResult::json(['preview' => true, 'task' => $task] + $plan + [
				'to_run' => 'Nothing was changed. Take create_proclaim_backup first, then call again with confirm: true'
					. ($needs ? ' and confirm_phrase: "' . $phrase . '"' : '') . '.',
			]);
		}

		if (\function_exists('set_time_limit')) {
			@set_time_limit(900);
		}

		$result = match ($task) {
			'convert_sermonspeaker' => ['report' => $this->mtHtmlLines((new \CWM\Component\Proclaim\Administrator\Lib\Cwmssconvert())->convertSS())],
			'convert_preachit'      => (function (): array {
				// convertPI() still checks the form token itself.
				$this->mtSatisfyFormToken();

				return ['report' => $this->mtHtmlLines((new \CWM\Component\Proclaim\Administrator\Lib\CwmpIconvert())->convertPI())];
			})(),
			'copy_tables'           => $this->copyTables((string) $arguments['old_prefix'], $tables, $prefix),
			'reset_database'        => ['result' => CwmdbHelper::resetdb()],
		};

		$messages = $this->pcTakeQueuedMessages();
		$this->mtLog('data migration: ' . $task);

		return ToolResult::json(['task' => $task] + $result + [
			'messages'          => $messages,
			'proclaim_rows_now' => $this->rows(['bsms_studies', 'bsms_teachers', 'bsms_series', 'bsms_mediafiles'], array_map('strtolower', $this->db->getTableList()), $prefix),
			'next'              => 'Run check_proclaim_assets / fix_proclaim_assets and update_proclaim_aliases afterwards.',
		]);
	}

	private function requireTables(array $missing, string $source): array
	{
		if ($missing !== []) {
			throw new \RuntimeException($source . '\'s tables are not in this database (missing: ' . implode(', ', $missing) . '), so there is nothing to convert. Nothing was changed.');
		}

		return [];
	}

	/** name (without prefix) => row count, for the ones that exist. */
	private function rows(array $names, array $tables, string $prefix): array
	{
		$out = [];

		foreach ($names as $name) {
			if (!\in_array($prefix . $name, $tables, true)) {
				continue;
			}

			$out[$name] = (int) $this->db->setQuery($this->db->getQuery(true)->select('COUNT(*)')->from($this->db->quoteName('#__' . $name)))->loadResult();
		}

		return $out;
	}

	private function otherPrefixes(array $tables, string $prefix): array
	{
		$out = [];

		foreach ($tables as $table) {
			if (str_ends_with($table, 'bsms_studies') && $table !== $prefix . 'bsms_studies') {
				$out[] = substr($table, 0, -\strlen('bsms_studies'));
			}
		}

		return $out;
	}

	private function planCopy(string $oldPrefix, array $tables, string $prefix): array
	{
		$oldPrefix = strtolower(trim($oldPrefix));

		if (!preg_match('/^[a-z0-9_]{1,20}$/', $oldPrefix) || $oldPrefix === $prefix) {
			throw new \InvalidArgumentException('copy_tables needs old_prefix: another table prefix (letters, digits, underscore), not this site\'s own. task status lists the ones that hold Proclaim tables.');
		}

		$source = array_values(array_filter($tables, static fn (string $t): bool => str_starts_with($t, $oldPrefix . 'bsms_')));

		if ($source === []) {
			throw new \RuntimeException('There are no ' . $oldPrefix . 'bsms_* tables in this database, so there is nothing to copy. Nothing was changed.');
		}

		$replaces = [];

		foreach ($source as $table) {
			$replaces[] = ['from' => $table, 'to' => $prefix . substr($table, \strlen($oldPrefix)), 'exists_now' => \in_array($prefix . substr($table, \strlen($oldPrefix)), $tables, true)];
		}

		return ['copies' => $replaces, 'note' => 'Each target table is DROPPED and recreated as a copy of the old one (structure and rows). No schema fix runs afterwards, as in Proclaim.'];
	}

	/** CwmadminController::copyTables(), lines 768-801 (anchored prefix match instead of substr_count). */
	private function copyTables(string $oldPrefix, array $tables, string $prefix): array
	{
		$plan   = $this->planCopy($oldPrefix, $tables, $prefix);
		$db     = $this->db;
		$copied = [];

		foreach ($plan['copies'] as $copy) {
			$db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName($copy['to']))->execute();
			$db->setQuery('CREATE TABLE ' . $db->quoteName($copy['to']) . ' LIKE ' . $db->quoteName($copy['from']))->execute();
			$db->setQuery('INSERT INTO ' . $db->quoteName($copy['to']) . ' SELECT * FROM ' . $db->quoteName($copy['from']))->execute();
			$copied[] = $copy['to'];
		}

		return ['tables_copied' => $copied];
	}
}
