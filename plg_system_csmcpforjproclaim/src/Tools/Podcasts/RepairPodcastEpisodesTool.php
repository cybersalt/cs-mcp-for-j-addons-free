<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Site\Helper\Cwmpodcast;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimTypes;
use Joomla\CMS\User\User;

/**
 * The podcast validation page's "Fix problems" run, CwmpodcastsController::
 * getMediaFilesForMetadata() / fixSingleMetadata() (size, MIME type and
 * duration in one pass) and getMediaFilesForDuration() / fixSingleDuration()
 * (duration only; fixDurations() is the same loop in one request). The
 * controller asks core.manage; each fix rewrites a media file's params, so Edit
 * on that media file (and its campus) is asked too. storeFixResults() only keeps
 * the page's summary in the session and has no counterpart here.
 */
final class RepairPodcastEpisodesTool extends AbstractTool
{
	use ProclaimBootTrait;
	use PodcastToolTrait;

	public function getName(): string { return 'repair_proclaim_podcast_episodes'; }

	public function getDescription(): string
	{
		return 'Find podcast episodes (published media files in a podcast) missing their file size, MIME type or duration, and fill them in by '
			. 'reading the file (local files; remote files by HTTP headers or ffprobe; YouTube durations through the YouTube API), as the '
			. 'podcast validation page\'s "Fix problems" button does. Without confirm: the list of episodes that need it and which detection '
			. 'methods this server has. With confirm: true: fixes up to limit episodes (default 25) and returns each result; call again with '
			. 'next_offset while remaining > 0. mode "duration" fixes durations only. all: true re-reads every episode, force: true re-reads '
			. 'values that are present (a file replaced under the same name). Needs Edit on each media file.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'podcast_id' => ['type' => 'integer', 'description' => 'Only this podcast\'s episodes.'],
				'mode'       => ['type' => 'string', 'enum' => ['metadata', 'duration'], 'default' => 'metadata'],
				'all'        => ['type' => 'boolean', 'description' => 'metadata: every episode, not only those missing something.'],
				'force'      => ['type' => 'boolean', 'description' => 'metadata: re-read values that are already set.'],
				'limit'      => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25],
				'offset'     => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Skip this many of the list (the next_offset of the last run).'],
				'confirm'    => ['type' => 'boolean', 'description' => 'true fixes; otherwise preview only.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$podcastId = (int) ($arguments['podcast_id'] ?? 0);

		if ($podcastId > 0) {
			$this->pdPodcastRow($podcastId, $actor);
		}

		$mode   = ($arguments['mode'] ?? 'metadata') === 'duration' ? 'duration' : 'metadata';
		$all    = ($arguments['all'] ?? false) === true;
		$force  = ($arguments['force'] ?? false) === true;
		$limit  = $this->pcLimit($arguments, 25, 100);
		$offset = $this->pcOffset($arguments);
		$helper = new Cwmpodcast();

		$files = $mode === 'duration'
			? $helper->getMediaFilesNeedingDuration($podcastId > 0 ? $podcastId : null)
			: $helper->getMediaFilesNeedingMetadata($podcastId > 0 ? $podcastId : null, $all);

		// Only media files in the user's campus: one list query for the whole set.
		$visible = array_flip($this->pcVisibleIds($actor, ProclaimTypes::TYPES['mediafile'], array_column($files, 'id')));
		$files   = array_values(array_filter($files, static fn (array $f): bool => isset($visible[(int) $f['id']])));

		if (($arguments['confirm'] ?? false) !== true) {
			$methods = $helper->getAvailableDurationMethods();

			return ToolResult::json([
				'preview'           => true,
				'mode'              => $mode,
				'total'             => \count($files),
				'episodes'          => \array_slice($files, $offset, 100),
				'detection_methods' => ['ffprobe' => (bool) $methods['ffprobe'], 'youtube_api' => (bool) $methods['youtube_api'], 'getid3' => (bool) $methods['getid3']],
				'next'              => $files === [] ? 'Nothing to fix.' : 'Call again with confirm: true to fix up to ' . $limit . ' of them.',
			]);
		}

		$batch   = \array_slice($files, $offset, $limit);
		$results = [];
		$counts  = ['fixed' => 0, 'failed' => 0, 'skipped' => 0];

		foreach ($batch as $file) {
			$id  = (int) $file['id'];
			$row = $this->pcRow('#__bsms_mediafiles', $id);

			try {
				$this->pcRequireEdit($actor, 'mediafile', '#__bsms_mediafiles', $row ?? ['id' => $id], 'media file');
				$this->pcRequireNotCheckedOut($row ?? [], $actor, 'Media file ' . $id);
			} catch (\RuntimeException $e) {
				$counts['skipped']++;
				$results[] = ['media_id' => $id, 'title' => $file['title'], 'status' => 'skipped', 'message' => $e->getMessage()];
				continue;
			}

			$before = (string) ($row['params'] ?? '');
			$result = $mode === 'duration' ? $helper->fixSingleMediaDuration($id) : $helper->fixSingleMediaMetadata($id, $force);
			$result = $this->pdScrub($result);
			$type   = (string) ($result['type'] ?? ($result['status'] === 'success' ? 'fixed' : 'failed'));

			$counts[isset($counts[$type]) ? $type : 'failed']++;

			if ($type === 'fixed' && (string) ($this->pcRow('#__bsms_mediafiles', $id)['params'] ?? '') !== $before) {
				$this->pcLog('UPDATED', (string) $file['title'], 'mediafile', $id);
			}

			$results[] = ['media_id' => $id, 'title' => $file['title']] + array_intersect_key($result, array_flip(['status', 'type', 'message', 'duration', 'fixed']));
		}

		// Fixed rows leave the list; failed and skipped ones stay where they were (with all, every row stays).
		$nextOffset = $offset + ($all && $mode === 'metadata' ? \count($batch) : $counts['failed'] + $counts['skipped']);
		$remaining  = max(0, \count($files) - $offset - \count($batch));

		return ToolResult::json([
			'ok'          => true,
			'mode'        => $mode,
			'processed'   => \count($batch),
			'fixed'       => $counts['fixed'],
			'failed'      => $counts['failed'],
			'skipped'     => $counts['skipped'],
			'results'     => $results,
			'remaining'   => $remaining,
			'next_offset' => $nextOffset,
		]);
	}
}
