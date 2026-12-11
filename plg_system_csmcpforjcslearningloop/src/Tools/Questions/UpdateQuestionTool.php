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

/** Editing one row of the Quiz Questions subform. The question keeps its id, so attempts and picks still point at it. */
final class UpdateQuestionTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use QuestionSupportTrait;
	use QuestionInputTrait;

	public function getName(): string { return 'update_cslearningloop_quiz_question'; }

	public function getDescription(): string
	{
		return 'Change one quiz question of an article, found by its question_id (get_cslearningloop_article_quiz lists them). '
			. 'Pass only what changes in `changes` (same keys as add_cslearningloop_quiz_questions); the rest is kept and the whole '
			. 'question is checked again. The question keeps its id, so topic picks and saved attempts still point at it. '
			. 'Needs edit rights on the article.';
	}

	public function getInputSchema(): array
	{
		$changes = $this->cslQuestionSchema();
		unset($changes['required']);

		return [
			'type'       => 'object',
			'properties' => [
				'article_id'  => ['type' => 'integer'],
				'question_id' => ['type' => 'string'],
				'changes'     => $changes,
			],
			'required'             => ['article_id', 'question_id', 'changes'],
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

		$articleId  = $this->requirePositiveInt($arguments, 'article_id');
		$questionId = $this->requireString($arguments, 'question_id');
		$changes    = $arguments['changes'] ?? null;
		$article    = $this->cslEditableArticle($actor, $articleId, 'questions');

		if (!\is_array($changes) || $changes === []) {
			throw new \InvalidArgumentException('changes must be an object with at least one key to change.');
		}

		unset($changes['question_id']);

		$rows  = $this->cslNumberedQuestions($articleId);
		$index = $this->cslQuestionIndex($rows, $questionId, $articleId);
		$row   = $this->cslNormaliseQuestion($changes, $rows[$index], 'question ' . $questionId);
		$text  = $this->cslNormalText($row['question_text']);

		foreach ($rows as $i => $other) {
			if ($i !== $index && $this->cslNormalText((string) ($other['question_text'] ?? '')) === $text) {
				throw new \InvalidArgumentException('Question ' . ($i + 1) . ' of the article already has this text; the quiz would ask it once. Nothing was saved.');
			}
		}

		$before       = $this->cslQuestionView($rows[$index], $index + 1, true);
		$rows[$index] = $row;
		$stored       = $this->cslWriteQuestions($articleId, $rows, $actor);
		$after        = $this->cslQuestionView($stored[$index], $index + 1, true);
		$diff         = [];

		foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
			if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
				$diff[$key] = ['before' => $before[$key] ?? null, 'after' => $after[$key] ?? null];
			}
		}

		return ToolResult::json([
			'ok'       => true,
			'article'  => ['id' => $articleId, 'title' => $article['title']],
			'changes'  => $diff,
			'question' => $after,
		]);
	}
}
