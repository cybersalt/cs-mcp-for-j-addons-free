<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\QuestionSupportTrait;
use Joomla\CMS\User\User;

/** The Quiz Questions subform's "+" button, for one or more questions. */
final class AddQuestionsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use QuestionSupportTrait;
	use QuestionInputTrait;

	public function getName(): string { return 'add_cslearningloop_quiz_questions'; }

	public function getDescription(): string
	{
		return 'Add quiz questions to an article (its Quiz Questions field). With CS Learning Loop Pro on, also ordering '
			. '(pro_items), matching (pro_pairs), numeric (pro_number, pro_tolerance, pro_unit), image_answers (option_a-d captions + '
			. 'pro_image_a-d + correct_answers), essay (optional pro_model_answer; marked by a person) and hotspot (pro_hotspot_image + '
			. 'pro_hotspot_area "x,y,w,h" %). Types: multiple_choice (options a-d, '
			. 'correct_answers = every right letter, learners must tick exactly those), best_answer (options, correct_answer = '
			. 'one letter), true_false (correct_answer "true"/"false"), fill_blank (correct_answer_text, matched without regard '
			. 'to case). Each gets a fixed question_id. All are checked first; if one is wrong nothing is saved. dry_run checks without saving. A question whose '
			. 'text the article already has is refused (the quiz would ask it once). Show Quiz is not switched on by this; '
			. 'use set_cslearningloop_article_quiz_settings. Needs edit rights on the article.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_id' => ['type' => 'integer'],
				'questions'  => ['type' => 'array', 'items' => $this->cslQuestionSchema(), 'description' => 'Questions to add, in order.'],
				'position'   => ['type' => 'integer', 'description' => 'Insert before this 1-based position. Default: at the end.'],
				'dry_run'    => ['type' => 'boolean', 'description' => 'Check the questions and show them as they would be saved, without saving. Default false.'],
			],
			'required'             => ['article_id', 'questions'],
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
		$this->cslRequire($actor, 'write');

		$articleId = $this->requirePositiveInt($arguments, 'article_id');
		$article   = $this->cslEditableArticle($actor, $articleId, 'questions');
		$input     = $arguments['questions'] ?? null;
		$dryRun    = $this->cslBool($arguments, 'dry_run', false);

		if (!\is_array($input) || $input === [] || array_is_list($input) === false) {
			throw new \InvalidArgumentException('questions must be a non-empty list of question objects.');
		}

		// A dry run reads the rows as stored: numbering them (assignQuestionIds) would write.
		$rows = $dryRun ? $this->cslStoredQuestions($articleId) : $this->cslNumberedQuestions($articleId);
		$new  = $this->cslCheckNewQuestions($input, $rows);

		if ($dryRun) {
			return ToolResult::json([
				'ok'        => true,
				'dry_run'   => true,
				'article'   => ['id' => $articleId, 'title' => $article['title']],
				'would_add' => array_map(fn (array $r, int $i): array => $this->cslQuestionView($r, \count($rows) + $i + 1, true), $new, array_keys($new)),
				'note'      => 'Nothing was saved. Every question passed the checks; call again without dry_run to save them.',
			]);
		}

		$at = min(\count($rows) + 1, $this->cslInt($arguments, 'position', \count($rows) + 1, 1, 100000)) - 1;
		array_splice($rows, $at, 0, $new);

		$stored = $this->cslWriteQuestions($articleId, $rows, $actor);
		$added  = [];

		foreach (\array_slice($stored, $at, \count($new)) as $i => $row) {
			$added[] = $this->cslQuestionView($row, $at + $i + 1, true);
		}

		return ToolResult::json(array_filter([
			'ok'              => true,
			'article'         => ['id' => $articleId, 'title' => $article['title']],
			'added'           => $added,
			'total_questions' => \count($stored),
			'note'            => $this->cslFieldValue($this->cslFieldId('show'), $articleId) === '1' ? null
				: 'Show Quiz is off for this article, so no quiz shows at its end yet (set_cslearningloop_article_quiz_settings show_quiz: true). The questions can already be used by topic quizzes.',
		], static fn ($v): bool => $v !== null));
	}
}
