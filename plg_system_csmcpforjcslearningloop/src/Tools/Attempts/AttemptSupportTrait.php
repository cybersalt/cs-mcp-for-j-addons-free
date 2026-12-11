<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Attempts;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Helper\QuizHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;

/**
 * Saved attempts (#__cslearningloop_attempts, 3.0.0). One row per quiz a
 * logged-in learner submitted; `answers` holds one entry per question asked:
 * a (article id), k (question key), given, correct.
 */
trait AttemptSupportTrait
{
	/** Null when the attempts table exists, otherwise the error to return. */
	protected function cslAttemptsCheck(): ?ToolResult
	{
		if ($this->cslState()['tables']['cslearningloop_attempts']) {
			return null;
		}

		return ToolResult::json([
			'ok'    => false,
			'error' => 'The #__cslearningloop_attempts table is missing. It came with CS Learning Loop 3.0.0; reinstall 3.0.0 or later.',
		], true);
	}

	/**
	 * Titles of the quizzes in attempt rows: article titles and topic titles.
	 *
	 * @param iterable<object|array> $rows rows with quiz_type and item_id
	 * @return array{article:array<int,string>,topic:array<int,string>}
	 */
	protected function cslQuizTitles(iterable $rows): array
	{
		$articles = [];
		$topics   = [];

		foreach ($rows as $row) {
			$row = (array) $row;

			if (($row['quiz_type'] ?? '') === 'topic') {
				$topics[] = (int) $row['item_id'];
			} else {
				$articles[] = (int) $row['item_id'];
			}
		}

		return [
			'article' => array_map(static fn (array $a): string => $a['title'], $this->cslArticles($articles)),
			'topic'   => array_map(static fn (array $t): string => $t['title'], $this->cslTopicsById($topics)),
		];
	}

	/**
	 * The current questions of these articles, keyed [article id][key], for
	 * resolving stored answers. A question since deleted is simply absent.
	 *
	 * @param int[] $articleIds
	 * @return array<int,array<string,array<string,mixed>>>
	 */
	protected function cslQuestionsByKey(array $articleIds): array
	{
		$out = [];

		foreach (array_unique($articleIds) as $articleId) {
			foreach (QuizHelper::prepareQuestions($this->cslStoredQuestions($articleId), $articleId) as $q) {
				$out[$articleId][$q['key']] = $q;
			}
		}

		return $out;
	}
}
