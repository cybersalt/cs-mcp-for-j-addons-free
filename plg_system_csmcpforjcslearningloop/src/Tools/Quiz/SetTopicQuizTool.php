<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Quiz;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\QuestionSupportTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\QuizSettingsTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Topics\TopicSupportTrait;
use Joomla\CMS\User\User;

/**
 * Save on the topic's Quiz tab, through the Topic model. Picks are passed to
 * TopicModel::save() as an array, which is the only shape it keeps (it
 * json-encodes and validates them itself); every pick must be a question in
 * the topic's picker list.
 */
final class SetTopicQuizTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use QuestionSupportTrait;
	use QuizSettingsTrait;
	use TopicSupportTrait;
	use TopicPoolTrait;

	public function getName(): string { return 'set_cslearningloop_topic_quiz'; }

	public function getDescription(): string
	{
		return 'Change a topic\'s quiz (its Quiz tab): show_quiz, passing_score (0-100, -1 = Options default), '
			. 'num_questions (0 = all), order (random / sequential / round_robin), its own settings (practice mode, start screen, '
			. 'result messages …) instead of the Options defaults, questions_to_use (all / picked), and the '
			. 'picked questions: picked replaces the list, add_picks and remove_picks change it. A pick is '
			. '"article_id:question_id" (get_cslearningloop_topic_quiz lists them) and must be a question of an article in the '
			. 'topic. With questions_to_use picked and nothing picked, every question is used. Picking needs CS Learning '
			. 'Loop Pro (without it, quizzes use every question). Needs Edit.';
	}

	public function getInputSchema(): array
	{
		$ref = ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '"article_id:question_id" refs.'];

		return [
			'type'       => 'object',
			'properties' => [
				'topic_id'         => ['type' => 'integer'],
				'show_quiz'        => ['type' => 'boolean'],
				'passing_score'    => ['type' => 'integer', 'description' => '0-100, or -1 for the Options default.'],
				'num_questions'    => ['type' => 'integer', 'description' => '0 = all.'],
				'order'            => ['type' => 'string', 'enum' => self::CSL_ORDERS],
				'questions_to_use' => ['type' => 'string', 'enum' => ['all', 'picked']],
				'picked'           => $ref + ['description' => 'Replace the picked list.'],
				'add_picks'        => $ref,
				'remove_picks'     => $ref,
				'settings'         => $this->cslQuizSettingsSchema(true),
			],
			'required'             => ['topic_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'write', 'core.edit');

		$topicId = $this->requirePositiveInt($arguments, 'topic_id');
		$current = $this->cslTopic($topicId);

		// The Quiz tab's plain settings, checked by the topic form rules.
		$plain = array_filter([
			'show_quiz'          => $arguments['show_quiz'] ?? null,
			'quiz_passing_score' => $arguments['passing_score'] ?? null,
			'quiz_num_questions' => $arguments['num_questions'] ?? null,
			'quiz_order'         => $arguments['order'] ?? null,
		], static fn ($v): bool => $v !== null);

		$data = $this->cslTopicData($plain, $current);

		if (isset($arguments['questions_to_use'])) {
			if (!\in_array($arguments['questions_to_use'], ['all', 'picked'], true)) {
				throw new \InvalidArgumentException('questions_to_use must be all or picked.');
			}

			$data['quiz_pick'] = $arguments['questions_to_use'] === 'picked' ? 1 : 0;
		}

		// In the topic's params, beside its other options (patched, never replaced).
		if (\array_key_exists('settings', $arguments)) {
			$params         = (array) json_decode((string) ($current['params'] ?? ''), true);
			$data['params'] = $this->cslPatchQuizSettings($params, $arguments['settings'], true) + $params;
		}

		$picksChanged = isset($arguments['picked']) || isset($arguments['add_picks']) || isset($arguments['remove_picks']);

		// Hand-picked questions are a CS Learning Loop Pro feature; going back to "all" is always allowed.
		if ($picksChanged || ($data['quiz_pick'] ?? 0) === 1) {
			$this->cslRequirePro('Picking the questions a topic quiz uses');
		}
		$before       = $this->cslPicks($current['quiz_questions'] ?? null);
		$picks        = $before;

		if ($picksChanged) {
			if (isset($arguments['picked'])) {
				$picks = $this->cslRefList($arguments['picked'], 'picked');
			}

			if (isset($arguments['add_picks'])) {
				$picks = array_values(array_unique(array_merge($picks, $this->cslRefList($arguments['add_picks'], 'add_picks'))));
			}

			if (isset($arguments['remove_picks'])) {
				$picks = array_values(array_diff($picks, $this->cslRefList($arguments['remove_picks'], 'remove_picks')));
			}

			$valid = [];

			foreach ($this->cslTopicPool($topicId) as $article) {
				foreach ($article['questions'] as $q) {
					$valid[$article['id'] . ':' . $q['key']] = true;
				}
			}

			$new     = array_diff($picks, $before);
			$unknown = array_values(array_filter($new, static fn (string $r): bool => !isset($valid[$r])));

			if ($unknown !== []) {
				throw new \InvalidArgumentException('Not a question of an article in this topic: ' . implode(', ', $unknown)
					. '. get_cslearningloop_topic_quiz lists the refs. Nothing was saved.');
			}

			$data['quiz_questions'] = $picks;
		}

		if ($data === []) {
			throw new \InvalidArgumentException('Pass at least one setting to change.');
		}

		$data += [
			'id'        => $topicId,
			'title'     => (string) $current['title'],
			'alias'     => (string) $current['alias'],
			'parent_id' => (int) $current['parent_id'],
		];

		$row   = $this->cslSaveTopic($data, $actor);
		$after = $this->cslPicks($row['quiz_questions'] ?? null);
		$view  = $this->cslTopicView($row);

		return ToolResult::json(array_filter([
			'ok'      => true,
			'topic'   => ['id' => $topicId, 'title' => (string) $row['title']],
			'quiz'    => $view['quiz'],
			'settings' => isset($arguments['settings']) ? $this->cslQuizSettingsView((array) json_decode((string) $row['params'], true), true) : null,
			'picks'   => $picksChanged ? ['added' => array_values(array_diff($after, $before)), 'removed' => array_values(array_diff($before, $after)), 'now' => $after] : null,
			'note'    => (int) $row['quiz_pick'] === 1 && $after === [] ? 'Questions to use is "picked" but nothing is picked, so every question is used.' : null,
			'warning' => $row['_warning'] ?? null,
		], static fn ($v): bool => $v !== null));
	}
}
