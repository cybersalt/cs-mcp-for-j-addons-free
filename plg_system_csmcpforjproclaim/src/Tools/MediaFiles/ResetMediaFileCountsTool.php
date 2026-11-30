<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Per-file version of the Administration screen's Reset Plays / Reset
 * Downloads / Reset Hits (CwmadminController::resetPlays() and friends, which
 * zero the column on every media file and are reset_proclaim_stats here). The
 * same UPDATE, limited to the named files. Zeroing one file's counters is a
 * change to that file, so it asks for Edit on the file rather than the Super
 * User the site-wide reset needs.
 */
final class ResetMediaFileCountsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MediaFileSupportTrait;

	private const COUNTERS = ['plays', 'downloads', 'hits'];

	public function getName(): string { return 'reset_proclaim_media_file_counts'; }

	public function getDescription(): string
	{
		return 'Set the play, download and/or hit counters of named Proclaim media files back to 0 (the per-file form of '
			. 'Proclaim\'s Reset Plays / Reset Downloads; for every file at once use reset_proclaim_stats). Needs Edit on '
			. 'Proclaim\'s media file permissions and confirm: true. Returns each file\'s counts before and after.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'ids'      => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 100, 'description' => 'Media file ids.'],
				'counters' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::COUNTERS], 'description' => 'Which counters. Default: plays and downloads.'],
				'confirm'  => ['type' => 'boolean', 'description' => 'Must be true: the counts cannot be restored.'],
			],
			'required'             => ['ids', 'confirm'],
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
		$this->pcRequireRead($actor);

		$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['ids'] ?? [])))));

		if ($ids === [] || \count($ids) > 100) {
			throw new \InvalidArgumentException('ids must list 1 to 100 media file ids.');
		}

		$counters = array_values(array_unique((array) ($arguments['counters'] ?? ['plays', 'downloads'])));

		if ($counters === [] || array_diff($counters, self::COUNTERS) !== []) {
			throw new \InvalidArgumentException('counters must be one or more of ' . implode(', ', self::COUNTERS) . '.');
		}

		$rows = [];

		foreach ($ids as $id) {
			$rows[$id] = $this->mfLoad($id, $actor);
			$this->mfRequireEdit($actor, $rows[$id], 'resetting a media file\'s counters');
		}

		if (($arguments['confirm'] ?? false) !== true) {
			throw new \InvalidArgumentException('Pass confirm: true to zero ' . implode(' and ', $counters) . ' on ' . \count($ids) . ' media file(s); this cannot be undone. Nothing was changed.');
		}

		$out = [];

		foreach ($rows as $id => $row) {
			$query = $this->db->getQuery(true)
				->update($this->db->quoteName('#__bsms_mediafiles'))
				->where($this->db->quoteName('id') . ' = :id')
				->bind(':id', $id, ParameterType::INTEGER);

			foreach ($counters as $col) {
				$query->set($this->db->quoteName($col) . ' = 0');
			}

			$this->db->setQuery($query)->execute();

			$after  = $this->pcRow('#__bsms_mediafiles', $id) ?? [];
			$before = [];
			$now    = [];

			foreach ($counters as $col) {
				$before[$col] = (int) $row[$col];
				$now[$col]    = (int) ($after[$col] ?? -1);

				if ($now[$col] !== 0) {
					throw new \RuntimeException('The ' . $col . ' counter of media file ' . $id . ' is still ' . $now[$col] . ' after the reset.');
				}
			}

			$this->pcLog('UPDATED', (string) $this->mfParams($row)->get('filename', '#' . $id), 'mediafile', $id);
			$out[] = ['id' => $id, 'before' => $before, 'after' => $now];
		}

		return ToolResult::json(['ok' => true, 'reset' => $counters, 'files' => $out]);
	}
}
