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

/** The subform's move buttons: the order questions are asked in at the end of the article. */
final class ReorderQuestionsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use QuestionSupportTrait;

	public function getName(): string { return 'reorder_cslearningloop_quiz_questions'; }

	public function getDescription(): string
	{
		return 'Put an article\'s quiz questions in a new order: pass question_ids first to last. Questions not listed '
			. 'follow in their current order. The article quiz asks them in this order; sequential and round-robin topic '
			. 'quizzes use it too. Ids do not change. Needs edit rights on the article.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_id'   => ['type' => 'integer'],
				'question_ids' => ['type' => 'array', 'items' => ['type' => 'string']],
			],
			'required'             => ['article_id', 'question_ids'],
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
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'write');

		$articleId = $this->requirePositiveInt($arguments, 'article_id');
		$this->cslEditableArticle($actor, $articleId, 'questions');
		$ids = $arguments['question_ids'] ?? null;

		if (!\is_array($ids) || $ids === []) {
			throw new \InvalidArgumentException('question_ids must be a non-empty list.');
		}

		$ids   = array_values(array_unique(array_map('strval', $ids)));
		$rows  = $this->cslNumberedQuestions($articleId);
		$first = [];

		foreach ($ids as $id) {
			$first[] = $rows[$this->cslQuestionIndex($rows, $id, $articleId)];
		}

		$rest   = array_values(array_filter($rows, static fn (array $r): bool => !\in_array((string) $r['question_id'], $ids, true)));
		$stored = $this->cslWriteQuestions($articleId, array_merge($first, $rest), $actor);

		return ToolResult::json([
			'ok'    => true,
			'order' => array_map(
				static fn (array $r, int $i): array => ['position' => $i + 1, 'question_id' => (string) $r['question_id'], 'question_text' => (string) $r['question_text']],
				$stored,
				array_keys($stored)
			),
		]);
	}
}
