<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmaiHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\SetMediaFileChaptersTool;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * The message screen's "Sync from YouTube" (CwmmessageController::
 * syncFromYouTube() → CwmaiHelper::syncFromYouTube()): the video's title,
 * description, tags and chapters, with the tags matched to existing topics,
 * checked against the server's daily YouTube quota first. No AI.
 *
 * The screen then offers three buttons (message-ai-assist.es6.js): add topics,
 * description → message intro, chapters → media file. With confirm these run
 * through update_proclaim_message and set_proclaim_media_file_chapters, so
 * their permission checks, logging and read-back apply unchanged. Since
 * 10.7.16 the screen also saves YouTube's duration on a media file that has
 * none (CwmmessageController::saveSyncedDuration()); here that is
 * fill_duration, with the same rule (see the file in the Media Files list,
 * may edit it, a duration set by hand is never replaced).
 */
final class SyncMessageFromYoutubeTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MessageSupportTrait;

	public function getName(): string { return 'sync_proclaim_message_from_youtube'; }

	public function getDescription(): string
	{
		return 'Read a YouTube media file\'s video title, description, tags and chapters, and match the tags to existing Proclaim '
			. 'topics, like "Sync from YouTube" on the message screen (uses the YouTube server\'s API key and daily quota; no AI). '
			. 'Without confirm it only previews. With confirm: true it applies what you ask: add_topics (matched topics added '
			. 'to the message), add_tags_as_topics (the unmatched tags too, created as new topics), use_description (the video '
			. 'description becomes the message intro), apply_chapters (the chapters replace the media file\'s), fill_duration (the '
			. 'video\'s length is saved on the media file when it has none; Proclaim 10.7.16+).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'media_file_id'      => ['type' => 'integer', 'description' => 'A media file on a YouTube server.'],
				'confirm'            => ['type' => 'boolean', 'description' => 'true applies the options below; otherwise a preview.'],
				'add_topics'         => ['type' => 'boolean', 'description' => 'Add the matched topics to the message (keeps its current ones).'],
				'add_tags_as_topics' => ['type' => 'boolean', 'description' => 'Also add the unmatched tags, creating them as topics.'],
				'use_description'    => ['type' => 'boolean', 'description' => 'Replace the message intro (studyintro) with the video description.'],
				'apply_chapters'     => ['type' => 'boolean', 'description' => 'Replace the media file\'s chapters with the video\'s.'],
				'fill_duration'      => ['type' => 'boolean', 'description' => 'Save the video\'s length on the media file if it has no duration yet (Proclaim 10.7.16+).'],
			],
			'required'             => ['media_file_id'],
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

		$id    = $this->requirePositiveInt($arguments, 'media_file_id');
		$media = $this->pcRow('#__bsms_mediafiles', $id);

		if ($media === null) {
			throw new \InvalidArgumentException('No Proclaim media file with id ' . $id . '.');
		}

		$this->pcRequireCampusAccess($actor, $media, 'Media file ' . $id);

		$studyId = (int) $media['study_id'];
		$study   = $this->pcRow('#__bsms_studies', $studyId);

		if ($study === null) {
			throw new \InvalidArgumentException('Media file ' . $id . ' belongs to message ' . $studyId . ', which does not exist.');
		}

		// The button is on the message edit screen.
		$this->pcRequireCampusAccess($actor, $study, 'Message ' . $studyId);
		$this->pcRequireEdit($actor, 'message', '#__bsms_studies', $study, 'message');

		$sync = CwmaiHelper::syncFromYouTube($id);

		if (!empty($sync['error'])) {
			throw new \RuntimeException(strip_tags((string) $sync['error']) . (!empty($sync['quota_error']) ? ' (YouTube daily quota)' : '')
				. ' Media file ' . $id . ' must be on a YouTube server with a working API key.');
		}

		$matched   = array_map(static fn (array $t): array => ['id' => (int) $t['id'], 'name' => (string) $t['text']], (array) ($sync['matched_topics'] ?? []));
		$names     = array_map('mb_strtolower', array_column($matched, 'name'));
		$unmatched = array_values(array_filter((array) ($sync['video_tags'] ?? []), static fn ($tag): bool => \is_string($tag) && trim($tag) !== '' && !str_contains($tag, ',') && !\in_array(mb_strtolower(trim($tag)), $names, true)));

		$preview = [
			'media_file_id'     => $id,
			'message_id'        => $studyId,
			'video_title'       => (string) ($sync['video_title'] ?? ''),
			'video_description' => (string) ($sync['video_description'] ?? ''),
			'video_tags'        => array_values((array) ($sync['video_tags'] ?? [])),
			'video_chapters'    => array_values((array) ($sync['video_chapters'] ?? [])),
			'video_duration_seconds' => (int) ($sync['video_duration'] ?? 0) ?: null,
			'matched_topics'    => $matched,
			'unmatched_tags'    => $unmatched,
		];

		if (($arguments['confirm'] ?? false) !== true) {
			return ToolResult::json($preview + ['preview' => true, 'note' => 'Preview only. Pass confirm: true with add_topics / add_tags_as_topics / use_description / apply_chapters / fill_duration to apply.']);
		}

		$fields  = [];
		$applied = [];

		if (!empty($arguments['add_topics']) || !empty($arguments['add_tags_as_topics'])) {
			$topics = array_column($this->msgTopics($studyId), 'id');

			if (!empty($arguments['add_topics'])) {
				$topics = array_merge($topics, array_column($matched, 'id'));
			}

			if (!empty($arguments['add_tags_as_topics'])) {
				$topics = array_merge($topics, $unmatched);
			}

			$fields['topics'] = array_values(array_unique($topics, SORT_REGULAR));
		}

		if (!empty($arguments['use_description'])) {
			if ($preview['video_description'] === '') {
				throw new \InvalidArgumentException('The video has no description to use. Nothing was changed.');
			}

			$fields['studyintro'] = $preview['video_description'];
		}

		if (!empty($arguments['apply_chapters']) && $preview['video_chapters'] === []) {
			throw new \InvalidArgumentException('The video has no chapters (YouTube needs 3+, the first at 0:00). Nothing was changed.');
		}

		if (!empty($arguments['fill_duration']) && (int) ($sync['video_duration'] ?? 0) <= 0) {
			throw new \InvalidArgumentException('YouTube gave no duration for this video (or this Proclaim is older than 10.7.16). Nothing was changed.');
		}

		if ($fields === [] && empty($arguments['apply_chapters']) && empty($arguments['fill_duration'])) {
			throw new \InvalidArgumentException('confirm is true but nothing was chosen: pass add_topics, add_tags_as_topics, use_description, apply_chapters and/or fill_duration.');
		}

		if ($fields !== []) {
			$result = (new UpdateMessageTool($this->db))->execute(['id' => $studyId, 'fields' => $fields], $actor);

			if ($result->isError) {
				throw new \RuntimeException('Updating message ' . $studyId . ' failed: ' . ($result->content[0]['text'] ?? ''));
			}

			$saved            = json_decode((string) ($result->content[0]['text'] ?? ''), true);
			$applied['message'] = ['topics' => $saved['message']['topics'] ?? null, 'studyintro_set' => isset($fields['studyintro'])];
		}

		if (!empty($arguments['apply_chapters'])) {
			$chapters = array_map(static fn (array $c): array => ['time' => (string) $c['time'], 'label' => (string) $c['label']], $preview['video_chapters']);
			$result   = (new SetMediaFileChaptersTool($this->db))->execute(['media_file_id' => $id, 'chapters' => $chapters], $actor);

			if ($result->isError) {
				throw new \RuntimeException('Saving the chapters failed' . ($fields !== [] ? ' (the message itself was updated)' : '') . ': ' . ($result->content[0]['text'] ?? ''));
			}

			$applied['chapters'] = \count($chapters);
		}

		if (!empty($arguments['fill_duration'])) {
			$applied['duration'] = $this->fillDuration($actor, $id, (int) $sync['video_duration']);
		}

		return ToolResult::json($preview + ['preview' => false, 'applied' => $applied]);
	}

	/** CwmmessageController::saveSyncedDuration() (10.7.16), for the media file already checked above. */
	private function fillDuration(User $actor, int $mediaId, int $seconds): array
	{
		$helper = '\CWM\Component\Proclaim\Administrator\Helper\CwmdurationHelper';

		if (!class_exists($helper)) {
			return ['saved' => false, 'reason' => 'This Proclaim is older than 10.7.16.'];
		}

		$row = $this->pcRow('#__bsms_mediafiles', $mediaId) ?? [];

		if (!$helper::mayFill($actor, (int) ($row['access'] ?? 0), $mediaId, (int) ($row['asset_id'] ?? 0))) {
			return ['saved' => false, 'reason' => 'Saving a duration needs Edit on this media file.'];
		}

		if ($helper::fill($this->db, [$mediaId], $seconds) === []) {
			return ['saved' => false, 'reason' => 'The media file already has a duration, which is kept.', 'duration' => $helper::format($seconds)];
		}

		$helper::cleanCache();
		$this->pcLog('UPDATED', 'Media file ' . $mediaId . ' duration from YouTube', 'mediafile', $mediaId);

		return ['saved' => true, 'duration' => $helper::format($seconds)];
	}
}
