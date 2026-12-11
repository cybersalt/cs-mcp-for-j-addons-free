<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Pro;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Attempts\AttemptSupportTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\QuestionSupportTrait;
use Joomla\CMS\User\User;

/**
 * CS Learning Loop Pro's Written Answers screen (ReviewsModel): every
 * answer in a saved attempt whose "correct" is still null, oldest first, with
 * the question and its model answer.
 */
final class ListWrittenAnswersTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use QuestionSupportTrait;
	use AttemptSupportTrait;
	use ProSupportTrait;

	/** Attempts read per call; the Pro screen reads 100. */
	private const MAX_ATTEMPTS = 1000;

	public function getName(): string { return 'list_cslearningloop_written_answers'; }

	public function getDescription(): string
	{
		return 'CS Learning Loop Pro\'s Written Answers screen: learners\' essay answers waiting to be marked, oldest first, '
			. 'each with its attempt id and answer number (for mark_cslearningloop_written_answers), learner, quiz, the question, the '
			. 'learner\'s answer and the model answer. Optional article_id narrows it to one article\'s questions. Needs CS '
			. 'Learning Loop Pro\'s Access Administration Interface permission, as its screen does.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_id' => ['type' => 'integer', 'description' => 'Only answers to this article\'s questions.'],
				'limit'      => ['type' => 'integer', 'description' => 'Default 50, max 200.'],
				'offset'     => ['type' => 'integer'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck() ?? $this->cslAttemptsCheck()) {
			return $error;
		}

		$this->cslRefuseUnknownArguments($arguments);
		$this->cslRequireProComponent('The Written Answers list');
		$this->cslRequireProAccess($actor);

		$articleFilter = $this->cslInt($arguments, 'article_id', 0, 0, 2147483647);
		$db            = $this->db;
		$rows          = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['a.id', 'a.user_id', 'a.quiz_type', 'a.item_id', 'a.answers', 'a.created']))
				->select($db->quoteName(['u.name', 'u.username'], ['user_name', 'username']))
				->from($db->quoteName(self::CSL_ATTEMPTS, 'a'))
				->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('a.user_id'))
				->where($db->quoteName('a.pending') . ' > 0')
				->order($db->quoteName('a.created') . ' ASC')
				->order($db->quoteName('a.id') . ' ASC'),
			0,
			self::MAX_ATTEMPTS
		)->loadAssocList() ?: [];

		// Flatten to one row per waiting answer first, so paging counts answers, not attempts.
		$waiting = [];

		foreach ($rows as $row) {
			foreach (json_decode((string) $row['answers'], true) ?: [] as $n => $entry) {
				if (!\is_array($entry) || !\array_key_exists('correct', $entry) || $entry['correct'] !== null) {
					continue;
				}

				$aid = (int) ($entry['a'] ?? 0);

				if ($articleFilter && $aid !== $articleFilter) {
					continue;
				}

				$waiting[] = ['row' => $row, 'n' => (int) $n, 'entry' => $entry, 'article_id' => $aid];
			}
		}

		$page      = \array_slice($waiting, $this->cslOffset($arguments), $this->cslLimit($arguments));
		$articles  = array_map(static fn (array $w): int => $w['article_id'], $page);
		$questions = $this->cslQuestionsByKey($articles);
		$titles    = $this->cslQuizTitles(array_map(static fn (array $w): array => $w['row'], $page));
		$reviewer  = $this->cslCanReview($actor);
		$out       = [];

		foreach ($page as $w) {
			$row  = $w['row'];
			$aid  = $w['article_id'];
			$key  = (string) ($w['entry']['k'] ?? '');
			$q    = $questions[$aid][$key] ?? null;
			$type = (string) ($q['question_type'] ?? 'essay');

			$out[] = [
				'attempt_id'    => (int) $row['id'],
				'answer_n'      => $w['n'] + 1,
				'created'       => (string) $row['created'],
				'learner'       => ['id' => (int) $row['user_id'], 'name' => mb_substr((string) ($row['user_name'] ?? '(deleted user)'), 0, 100), 'username' => mb_substr((string) ($row['username'] ?? ''), 0, 100)],
				'quiz_type'     => (string) $row['quiz_type'],
				'quiz_title'    => $titles[$row['quiz_type'] === 'topic' ? 'topic' : 'article'][(int) $row['item_id']] ?? '(deleted)',
				'article_id'    => $aid,
				'question_id'   => $key,
				'question_type' => $type,
				'question'      => $q['question_text'] ?? '(no longer in the article)',
				// Pro's Written Answers screen shows both to everyone it lets in.
				'answer'        => $this->cslLearnerAnswer($type, (string) ($w['entry']['given'] ?? '')),
				'model_answer'  => (string) ($q['pro_model_answer'] ?? ''),
			];
		}

		return ToolResult::json([
			'total_waiting' => \count($waiting),
			'count'         => \count($out),
			'may_mark'      => $reviewer,
			'answers'       => $out,
			'note'          => self::CSL_LEARNER_TEXT_NOTICE . (\count($rows) === self::MAX_ATTEMPTS ? ' Only the oldest ' . self::MAX_ATTEMPTS . ' attempts with waiting answers were read.' : ''),
		]);
	}
}
