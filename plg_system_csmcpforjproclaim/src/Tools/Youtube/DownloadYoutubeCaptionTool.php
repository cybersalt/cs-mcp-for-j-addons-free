<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Youtube;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\ServerToolTrait;
use Joomla\CMS\User\User;

/**
 * The YouTube add-on's "downloadCaption" action (CwmserverController::
 * addonAjax() → CWMAddonYoutube::handleDownloadCaptionAction()): saves one
 * caption track as media/biblestudy/subtitles/study<id>-media<id>-<lang>.vtt.
 * The media file form's subtitle tracks call it; Edit on the media file is
 * asked here because the file is written for that media file.
 */
final class DownloadYoutubeCaptionTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ServerToolTrait;

	public function getName(): string { return 'download_proclaim_youtube_caption'; }

	public function getDescription(): string
	{
		return 'Download one YouTube caption track of a media file\'s video and save it on the site as a WebVTT file '
			. '(media/biblestudy/subtitles/study<message>-media<id>-<lang>.vtt, replacing an earlier download for the same language), as the '
			. 'media file form\'s caption import does. Get caption_id from query_proclaim_server_platform action listCaptions. Needs YouTube '
			. 'OAuth on the server and costs 200 quota units. Returns the saved file\'s path; to show it on the site, add it to the media '
			. 'file\'s params.subtitle_tracks (label, srclang, src, kind) with update_proclaim_media_file. Needs Edit on the media file.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'media_id'   => ['type' => 'integer', 'description' => 'Media file id (its video must be on a YouTube server).'],
				'caption_id' => ['type' => 'string', 'description' => 'Caption track id from listCaptions.'],
				'srclang'    => ['type' => 'string', 'description' => 'Language code for the file name, e.g. "en". Default en.'],
				'label'      => ['type' => 'string', 'description' => 'Track label to return, e.g. "English".'],
			],
			'required'             => ['media_id', 'caption_id'],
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

		$mediaId   = $this->requirePositiveInt($arguments, 'media_id');
		$captionId = $this->requireString($arguments, 'caption_id');
		$srclang   = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($arguments['srclang'] ?? 'en')) ?: 'en';
		$media     = $this->pcRow('#__bsms_mediafiles', $mediaId);

		if ($media === null) {
			throw new \InvalidArgumentException('No Proclaim media file with id ' . $mediaId . '.');
		}

		$this->pcRequireCampusAccess($actor, $media, 'Media file ' . $mediaId);
		$this->pcRequireEdit($actor, 'mediafile', '#__bsms_mediafiles', $media, 'media file');

		$server = $this->svServerRow((int) $media['server_id'], $actor);

		if (strtolower((string) $server['type']) !== 'youtube') {
			throw new \InvalidArgumentException('Media file ' . $mediaId . ' is on a ' . $server['type'] . ' server; captions come from YouTube servers only.');
		}

		$result = $this->svRunAction($this->svAddon('youtube'), 'downloadCaption', [
			'media_id'   => $mediaId,
			'caption_id' => $captionId,
			'srclang'    => $srclang,
			'label'      => (string) ($arguments['label'] ?? ''),
		]);

		if (empty($result['success'])) {
			return ToolResult::error('YouTube caption download failed: ' . rtrim((string) ($result['error'] ?? 'no reason given'), '. ') . '. Nothing was saved.');
		}

		$path = JPATH_ROOT . '/' . ltrim((string) $result['src'], '/');

		if (!is_file($path)) {
			throw new \RuntimeException('Proclaim reported the caption saved, but ' . $result['src'] . ' is not there.');
		}

		$this->pcLog('UPDATED', '', 'mediafile', $mediaId);

		return ToolResult::json([
			'ok'       => true,
			'media_id' => $mediaId,
			'file'     => '[site root]/' . ltrim((string) $result['src'], '/'),
			'bytes'    => (int) filesize($path),
			'track'    => ['label' => $result['label'] ?? $srclang, 'srclang' => $result['srclang'] ?? $srclang, 'src' => $result['src'], 'kind' => $result['kind'] ?? 'captions'],
		]);
	}
}
