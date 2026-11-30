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
 * Admin Center → Statistics: reset hits, downloads and plays to zero on every
 * media file. Same UPDATE as CwmadminController::resetHitsXHR() /
 * resetDownloadsXHR() / resetPlaysXHR() (lines 356-443), which touch
 * #__bsms_mediafiles only (a message's own hit counter is left alone).
 */
final class ResetStatsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	private const COUNTERS = ['hits', 'downloads', 'plays'];

	public function getName(): string { return 'reset_proclaim_stats'; }

	public function getDescription(): string
	{
		return 'Reset Proclaim media-file counters (hits, downloads, plays) to zero for every media file, like Proclaim\'s '
			. 'Administration → Statistics reset buttons. Without confirm it returns how many media files have a non-zero '
			. 'count for each counter; with confirm: true it resets the ones you name and returns how many rows changed. '
			. 'Cannot be undone (take create_proclaim_backup first if the numbers matter). Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'counters' => [
					'type'        => 'array',
					'items'       => ['type' => 'string', 'enum' => self::COUNTERS],
					'description' => 'Which counters to reset. Default: all three.',
				],
				'confirm'  => $this->mtConfirmProperty('reset the counters'),
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// CwmadminController::execute() asks global core.admin for every Admin Center task.
		$this->pcRequireSuperUser($actor, 'Resetting Proclaim statistics');

		$counters = array_values(array_unique(array_map('strval', (array) ($arguments['counters'] ?? self::COUNTERS))));

		if ($counters === [] || array_diff($counters, self::COUNTERS) !== []) {
			throw new \InvalidArgumentException('counters must be one or more of hits, downloads, plays.');
		}

		$before = [];

		foreach ($counters as $counter) {
			$before[$counter] = $this->nonZero($counter);
		}

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview'                      => true,
				'media_files_with_nonzero'     => $before,
				'note'                         => 'Nothing was changed. Call again with confirm: true to set these counters to 0 on every media file.',
			]);
		}

		$updated = [];

		foreach ($counters as $counter) {
			$db    = $this->db;
			$query = $db->getQuery(true)
				->update($db->quoteName('#__bsms_mediafiles'))
				->set($db->quoteName($counter) . ' = 0')
				->where($db->quoteName($counter) . ' != 0');
			$db->setQuery($query)->execute();
			$updated[$counter] = (int) $db->getAffectedRows();
		}

		$left = [];

		foreach ($counters as $counter) {
			$left[$counter] = $this->nonZero($counter);
		}

		$this->mtLog('reset media ' . implode(', ', $counters) . ' (' . array_sum($updated) . ' row updates)');

		return ToolResult::json([
			'reset'                    => $counters,
			'rows_updated'             => $updated,
			'still_nonzero_after'      => $left,
			'success'                  => array_sum($left) === 0,
		]);
	}

	private function nonZero(string $counter): int
	{
		return (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select('COUNT(*)')
				->from($this->db->quoteName('#__bsms_mediafiles'))
				->where($this->db->quoteName($counter) . ' != 0')
		)->loadResult();
	}
}
