<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmtopicSuggestionHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * The message screen's "Suggest Topics" (CwmmessageController::suggestTopics()):
 * CwmtopicSuggestionHelper matches existing published topics in the intro +
 * study text, then pulls keyword suggestions from what is left. Local only,
 * no AI and nothing saved.
 */
final class SuggestMessageTopicsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MessageSupportTrait;

	public function getName(): string { return 'suggest_proclaim_message_topics'; }

	public function getDescription(): string
	{
		return 'Suggest topics for a Proclaim message from its text, like the Suggest Topics button on the message screen: '
			. 'existing published topics whose names appear in the intro and study text, and frequent keywords that are not '
			. 'topics yet. Pass message_id (uses its stored text) or studyintro/studytext. Nothing is saved and no AI is used; '
			. 'apply with update_proclaim_message fields.topics (ids, or names to create new topics).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'message_id' => ['type' => 'integer', 'description' => 'Use this message\'s stored intro and study text.'],
				'studyintro' => ['type' => 'string', 'description' => 'Intro text (HTML is stripped). Overrides the stored one.'],
				'studytext'  => ['type' => 'string', 'description' => 'Study text (HTML is stripped). Overrides the stored one.'],
			],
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

		$intro   = (string) ($arguments['studyintro'] ?? '');
		$text    = (string) ($arguments['studytext'] ?? '');
		$current = [];
		$id      = (int) ($arguments['message_id'] ?? 0);

		if ($id > 0) {
			$row = $this->pcRow('#__bsms_studies', $id);

			if ($row === null) {
				throw new \InvalidArgumentException('No Proclaim message with id ' . $id . '.');
			}

			$this->pcRequireCampusAccess($actor, $row, 'Message ' . $id);

			if (!$this->pcSeesAllStates($actor) && !\in_array((int) $row['published'], [1, 2], true)) {
				throw new \InvalidArgumentException('No Proclaim message with id ' . $id . ' that your account may see.');
			}

			$intro   = \array_key_exists('studyintro', $arguments) ? $intro : (string) $row['studyintro'];
			$text    = \array_key_exists('studytext', $arguments) ? $text : (string) $row['studytext'];
			$current = array_column($this->msgTopics($id), 'id');
		}

		// CwmmessageController::suggestTopics(), lines 179-186.
		$plain = strip_tags($intro . ' ' . $text);

		if (trim($plain) === '') {
			throw new \InvalidArgumentException('There is no text to suggest topics from: pass message_id of a message with an intro or study text, or studyintro/studytext.');
		}

		$existing  = CwmtopicSuggestionHelper::matchExistingTopics($plain);
		$suggested = CwmtopicSuggestionHelper::extractKeywordSuggestions($plain, array_column($existing, 'text'));

		$matched = [];

		foreach ($existing as $topic) {
			$matched[] = ['id' => (int) $topic['id'], 'name' => (string) $topic['text'], 'already_on_message' => \in_array((int) $topic['id'], $current, true)];
		}

		return ToolResult::json([
			'message_id'         => $id ?: null,
			'existing_topics'    => $matched,
			'keyword_suggestions' => array_values($suggested),
			'note'               => 'Suggestions only; nothing was saved. To apply, pass the topic ids (and any keywords you want as new topics) in update_proclaim_message fields.topics, together with the topics the message already has: the list replaces them.',
		]);
	}
}
