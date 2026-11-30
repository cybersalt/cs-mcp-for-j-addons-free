<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Addons\CWMAddon;
use CWM\Component\Proclaim\Administrator\Addons\Servers\Youtube\CWMAddonYoutube;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * "Generate captions from transcript" (CwmmediafileController::
 * generateCaptionsFromTranscript()): the message's transcript is uploaded to
 * the YouTube video as a caption track (YouTube times it to the audio), the
 * timed VTT is downloaded and stored in Proclaim's captions folder. The screen
 * then puts the file in a subtitle track; this tool does that too (attach).
 * Needs the YouTube server's OAuth connection and the channel to own the video.
 */
final class GenerateMediaFileCaptionsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MediaFileSupportTrait;

	public function getName(): string { return 'generate_proclaim_media_file_captions'; }

	public function getDescription(): string
	{
		return 'Make timed captions for a YouTube media file from its message\'s transcript, like the "Generate captions from '
			. 'transcript" button: Proclaim uploads the transcript to the video on YouTube (a caption track is added there), '
			. 'waits for YouTube to time it (up to about 90 seconds), downloads the WebVTT and stores it on the site. With '
			. 'attach (default true) it is added to the media file as a caption track. Needs a YouTube server connected '
			. 'with OAuth, a channel that owns the video, a transcript on the message, Edit on Proclaim\'s media file '
			. 'permissions and confirm: true (it writes to YouTube and uses API quota).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'media_file_id' => ['type' => 'integer'],
				'language'      => ['type' => 'string', 'description' => 'Caption language code for YouTube, default "en".'],
				'attach'        => ['type' => 'boolean', 'default' => true, 'description' => 'Add the stored file to the media file\'s caption tracks.'],
				'confirm'       => ['type' => 'boolean', 'description' => 'Must be true.'],
			],
			'required'             => ['media_file_id', 'confirm'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$id  = $this->requirePositiveInt($arguments, 'media_file_id');
		$row = $this->mfLoad($id, $actor);
		$this->mfRequireEdit($actor, $row, 'generating captions');

		$language = strtolower(preg_replace('/[^A-Za-z\-]/', '', (string) ($arguments['language'] ?? 'en')) ?: 'en');
		$study    = $this->pcRow('#__bsms_studies', (int) $row['study_id']);
		$server   = $this->pcRow('#__bsms_servers', (int) $row['server_id']);

		// generateCaptionsFromTranscript(), lines 1022-1042.
		if (trim((string) ($study['transcript'] ?? '')) === '') {
			throw new \InvalidArgumentException($this->mfText('JBS_MED_GENERATE_CAPTIONS_NO_TRANSCRIPT') . ' Add one with update_proclaim_message fields.transcript. Nothing was sent.');
		}

		$videoId = CWMAddonYoutube::extractYoutubeVideoId((string) $this->mfParams($row)->get('filename', ''));

		if ($videoId === null || strtolower((string) ($server['type'] ?? '')) !== 'youtube') {
			throw new \InvalidArgumentException($this->mfText('JBS_MED_GENERATE_CAPTIONS_NOT_OWNED') . ' (media file ' . $id . ' is on a "'
				. ($server['type'] ?? 'missing') . '" server' . ($videoId === null ? ' and has no YouTube video id' : '') . '). Nothing was sent.');
		}

		if (($arguments['confirm'] ?? false) !== true) {
			throw new \InvalidArgumentException('This uploads message ' . (int) $row['study_id'] . '\'s transcript to YouTube video ' . $videoId
				. ' as a caption track and uses API quota. Pass confirm: true to go ahead. Nothing was sent.');
		}

		if (($arguments['attach'] ?? true) !== false) {
			$this->pcRequireNotCheckedOut($row, $actor, 'Media file ' . $id);
		}

		try {
			/** @var CWMAddonYoutube $addon */
			$addon = CWMAddon::getInstance('Youtube');
			$vtt   = $addon->generateCaptionsFromTranscript((int) $row['server_id'], $videoId, (string) $study['transcript'], $language);
		} catch (\RuntimeException $e) {
			throw new \RuntimeException('YouTube caption generation failed: ' . preg_replace('/([?&](key|access_token|token)=)[^&\s"\']+/i', '$1[hidden]', $e->getMessage()));
		}

		[$url, $file] = $this->mfStoreVtt($vtt, 'youtube-' . $videoId . '.vtt');
		$out          = ['ok' => true, 'media_file_id' => $id, 'video_id' => $videoId, 'url' => $url, 'stored_as' => '[site root]/media/com_proclaim/captions/' . $file, 'attached' => false];

		if (($arguments['attach'] ?? true) !== false) {
			$params                = $this->mfParams($row);
			[$tracks, $replaced]   = $this->mfWithTrack($params, ['label' => strtoupper($language), 'srclang' => $language, 'src' => $url, 'kind' => 'captions']);
			$params->set('subtitle_tracks', $tracks);
			$this->mfStoreParams($id, $params, $actor);
			$out['attached']       = true;
			$out['replaced_track'] = $replaced;
			$out['replaced_file_deleted'] = $replaced !== null && $this->mfDeleteUnusedCaption($replaced);
		}

		return ToolResult::json($out);
	}
}
