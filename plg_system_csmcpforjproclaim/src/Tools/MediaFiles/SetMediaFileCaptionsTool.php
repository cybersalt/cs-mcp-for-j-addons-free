<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmcaptionValidator;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\User\User;

/**
 * The caption upload of the media file screen (CwmmediafileController::
 * uploadVttXHR()) plus the step the screen does next: putting the stored
 * file's URL in a subtitle track and saving the file. The text is checked as
 * uploadVttXHR() checks a file (size, CwmcaptionValidator::detectFormat(),
 * a VTT body validated in full by isStructurallyVtt(), SRT/SBV converted to
 * VTT), stored in [site root]/media/com_proclaim/captions under a
 * caption_<time>_<name>.vtt name, and the track's empty label/language filled
 * from the site language as CwmmediafileModel::save() fills them.
 */
final class SetMediaFileCaptionsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MediaFileSupportTrait;

	public function getName(): string { return 'set_proclaim_media_file_captions'; }

	public function getDescription(): string
	{
		return 'Add or replace a caption/subtitle track on a Proclaim media file from caption text (WebVTT, SRT or YouTube SBV; '
			. 'SRT and SBV are converted to WebVTT), like uploading a caption file on the media file screen. The text is '
			. 'validated by Proclaim\'s caption validator (2 MB max), stored in Proclaim\'s captions folder and attached as a '
			. 'track; a track with the same language and kind is replaced (its old caption file is deleted when nothing else '
			. 'uses it). remove: true removes the track for that language and kind instead, deleting its file the same way. Plain transcripts belong in the message\'s transcript field (update_proclaim_message). Needs Edit on '
			. 'Proclaim\'s media file permissions.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'media_file_id' => ['type' => 'integer'],
				'content'       => ['type' => 'string', 'description' => 'The caption file text (WEBVTT..., or SRT, or SBV).'],
				'srclang'       => ['type' => 'string', 'description' => 'Language code, e.g. "en". Default: the site language.'],
				'label'         => ['type' => 'string', 'description' => 'Track label, e.g. "English". Default: the site language name.'],
				'kind'          => ['type' => 'string', 'enum' => ['captions', 'subtitles'], 'default' => 'captions'],
				'name'          => ['type' => 'string', 'description' => 'File name hint for the stored file (letters, digits, - and _ are kept).'],
				'remove'        => ['type' => 'boolean', 'description' => 'true: remove the track for srclang + kind instead of adding one.'],
			],
			'required'             => ['media_file_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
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
		$this->mfRequireEdit($actor, $row, 'changing captions');
		$this->pcRequireNotCheckedOut($row, $actor, 'Media file ' . $id);

		$kind = (string) ($arguments['kind'] ?? 'captions');

		if (!\in_array($kind, ['captions', 'subtitles'], true)) {
			throw new \InvalidArgumentException('kind must be captions or subtitles.');
		}

		// CwmmediafileModel::save(), lines 373-404: empty srclang/label come from the site language.
		$tag     = Factory::getLanguage()->getTag();
		$known   = LanguageHelper::getKnownLanguages();
		$srclang = strtolower(preg_replace('/[^A-Za-z\-]/', '', (string) ($arguments['srclang'] ?? '')) ?: substr($tag, 0, 2));
		$label   = trim(strip_tags((string) ($arguments['label'] ?? ''))) ?: trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', (string) ($known[$tag]['name'] ?? $tag)));
		$params  = $this->mfParams($row);

		if (($arguments['remove'] ?? false) === true) {
			return $this->removeTrack($id, $params, $srclang, $kind, $actor);
		}

		$body = (string) ($arguments['content'] ?? '');

		if (trim($body) === '') {
			throw new \InvalidArgumentException('content is required: the caption text (WebVTT, SRT or SBV). Nothing was saved.');
		}

		// uploadVttXHR(), lines 724-799.
		$validator = new CwmcaptionValidator();

		if (!$validator->isAllowedSize(\strlen($body))) {
			throw new \InvalidArgumentException('The caption text is over Proclaim\'s 2 MB limit. Nothing was saved.');
		}

		$detected = $validator->detectFormat(substr($body, 0, 64));

		if ($detected === null) {
			throw new \InvalidArgumentException('Proclaim does not recognise this as WebVTT, SRT or SBV caption text (it must start with '
				. '"WEBVTT", an SRT cue number + timestamp, or an SBV timestamp pair). A plain transcript belongs in the message\'s '
				. 'transcript field. Nothing was saved.');
		}

		if ($detected === 'vtt' && !$validator->isStructurallyVtt($body)) {
			throw new \InvalidArgumentException('The WebVTT text is not valid all the way through (every block must be a header, NOTE, '
				. 'STYLE, REGION or a cue with a "00:00.000 --> 00:00.000" timestamp line). Nothing was saved.');
		}

		$vtt = match ($detected) {
			'srt'   => $validator->convertSrtToVtt($body),
			'sbv'   => $validator->convertSbvToVtt($body),
			default => $body,
		};

		[$url, $file] = $this->mfStoreVtt($vtt, (string) ($arguments['name'] ?? ('media-' . $id . '-' . $srclang)));

		[$tracks, $replaced] = $this->mfWithTrack($params, ['label' => $label, 'srclang' => $srclang, 'src' => $url, 'kind' => $kind]);
		$params->set('subtitle_tracks', $tracks);

		try {
			$this->mfStoreParams($id, $params, $actor);
		} catch (\Throwable $e) {
			@unlink($this->mfCaptionsDir() . '/' . $file);

			throw $e;
		}

		$stored = array_column((array) json_decode((string) json_encode($this->mfParams($this->pcRow('#__bsms_mediafiles', $id) ?? ['params' => '{}'])->get('subtitle_tracks', [])), true), 'src');

		if (!\in_array($url, $stored, true)) {
			throw new \RuntimeException('The caption file was stored but media file ' . $id . ' does not list the new track.');
		}

		return ToolResult::json([
			'ok'               => true,
			'media_file_id'    => $id,
			'detected_format'  => $detected,
			'track'            => ['label' => $label, 'srclang' => $srclang, 'kind' => $kind, 'src' => $url],
			'stored_as'        => '[site root]/media/com_proclaim/captions/' . $file,
			'replaced_track'   => $replaced,
			'replaced_file_deleted' => $replaced !== null && $this->mfDeleteUnusedCaption($replaced),
			'tracks'           => \count($tracks),
		]);
	}

	/** Drop the srclang + kind track; delete its file only when it is one of Proclaim's own (deleteCaptionFiles() rule). */
	private function removeTrack(int $id, \Joomla\Registry\Registry $params, string $srclang, string $kind, User $actor): ToolResult
	{
		$tracks  = array_values((array) json_decode((string) json_encode($params->get('subtitle_tracks', [])), true));
		$keep    = [];
		$removed = null;

		foreach ($tracks as $t) {
			if ($removed === null && strtolower((string) ($t['srclang'] ?? '')) === $srclang && (string) ($t['kind'] ?? 'captions') === $kind) {
				$removed = $t;
				continue;
			}

			$keep[] = $t;
		}

		if ($removed === null) {
			throw new \InvalidArgumentException('Media file ' . $id . ' has no ' . $kind . ' track for language "' . $srclang . '". Nothing was changed.');
		}

		$params->set('subtitle_tracks', $keep);
		$this->mfStoreParams($id, $params, $actor);

		$deleted = $this->mfDeleteUnusedCaption($removed);

		return ToolResult::json([
			'ok'            => true,
			'media_file_id' => $id,
			'removed_track' => $removed,
			'file_deleted'  => $deleted,
			'tracks'        => \count($keep),
		]);
	}
}
