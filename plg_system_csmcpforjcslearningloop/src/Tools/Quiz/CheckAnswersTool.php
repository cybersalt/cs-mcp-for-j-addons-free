<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Quiz;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Helper\AttemptHelper;
use Cybersalt\Component\CSLearningLoop\Administrator\Helper\BlankText;
use Cybersalt\Component\CSLearningLoop\Administrator\Helper\QuizGrader;
use Cybersalt\Component\CSLearningLoop\Administrator\Helper\QuizHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\QuestionSupportTrait;
use Joomla\CMS\User\User;

/**
 * The marking of the quiz.submit task (site QuizController), with CS
 * Learning Loop's own QuizGrader, on answers given here. Nothing is
 * saved: an attempt belongs to a learner who took the quiz.
 */
final class CheckAnswersTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use QuestionSupportTrait;

	public function getName(): string { return 'check_cslearningloop_quiz_answers'; }

	public function getDescription(): string
	{
		return 'Mark answers to quiz questions with CS Learning Loop\'s own marking, without saving an attempt: e.g. to '
			. 'test that a Multiple Choice key is right, or what a fill-in-the-blank accepts. answers: [{article_id, '
			. 'question_id, answer}], answer being a letter (a-d), "true"/"false", text, or for Multiple Choice the ticked '
			. 'letters as "a,c" (exactly the right ones count). For blanks inside the question text: a JSON list with one text '
			. 'per blank, \'["sun","east"]\' (every blank must be right). CS Learning Loop Pro types: numeric a number; '
			. 'image_answers letters like Multiple Choice; ordering and matching the positions shown by preview_cslearningloop_quiz '
			. '(ordering: the items\' positions in the right order, e.g. "2,0,1"; matching: for each left item the position of its '
			. 'right item); hotspot "x,y" in percent; essay is marked by a person, so it comes back as pending. With passing_score '
			. 'from quiz_type/item_id it also says pass or fail. Only for articles whose answers you may see (edit rights on the '
			. 'article, or CS Learning Write).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'answers'   => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'article_id'  => ['type' => 'integer'],
							'question_id' => ['type' => 'string'],
							'answer'      => ['type' => 'string', 'description' => 'A letter a-d, "true"/"false", text, for Multiple Choice the ticked letters as "a,c", for blanks in the question text \'["sun","east"]\'.'],
						],
						'required'             => ['article_id', 'question_id'],
						'additionalProperties' => false,
					],
				],
				'quiz_type' => ['type' => 'string', 'enum' => ['article', 'topic'], 'description' => 'Optional: whose pass mark applies.'],
				'item_id'   => ['type' => 'integer', 'description' => 'Article or topic id for the pass mark.'],
			],
			'required'             => ['answers'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->cslRefuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'view');

		$answers = $arguments['answers'] ?? null;

		if (!\is_array($answers) || $answers === [] || \count($answers) > 500) {
			throw new \InvalidArgumentException('answers must be a list of 1 to 500 {article_id, question_id, answer}.');
		}

		$writer   = $this->cslCanWrite($actor);
		$cache    = [];
		$score    = 0;
		$results  = [];

		foreach (array_values($answers) as $n => $a) {
			if (!\is_array($a) || array_diff(array_keys($a), ['article_id', 'question_id', 'answer']) !== []) {
				throw new \InvalidArgumentException('answers[' . $n . '] has only article_id, question_id and answer. Nothing was marked.');
			}

			$articleId  = $this->requirePositiveInt($a, 'article_id');
			$questionId = (string) ($a['question_id'] ?? '');

			if (!isset($cache[$articleId])) {
				$article = $this->cslArticles([$articleId])[$articleId] ?? null;

				if ($article === null) {
					throw new \InvalidArgumentException('answers[' . $n . ']: article ' . $articleId . ' does not exist.');
				}

				$keyed = [];

				foreach (QuizHelper::prepareQuestions($this->cslStoredQuestions($articleId), $articleId) as $q) {
					$keyed[$q['key']] = $q;
				}

				// Marking tells right from wrong, so letter-by-letter calls would give the key away:
				// only for someone who may see this article's answers anyway.
				if (!$writer && !$this->cslCanEditArticle($actor, $articleId, $article['created_by'])) {
					throw new \RuntimeException('answers[' . $n . ']: you may not see the answers of article ' . $articleId . ' (it needs edit rights on the '
						. 'article in Joomla\'s Articles, or CS Learning Loop Write permission), so its questions are not marked here. Nothing was marked.');
				}

				$cache[$articleId] = $keyed;
			}

			$question = $cache[$articleId][$questionId] ?? null;

			if ($question === null) {
				throw new \InvalidArgumentException('answers[' . $n . ']: article ' . $articleId . ' has no question "' . $questionId . '" the quiz asks.');
			}

			$given = $a['answer'] ?? '';
			$given = \is_array($given) && BlankText::has($question) ? (string) json_encode(array_values($given), JSON_UNESCAPED_UNICODE) : $given;
			$given = \is_array($given) ? implode(',', array_map('strval', $given)) : (\is_bool($given) ? ($given ? 'true' : 'false') : (string) $given);
			$given = mb_substr(trim($given), 0, method_exists(QuizGrader::class, 'maxAnswerLength') ? QuizGrader::maxAnswerLength($question) : 500);

			// The page sends true/false answers lower-case; accept "True" here too.
			if ($question['question_type'] === 'true_false') {
				$given = strtolower($given);
			}

			$mark    = method_exists(QuizGrader::class, 'mark') ? QuizGrader::mark($question, $given) : QuizGrader::isCorrect($question, $given);
			$correct = $mark === true;
			$score  += $correct ? 1 : 0;
			$result  = ['article_id' => $articleId, 'question_id' => $questionId, 'given' => $given, 'correct' => $correct];

			if ($mark === null) {
				$result['pending'] = 'marked by a person (Components → CS Learning Loop Pro → Written Answers) after a logged-in learner submits it';
			}

			if (($label = $this->cslAnswerLabel($question, $given)) !== '' && $label !== $given) {
				$result['given_as_text'] = $label;
			}

			if (BlankText::has($question)) {
				$result['blanks_right'] = QuizGrader::markBlanks($question, $given);
			}

			$result['correct_answer'] = QuizGrader::correctLabel($question);
			$result['explanation']    = (string) $question['explanation'];

			$results[] = $result;
		}

		$total      = \count($results);
		$percentage = AttemptHelper::percentage($score, $total);
		$out        = ['score' => $score, 'total' => $total, 'percentage' => $percentage];

		$quizType = (string) ($arguments['quiz_type'] ?? '');

		if ($quizType !== '' && !empty($arguments['item_id'])) {
			$itemId = $this->requirePositiveInt($arguments, 'item_id');

			if ($quizType === 'article') {
				$stored = $this->cslFieldValue($this->cslFieldId('score'), $itemId);
				$pass   = QuizHelper::passingScore(($stored === null || $stored === '') ? null : (int) $stored);
			} else {
				$stored = (string) ($this->cslTopic($itemId)['quiz_passing_score'] ?? '');
				$pass   = QuizHelper::passingScore($stored === '' ? null : (int) $stored);
			}

			$out['passing_score'] = $pass;
			$out['passed']        = AttemptHelper::passed($percentage, $pass);
		}

		return ToolResult::json($out + ['results' => $results, 'saved' => false]);
	}
}
