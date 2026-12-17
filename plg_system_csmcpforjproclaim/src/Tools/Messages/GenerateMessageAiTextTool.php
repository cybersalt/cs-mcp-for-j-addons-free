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
use CWM\Component\Proclaim\Administrator\Helper\Cwmparams;
use CWM\Component\Proclaim\Administrator\Helper\CwmscriptureHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * The message screen's "AI Assist" (CwmmessageController::aiAssist()): the
 * same context (title, scripture, intro, text, topics, teacher name, and the
 * attached video's title/description/tags/chapters via
 * CwmaiHelper::getVideoContext()) handed to CwmaiHelper::generateSermonContent(),
 * which calls the AI provider set in Proclaim's options (Claude, OpenAI or
 * Gemini) with the site's own key. Returns the suggestion; saves nothing.
 *
 * The button lives on the message edit form, so this asks for what that form
 * needs (Edit on the message, or Create for a new one). The key is never
 * returned, and is scrubbed from any provider error before it is passed on.
 */
final class GenerateMessageAiTextTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MessageSupportTrait;

	public function getName(): string { return 'generate_proclaim_message_ai_text'; }

	public function getDescription(): string
	{
		return 'Ask the AI provider configured in Proclaim (Options → AI: Claude, OpenAI or Gemini, with the site\'s own API key) '
			. 'for a message description (intro), study text, topics and chapter markers, like the AI Assist button on the '
			. 'message screen. Pass message_id to use a stored message (title, scriptures, text, topics, primary teacher, and '
			. 'its first video media file), or the details directly. The message details are sent to that provider. Returns '
			. 'the suggestion only; nothing is saved. Apply it with update_proclaim_message (studyintro, studytext, topics) '
			. 'and set_proclaim_media_file_chapters. Refuses when Proclaim\'s AI is not configured.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'message_id'        => ['type' => 'integer', 'description' => 'Read title, scripture, intro, text, topics and teacher from this message (anything passed below overrides).'],
				'title'             => ['type' => 'string'],
				'scripture'         => ['type' => 'string', 'description' => 'e.g. "Romans 8:28-39; John 3:16".'],
				'studyintro'        => ['type' => 'string', 'description' => 'The current description, if any.'],
				'studytext'         => ['type' => 'string', 'description' => 'The current study text or transcript, if any.'],
				'topics'            => ['type' => 'string', 'description' => 'Current topics, comma-separated.'],
				'teacher_id'        => ['type' => 'integer', 'description' => 'Teacher whose name sets the voice (Proclaim\'s ai_voice option).'],
				'media_file_id'     => ['type' => 'integer', 'description' => 'A YouTube or Vimeo media file whose title, description, tags and chapters are added as context.'],
				'language'          => ['type' => 'string', 'description' => 'Language tag the text is written in, e.g. en-GB (Proclaim 10.7.16+). Default: the message\'s language.'],
				'bible_version'     => ['type' => 'string', 'description' => 'Bible version code scripture is quoted from, e.g. kjv (Proclaim 10.7.16+). Default: the message\'s first reference\'s.'],
				'generate_topics'   => ['type' => 'boolean', 'default' => true],
				'generate_intro'    => ['type' => 'boolean', 'default' => true],
				'generate_text'     => ['type' => 'boolean', 'default' => true],
				'generate_chapters' => ['type' => 'boolean', 'default' => true],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		// Spends the site's paid AI quota and sends the message text to the provider, so not read-only (like test_proclaim_server_connection).
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$id      = (int) ($arguments['message_id'] ?? 0);
		$context = ['title' => '', 'scripture' => '', 'existing_intro' => '', 'existing_text' => '', 'existing_topics' => ''];
		$teacher = (int) ($arguments['teacher_id'] ?? 0);
		$mediaId = (int) ($arguments['media_file_id'] ?? 0);

		if ($id > 0) {
			$row = $this->pcRow('#__bsms_studies', $id);

			if ($row === null) {
				throw new \InvalidArgumentException('No Proclaim message with id ' . $id . '.');
			}

			$this->pcRequireCampusAccess($actor, $row, 'Message ' . $id);
			$this->pcRequireEdit($actor, 'message', '#__bsms_studies', $row, 'message');

			$scriptures = CwmscriptureHelper::getScripturesForStudy($id);
			$refs       = array_map(static fn (object $r): string => $r->referenceText, $scriptures);

			// What Proclaim 10.7.16's message form posts with AI Assist.
			$context['language']      = (string) ($row['language'] ?? '') === '*' ? '' : (string) ($row['language'] ?? '');
			$context['bible_version'] = (string) ($scriptures[0]->bibleVersion ?? '');

			$context['title']           = (string) $row['studytitle'];
			$context['scripture']       = implode('; ', $refs);
			$context['existing_intro']  = (string) $row['studyintro'];
			$context['existing_text']   = (string) $row['studytext'];
			$context['existing_topics'] = implode(', ', array_column($this->msgTopics($id), 'name'));

			if ($teacher === 0) {
				$first   = $this->db->setQuery(
					$this->db->getQuery(true)
						->select($this->db->quoteName('teacher_id'))
						->from($this->db->quoteName('#__bsms_study_teachers'))
						->where($this->db->quoteName('study_id') . ' = ' . $id)
						->order($this->db->quoteName('ordering') . ' ASC')
						->setLimit(1)
				)->loadResult();
				$teacher = (int) $first;
			}

			if ($mediaId === 0) {
				$mediaId = (int) $this->db->setQuery(
					$this->db->getQuery(true)
						->select($this->db->quoteName('m.id'))
						->from($this->db->quoteName('#__bsms_mediafiles', 'm'))
						->join('INNER', $this->db->quoteName('#__bsms_servers', 's'), $this->db->quoteName('s.id') . ' = ' . $this->db->quoteName('m.server_id'))
						->where($this->db->quoteName('m.study_id') . ' = ' . $id)
						->whereIn('LOWER(' . $this->db->quoteName('s.type') . ')', ['youtube', 'vimeo'], \Joomla\Database\ParameterType::STRING)
						->order($this->db->quoteName('m.ordering') . ' ASC')
						->setLimit(1)
				)->loadResult();
			}
		} elseif (!$actor->authorise('core.create', 'com_proclaim.message') && !$actor->authorise('core.edit', 'com_proclaim.message')) {
			throw new \RuntimeException('Permission denied: AI Assist is on Proclaim\'s message form, which needs Create or Edit on Proclaim\'s message permissions.');
		}

		foreach (['title' => 'title', 'scripture' => 'scripture', 'studyintro' => 'existing_intro', 'studytext' => 'existing_text', 'topics' => 'existing_topics'] as $arg => $key) {
			if (\array_key_exists($arg, $arguments)) {
				$context[$key] = (string) $arguments[$arg];
			}
		}

		// As CwmmessageController::aiAssist() filters them (getString / getCmd).
		if (\array_key_exists('language', $arguments)) {
			$context['language'] = (string) preg_replace('/[^A-Za-z0-9-]/', '', (string) $arguments['language']);
		}

		if (\array_key_exists('bible_version', $arguments)) {
			$context['bible_version'] = (string) preg_replace('/[^A-Za-z0-9._-]/', '', (string) $arguments['bible_version']);
		}

		$context += ['language' => '', 'bible_version' => ''];

		// CwmmessageController::aiAssist(), lines 222-257.
		$context += ['video_title' => '', 'video_description' => '', 'video_tags' => [], 'video_chapters' => []];

		foreach (['generate_topics', 'generate_intro', 'generate_text', 'generate_chapters'] as $flag) {
			$context[$flag] = (bool) ($arguments[$flag] ?? true);
		}

		if (!$context['generate_topics'] && !$context['generate_intro'] && !$context['generate_text'] && !$context['generate_chapters']) {
			throw new \InvalidArgumentException('Every generate_* flag is false, so there is nothing to ask the AI for.');
		}

		if ($teacher > 0) {
			$context['teacher_name'] = (string) $this->msgName('#__bsms_teachers', 'teachername', $teacher);
		}

		if (!CwmaiHelper::isConfigured()) {
			throw new \RuntimeException('Proclaim\'s AI Assist is not configured on this site: there is no AI API key in Proclaim → Options '
				. '(AI section). A Super User can add one there. Nothing was sent anywhere.');
		}

		if ($mediaId > 0) {
			$media = $this->pcRow('#__bsms_mediafiles', $mediaId);

			if ($media === null) {
				throw new \InvalidArgumentException('No Proclaim media file with id ' . $mediaId . '.');
			}

			$this->pcRequireCampusAccess($actor, $media, 'Media file ' . $mediaId);
			$context['media_file_id'] = $mediaId;
			$context = array_merge($context, CwmaiHelper::getVideoContext($mediaId));
		}

		$key = (string) Cwmparams::getAdmin()->params->get('ai_api_key', '');

		try {
			$result = CwmaiHelper::generateSermonContent($context);
		} catch (\Throwable $e) {
			$msg = $key !== '' ? str_replace($key, '[api key]', $e->getMessage()) : $e->getMessage();

			throw new \RuntimeException('The AI provider call failed: ' . $msg);
		}

		$provider = (string) Cwmparams::getAdmin()->params->get('ai_provider', 'claude');

		return ToolResult::json([
			'provider'        => $provider,
			'message_id'      => $id ?: null,
			'media_file_id'   => $mediaId ?: null,
			'used_video_info' => ($context['video_title'] ?? '') !== '' || ($context['video_description'] ?? '') !== '',
			'suggestion'      => $this->pcRedactSecrets($result),
			'note'            => 'AI-generated suggestion; nothing was saved. Review it, then apply with update_proclaim_message '
				. '(studyintro, studytext, topics) and set_proclaim_media_file_chapters.',
		]);
	}
}
