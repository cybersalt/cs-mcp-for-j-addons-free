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
use Joomla\CMS\User\User;

/**
 * A media file's subtitle tracks (params.subtitle_tracks) and, for the ones
 * stored in Proclaim's captions folder, their text, converted the way
 * CwmmediafileController::downloadCaption() converts (VTT as stored, or SRT /
 * SBV through CwmcaptionValidator). Files are read only after the same name
 * whitelist and realpath confinement downloadCaption() applies.
 */
final class GetMediaFileCaptionsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MediaFileSupportTrait;

	public function getName(): string { return 'get_proclaim_media_file_captions'; }

	public function getDescription(): string
	{
		return 'List a Proclaim media file\'s caption and subtitle tracks (label, language, kind, URL) and return the text of '
			. 'the ones stored on this site (Proclaim\'s captions folder) as WebVTT, SRT or SBV, like the caption download '
			. 'on the media file screen. Tracks hosted elsewhere are listed with their URL only. Next: '
			. 'set_proclaim_media_file_captions to add, replace or remove a track.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'media_file_id'   => ['type' => 'integer'],
				'format'          => ['type' => 'string', 'enum' => ['vtt', 'srt', 'sbv'], 'default' => 'vtt'],
				'include_content' => ['type' => 'boolean', 'default' => true, 'description' => 'false: list the tracks without their text.'],
			],
			'required'             => ['media_file_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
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

		if (!$this->pcSeesAllStates($actor) && !\in_array((int) $row['published'], [1, 2], true)) {
			throw new \InvalidArgumentException('No Proclaim media file with id ' . $id . ' that your account may see.');
		}

		$format    = (string) ($arguments['format'] ?? 'vtt');
		$content   = ($arguments['include_content'] ?? true) !== false;
		$validator = new CwmcaptionValidator();

		if (!\in_array($format, ['vtt', 'srt', 'sbv'], true)) {
			throw new \InvalidArgumentException('format must be vtt, srt or sbv.');
		}

		$tracks = [];

		foreach ((array) json_decode((string) json_encode($this->mfParams($row)->get('subtitle_tracks', [])), true) as $i => $t) {
			$src   = (string) ($t['src'] ?? '');
			$file  = $src !== '' ? $this->mfLocalCaption($src) : null;
			$entry = [
				'index'   => $i,
				'label'   => (string) ($t['label'] ?? ''),
				'srclang' => (string) ($t['srclang'] ?? ''),
				'kind'    => (string) ($t['kind'] ?? 'captions'),
				'src'     => $src,
				'stored_on_site' => $file !== null,
			];

			if ($file !== null && $content) {
				$vtt = file_get_contents($file);

				if ($vtt !== false) {
					$entry['format']  = $format;
					$entry['content'] = match ($format) {
						'srt'   => $validator->convertVttToSrt($vtt),
						'sbv'   => $validator->convertVttToSbv($vtt),
						default => $vtt,
					};
				}
			}

			$tracks[] = $entry;
		}

		return ToolResult::json(['media_file_id' => $id, 'tracks' => $tracks]);
	}
}
