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
use CWM\Component\Proclaim\Administrator\Helper\CwmdurationHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmlocationHelper;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/**
 * Media Files → "Fill missing durations" (Proclaim 10.7.16,
 * CwmmediafilesController::fillDurations() → CwmmediafilesModel::
 * fillMissingYoutubeDurations()): YouTube media files with no duration get
 * YouTube's, 50 videos to a request, on each server's own key and quota.
 * Only files the user can see in the list and may edit are touched, and a
 * duration set by hand is never replaced. Gate as the controller: Edit on
 * Proclaim's media files.
 */
final class FillMediaFileDurationsTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'fill_proclaim_media_file_durations'; }

	public function getDescription(): string
	{
		return 'Give YouTube media files that have no duration their length from YouTube, like "Fill missing durations" on '
			. 'Proclaim\'s Media Files list (Proclaim 10.7.16 or later). Only files you can see and edit are touched, newest '
			. 'first, up to limit (default 500) per call; a duration set by hand is never replaced. Without confirm it only counts '
			. 'the files that are missing one (no YouTube call). With confirm: true it asks YouTube (each server\'s API key and '
			. 'daily quota) and reports filled, unavailable, no video id, no key, quota stopped and remaining. Needs Edit on '
			. 'Proclaim\'s media files.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'limit'   => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 500, 'description' => 'Most files looked at in one call (Proclaim uses 500).'],
				'confirm' => ['type' => 'boolean', 'description' => 'true asks YouTube and saves the durations; otherwise only a count.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		// Spends YouTube quota and writes durations.
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$model = $this->pcModel('Cwmmediafiles');

		if (!method_exists($model, 'fillMissingYoutubeDurations') || !class_exists(CwmdurationHelper::class)) {
			throw new \RuntimeException('Filling durations from YouTube needs Proclaim 10.7.16 or later. Update Proclaim, or set the duration on each media file with update_proclaim_media_file.');
		}

		if (!$actor->authorise('core.edit', 'com_proclaim.mediafile')) {
			throw new \RuntimeException('Permission denied: filling durations needs Edit on Proclaim\'s media file permissions, as its Media Files button does.');
		}

		$limit = max(1, min(500, (int) ($arguments['limit'] ?? 500)));

		if (($arguments['confirm'] ?? false) !== true) {
			$missing = $this->countMissing($actor);

			return ToolResult::json([
				'preview'           => true,
				'missing_durations' => $missing,
				'this_call_would_look_at' => min($missing, $limit),
				'note'              => $missing === 0
					? 'Every YouTube media file you can edit already has a duration.'
					: 'Nothing was changed and YouTube was not asked. Call again with confirm: true to fill them (uses each server\'s YouTube quota).',
			]);
		}

		$result = $model->fillMissingYoutubeDurations($limit);

		if ((int) ($result['filled'] ?? 0) > 0) {
			$this->pcLog('UPDATED', 'Media file durations from YouTube (' . (int) $result['filled'] . ')', 'mediafile', 0);
		}

		return ToolResult::json([
			'filled'           => (int) ($result['filled'] ?? 0),
			'missing'          => (int) ($result['missing'] ?? 0),
			'unavailable'      => (int) ($result['unavailable'] ?? 0),
			'no_video_id'      => (int) ($result['noVideoId'] ?? 0),
			'no_api_key'       => (int) ($result['noKey'] ?? 0),
			'quota_stopped'    => (bool) ($result['quotaStopped'] ?? false),
			'request_failed'   => (bool) ($result['failed'] ?? false),
			'remaining'        => (int) ($result['remaining'] ?? 0),
			'next'             => (int) ($result['remaining'] ?? 0) > 0 ? 'Call again to continue (after the quota resets, if it stopped).' : 'Done.',
		]);
	}

	/** The files fillMissingYoutubeDurations() would look at, counted the same way, without calling YouTube. */
	private function countMissing(User $actor): int
	{
		$db    = $this->db;
		$query = $db->getQuery(true)
			->select($db->quoteName(['mediafile.id', 'mediafile.access', 'mediafile.asset_id', 'mediafile.params']))
			->from($db->quoteName('#__bsms_mediafiles', 'mediafile'))
			->join('INNER', $db->quoteName('#__bsms_servers', 'server'), $db->quoteName('server.id') . ' = ' . $db->quoteName('mediafile.server_id'))
			->join('LEFT', $db->quoteName('#__bsms_studies', 'study'), $db->quoteName('study.id') . ' = ' . $db->quoteName('mediafile.study_id'))
			->where($db->quoteName('server.type') . ' = ' . $db->quote('youtube'))
			->where($db->quoteName('mediafile.published') . ' <> -2');

		if (!$actor->authorise('core.admin')) {
			$query->whereIn($db->quoteName('mediafile.access'), $actor->getAuthorisedViewLevels());
		}

		CwmlocationHelper::applySecurityFilter($query, 'study');

		$count = 0;

		foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
			if (
				CwmdurationHelper::isMissing(new Registry($row->params))
				&& CwmdurationHelper::mayFill($actor, (int) $row->access, (int) $row->id, (int) $row->asset_id)
			) {
				$count++;
			}
		}

		return $count;
	}
}
