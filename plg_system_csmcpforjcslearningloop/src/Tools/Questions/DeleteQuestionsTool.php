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

/**
 * The subform's "−" button. A deleted question is also taken out of every
 * topic's picks; otherwise a topic set to "Only the ones I pick" would keep a
 * pick that matches nothing. Saved attempts keep their answers (history).
 */
final class DeleteQuestionsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use QuestionSupportTrait;

	public function getName(): string { return 'delete_cslearningloop_quiz_questions'; }

	public function getDescription(): string
	{
		return 'Remove quiz questions from an article by question_id. They are also removed from every topic quiz\'s picked '
			. 'questions. Saved attempts are kept. Needs edit rights on the article.';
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

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'write');

		$articleId = $this->requirePositiveInt($arguments, 'article_id');
		$article   = $this->cslEditableArticle($actor, $articleId, 'questions');
		$ids       = $arguments['question_ids'] ?? null;

		if (!\is_array($ids) || $ids === []) {
			throw new \InvalidArgumentException('question_ids must be a non-empty list.');
		}

		$ids  = array_values(array_unique(array_map('strval', $ids)));
		$rows = $this->cslNumberedQuestions($articleId);

		foreach ($ids as $id) {
			$this->cslQuestionIndex($rows, $id, $articleId);
		}

		$removed = [];
		$keep    = [];

		foreach ($rows as $row) {
			if (\in_array((string) $row['question_id'], $ids, true)) {
				$removed[] = ['question_id' => (string) $row['question_id'], 'question_text' => (string) ($row['question_text'] ?? '')];
			} else {
				$keep[] = $row;
			}
		}

		$this->cslWriteQuestions($articleId, $keep, $actor);
		$topics = $this->cslRemovePicks(array_map(static fn (string $id): string => $articleId . ':' . $id, $ids));

		return ToolResult::json(array_filter([
			'ok'                    => true,
			'article'               => ['id' => $articleId, 'title' => $article['title']],
			'removed'               => $removed,
			'questions_left'        => \count($keep),
			'unpicked_from_topics'  => $topics,
		], static fn ($v): bool => $v !== []));
	}
}
