<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Model\CwmmediafileModel;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * CwmmediafileController::saveChapters(): the chapter markers the message
 * screen applies from AI Assist or a YouTube sync. Each chapter's time is
 * cleaned to digits and colons, its label to plain text, its seconds worked
 * out by CwmmediafileModel::timeToSeconds(); the list replaces params.chapters.
 */
final class SetMediaFileChaptersTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MediaFileSupportTrait;

	public function getName(): string { return 'set_proclaim_media_file_chapters'; }

	public function getDescription(): string
	{
		return 'Replace a Proclaim media file\'s chapter markers (the timestamps the player and the video description show), '
			. 'as Proclaim\'s "apply chapters" does. Pass chapters as [{"time": "0:00", "label": "Introduction"}, ...] or as '
			. 'text, one "0:00 Introduction" per line. [] clears them. Needs Edit on Proclaim\'s media file permissions. '
			. 'Returns the stored chapters with their seconds.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'media_file_id' => ['type' => 'integer'],
				'chapters'      => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => ['time' => ['type' => 'string', 'description' => 'M:SS or H:MM:SS'], 'label' => ['type' => 'string']],
						'required'   => ['time', 'label'],
					],
				],
				'text'          => ['type' => 'string', 'description' => 'Instead of chapters: lines like "0:00 Introduction".'],
			],
			'required'             => ['media_file_id'],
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
		$this->pcRequireRead($actor);

		$id  = $this->requirePositiveInt($arguments, 'media_file_id');
		$row = $this->mfLoad($id, $actor);
		$this->mfRequireEdit($actor, $row, 'changing chapters');

		$hasList = \array_key_exists('chapters', $arguments);
		$hasText = isset($arguments['text']) && trim((string) $arguments['text']) !== '';

		if ($hasList === $hasText) {
			throw new \InvalidArgumentException('Pass either chapters (a list, [] to clear) or text (one "0:00 Label" per line). Nothing was changed.');
		}

		$raw = [];

		if ($hasText) {
			foreach (preg_split('/\r\n|\r|\n/', (string) $arguments['text']) as $line) {
				if (preg_match('/^\s*(\d{1,2}(?::\d{2}){1,2})\s+(.+)$/', $line, $m)) {
					$raw[] = ['time' => $m[1], 'label' => $m[2]];
				}
			}

			if ($raw === []) {
				throw new \InvalidArgumentException('No "0:00 Label" lines found in text. Nothing was changed.');
			}
		} elseif (!\is_array($arguments['chapters'])) {
			throw new \InvalidArgumentException('chapters must be a list. Nothing was changed.');
		} else {
			$raw = $arguments['chapters'];
		}

		// saveChapters(), lines 600-616.
		$clean = [];

		foreach ($raw as $ch) {
			$ch    = (array) $ch;
			$time  = preg_replace('/[^\d:]/', '', (string) ($ch['time'] ?? '0:00'));
			$label = trim(strip_tags((string) ($ch['label'] ?? '')));

			if ($time === '' || $label === '') {
				continue;
			}

			$clean[] = ['time' => $time, 'seconds' => CwmmediafileModel::timeToSeconds($time), 'label' => $label];
		}

		if ($clean === [] && $raw !== []) {
			throw new \InvalidArgumentException('No valid chapters after cleaning (each needs a time and a label). Nothing was changed.');
		}

		$params = $this->mfParams($row);
		$before = \count((array) $params->get('chapters', []));
		$params->set('chapters', $clean);

		$this->mfStoreParams($id, $params, $actor);

		$saved = $this->mfParams($this->pcRow('#__bsms_mediafiles', $id) ?? []);
		$now   = array_values((array) json_decode((string) json_encode($saved->get('chapters', [])), true));

		if (\count($now) !== \count($clean)) {
			throw new \RuntimeException('The chapters of media file ' . $id . ' did not save as sent (' . \count($now) . ' stored, ' . \count($clean) . ' sent).');
		}

		return ToolResult::json(['ok' => true, 'media_file_id' => $id, 'chapters_before' => $before, 'chapters' => $now]);
	}
}
