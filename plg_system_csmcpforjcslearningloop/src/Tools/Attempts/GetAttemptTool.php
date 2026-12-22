<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Attempts;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Helper\BlankText;
use Cybersalt\Component\CSLearningLoop\Administrator\Helper\QuestionVersions;
use Cybersalt\Component\CSLearningLoop\Administrator\Helper\QuizGrader;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\QuestionSupportTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/** One saved attempt with each answer set against its question. */
final class GetAttemptTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use QuestionSupportTrait;
	use AttemptSupportTrait;

	public function getName(): string { return 'get_cslearningloop_attempt'; }

	public function getDescription(): string
	{
		return 'One saved quiz attempt: learner, quiz, score, pass mark, date, and every question asked with what the learner '
			. 'answered and whether it was right, with the question as it was when it was asked (for results saved before 4.1: as '
			. 'it is now; a question deleted since is marked), and how long it took when that is known. The '
			. 'learner\'s answers and the correct answer are included where you may see that article\'s answer key.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['attempt_id' => ['type' => 'integer']],
			'required'             => ['attempt_id'],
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
		$this->cslRequire($actor, 'view');

		$db  = $this->db;
		$id  = $this->requirePositiveInt($arguments, 'attempt_id');
		$row = $db->setQuery(
			$db->createQuery()
				->select('a.*')
				->select($db->quoteName(['u.name', 'u.username'], ['user_name', 'username']))
				->from($db->quoteName(self::CSL_ATTEMPTS, 'a'))
				->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('a.user_id'))
				->where($db->quoteName('a.id') . ' = :id')
				->bind(':id', $id, ParameterType::INTEGER)
		)->loadAssoc();

		if (!$row) {
			throw new \InvalidArgumentException('Attempt ' . $id . ' does not exist. list_cslearningloop_attempts lists them.');
		}

		$answers   = json_decode((string) $row['answers'], true) ?: [];
		$articles  = array_map(static fn ($e): int => (int) ($e['a'] ?? 0), $answers);
		$questions = $this->cslQuestionsByKey($articles);
		$versions  = QuestionVersions::load($db, array_map(static fn ($e): string => (string) ($e['v'] ?? ''), $answers));
		$rows      = $this->cslArticles($articles);
		$writer    = $this->cslCanWrite($actor);
		$titles    = $this->cslQuizTitles([$row]);
		$out       = [];

		foreach ($answers as $n => $entry) {
			$aid  = (int) ($entry['a'] ?? 0);
			$key  = (string) ($entry['k'] ?? '');
			$then = $versions[(string) ($entry['v'] ?? '')] ?? null;
			$q    = $then ?? $questions[$aid][$key] ?? null;
			// What a learner got right is the answer key, so it is shown only where the key may be seen.
			$mayKey = $writer || (isset($rows[$aid]) && $this->cslCanEditArticle($actor, $aid, $rows[$aid]['created_by']));
			$item   = [
				'n'           => $n + 1,
				'article_id'  => $aid,
				'question_id' => $key,
				'given'       => $mayKey ? $this->cslLearnerAnswer((string) ($q['question_type'] ?? ''), (string) ($entry['given'] ?? '')) : '(hidden: you may not see the answers of this article)',
				'correct'     => \array_key_exists('correct', $entry) && $entry['correct'] === null
					? 'waiting to be marked (Components → CS Learning Loop Pro → Written Answers)'
					: (bool) ($entry['correct'] ?? false),
			];

			// Index lists, letters and the like as the learner saw them (option texts, items …).
			if ($mayKey && $q !== null && ($label = $this->cslAnswerLabel($q, $item['given'])) !== '' && $label !== $item['given']) {
				$item['given_as_text'] = $label;
			}

			if ($q === null) {
				$item['question'] = '(no longer in the article)';
			} elseif (!isset($rows[$aid]) || !$this->cslMayReadQuestions($actor, $aid, $rows[$aid]['created_by'], $rows[$aid]['access'])) {
				// The same rule as the question list: an article at an access level you lack, and may not edit.
				$item['question'] = '(hidden: an article at an access level you don\'t have)';
			} else {
				$item['question_type'] = $q['question_type'];
				$item['question']      = $mayKey ? $q['question_text'] : BlankText::text($q);

				if ($mayKey) {
					$item[$then === null ? 'correct_answer_now' : 'correct_answer'] = QuizGrader::correctLabel($q);
				}

				if ($then !== null && $then != ($questions[$aid][$key] ?? null)) {
					$item['changed_since'] = isset($questions[$aid][$key]) ? 'the question was edited after this attempt' : 'the question is no longer in the article';
				}
			}

			$out[] = $item;
		}

		return ToolResult::json([
			'id'            => (int) $row['id'],
			'user'          => ['id' => (int) $row['user_id'], 'name' => mb_substr((string) ($row['user_name'] ?? '(deleted user)'), 0, 100), 'username' => mb_substr((string) ($row['username'] ?? ''), 0, 100)],
			'quiz_type'     => (string) $row['quiz_type'],
			'item_id'       => (int) $row['item_id'],
			'quiz_title'    => $titles[$row['quiz_type'] === 'topic' ? 'topic' : 'article'][(int) $row['item_id']] ?? '(deleted)',
			'score'         => (int) $row['score'],
			'total'         => (int) $row['total'],
			'percentage'    => (float) $row['percentage'],
			'passing_score' => (int) $row['passing_score'],
			'passed'        => (int) $row['passed'] === 1,
			'created'       => (string) $row['created'],
			'seconds_taken' => !empty($row['started']) ? max(0, strtotime((string) $row['created']) - strtotime((string) $row['started'])) : 'not known (only quizzes with a start screen, and retakes)',
			'answers'       => $out,
			'note'          => self::CSL_LEARNER_TEXT_NOTICE,
		]);
	}
}
