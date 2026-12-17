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

/**
 * Admin Center → Archive: set every message (by study date) and media file (by
 * created date) older than a timeframe to Archived. Runs Proclaim's own
 * CwmarchiveModel::doArchive() (what doArchive / doArchiveXHR call), which
 * reads the timeframe from the request, so the tool puts it there first.
 */
final class ArchiveMessagesTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	private const UNITS = ['year', 'month', 'day'];

	public function getName(): string { return 'archive_proclaim_messages'; }

	public function getDescription(): string
	{
		return 'Archive old Proclaim messages and media files, like Administration → Archive: every message whose study date '
			. 'is older than the timeframe, and every media file created before it, is set to Archived. Since Proclaim 10.7.10 '
			. 'only published ones are archived (unpublished and trashed ones stay as they are); older versions archived them '
			. 'whatever their state. Without confirm it returns how many match, by current state, and how many would change; '
			. 'confirm: true archives them. Undo by publishing them again '
			. 'with set_proclaim_message_state. Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'timeframe' => ['type' => 'integer', 'minimum' => 1, 'description' => 'How many units old (Proclaim\'s "Time frame").'],
				'unit'      => ['type' => 'string', 'enum' => self::UNITS, 'default' => 'year'],
				'confirm'   => $this->mtConfirmProperty('archive them'),
			],
			'required'             => ['timeframe'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// CwmadminController::execute(): global core.admin for doArchive / doArchiveXHR.
		$this->pcRequireSuperUser($actor, 'Archiving old messages');

		$timeframe = (int) ($arguments['timeframe'] ?? 0);
		$unit      = (string) ($arguments['unit'] ?? 'year');

		if ($timeframe < 1 || !\in_array($unit, self::UNITS, true)) {
			throw new \InvalidArgumentException('timeframe must be a whole number of 1 or more, and unit one of year, month, day.');
		}

		$before = [
			'messages'    => $this->byState('#__bsms_studies', 'studydate', $timeframe, $unit),
			'media_files' => $this->byState('#__bsms_mediafiles', 'createdate', $timeframe, $unit),
		];

		// Proclaim 10.7.10 archives published rows only (before, every state).
		$onlyPublished = version_compare((string) \CWM\Component\Proclaim\Administrator\Helper\CwmproclaimHelper::getVersion(), '10.7.10', '>=');
		$wouldChange   = static fn (array $counts): int => $onlyPublished ? (int) ($counts['published'] ?? 0) : array_sum($counts) - (int) ($counts['archived'] ?? 0);

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview'                 => true,
				'older_than'              => $timeframe . ' ' . $unit . ($timeframe > 1 ? 's' : ''),
				'matching_by_state'       => $before,
				'would_archive'           => ['messages' => $wouldChange($before['messages']), 'media_files' => $wouldChange($before['media_files'])],
				'archives_only_published' => $onlyPublished,
				'note'                    => 'Nothing was changed. Rows already archived stay as they are' . ($onlyPublished ? ', and so do unpublished and trashed ones' : '') . '. Call again with confirm: true to archive.',
			]);
		}

		// CwmarchiveModel::doArchive() reads timeframe/switch from the request (its AJAX GET mode).
		$input = $this->app()->getInput();
		$input->set('jform', []);
		$input->set('timeframe', $timeframe);
		$input->set('switch', $unit);

		/** @var \CWM\Component\Proclaim\Administrator\Model\CwmarchiveModel $model */
		$model   = $this->pcModel('Cwmarchive');
		$message = (string) $model->doArchive();

		$after = [
			'messages'    => $this->byState('#__bsms_studies', 'studydate', $timeframe, $unit),
			'media_files' => $this->byState('#__bsms_mediafiles', 'createdate', $timeframe, $unit),
		];

		$notArchived = 0;

		foreach ($after as $counts) {
			$notArchived += $wouldChange($counts);
		}

		$this->mtLog('archive older than ' . $timeframe . ' ' . $unit . '(s): ' . strip_tags($message));

		return ToolResult::json([
			'result'                => strip_tags($message),
			'now_by_state'          => $after,
			'success'               => $notArchived === 0,
		]);
	}

	/** Rows doArchive()'s WHERE matches, by current state. */
	private function byState(string $table, string $dateColumn, int $timeframe, string $unit): array
	{
		$db   = $this->db;
		$rows = $db->setQuery(
			$db->getQuery(true)
				->select([$db->quoteName('published'), 'COUNT(*) AS ' . $db->quoteName('n')])
				->from($db->quoteName($table))
				->where($db->quoteName($dateColumn) . ' <= NOW() - INTERVAL ' . $timeframe . ' ' . strtoupper($unit))
				->group($db->quoteName('published'))
		)->loadAssocList();

		$out = [];

		foreach ($rows ?: [] as $row) {
			$out[$this->pcStateName((int) $row['published'])] = (int) $row['n'];
		}

		return $out;
	}
}
