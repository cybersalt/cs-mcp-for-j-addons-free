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
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\QuestionSupportTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Reporting over the saved attempts: per quiz, and per question for one quiz
 * (from each attempt's answers). The dashboard's "popular topics" counts
 * articles per topic; this adds what learners actually took.
 */
final class GetQuizStatsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use QuestionSupportTrait;
	use AttemptSupportTrait;

	public function getName(): string { return 'get_cslearningloop_quiz_stats'; }

	public function getDescription(): string
	{
		return 'Quiz results across learners. Without item_id: one row per quiz (article or topic) with attempts, learners, '
			. 'pass rate (of attempts and of learners) and average score, most attempted first, plus topics by article count '
			. '(the dashboard\'s popular topics). With quiz_type + item_id: that quiz\'s numbers and each question\'s right-'
			. 'answer rate, hardest first. Optional since date (YYYY-MM-DD).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'quiz_type' => ['type' => 'string', 'enum' => ['article', 'topic']],
				'item_id'   => ['type' => 'integer'],
				'since'     => ['type' => 'string', 'description' => 'Only attempts on or after this date, YYYY-MM-DD.'],
				'limit'     => ['type' => 'integer', 'description' => 'Quizzes to list. Default 50, max 500.'],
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
		$this->cslRequire($actor, 'view');

		$db    = $this->db;
		$since = trim((string) ($arguments['since'] ?? ''));

		if ($since !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $since)) {
			throw new \InvalidArgumentException('since must be a date, YYYY-MM-DD.');
		}

		$type = (string) ($arguments['quiz_type'] ?? '');

		if ($type !== '' && !\in_array($type, ['article', 'topic'], true)) {
			throw new \InvalidArgumentException('quiz_type must be article or topic.');
		}

		$query = $db->createQuery()
			->select([
				$db->quoteName('quiz_type'),
				$db->quoteName('item_id'),
				'COUNT(*) AS ' . $db->quoteName('attempts'),
				'COUNT(DISTINCT ' . $db->quoteName('user_id') . ') AS ' . $db->quoteName('learners'),
				'SUM(' . $db->quoteName('passed') . ') AS ' . $db->quoteName('passed_attempts'),
				'COUNT(DISTINCT CASE WHEN ' . $db->quoteName('passed') . ' = 1 THEN ' . $db->quoteName('user_id') . ' END) AS ' . $db->quoteName('learners_passed'),
				'AVG(' . $db->quoteName('percentage') . ') AS ' . $db->quoteName('average'),
				'MAX(' . $db->quoteName('created') . ') AS ' . $db->quoteName('last'),
			])
			->from($db->quoteName(self::CSL_ATTEMPTS))
			->group($db->quoteName(['quiz_type', 'item_id']))
			->order('COUNT(*) DESC');

		if ($since !== '') {
			$from = $since . ' 00:00:00';
			$query->where($db->quoteName('created') . ' >= :since')->bind(':since', $from);
		}

		if ($type !== '') {
			$query->where($db->quoteName('quiz_type') . ' = :type')->bind(':type', $type);
		}

		$itemId = (int) ($arguments['item_id'] ?? 0);

		if ($itemId > 0) {
			if ($type === '') {
				throw new \InvalidArgumentException('item_id needs quiz_type (article or topic).');
			}

			$query->where($db->quoteName('item_id') . ' = :item')->bind(':item', $itemId, ParameterType::INTEGER);
		}

		$rows   = $db->setQuery($query, 0, $this->cslLimit($arguments, 50, 500))->loadAssocList() ?: [];
		$titles = $this->cslQuizTitles($rows);
		$quiz   = array_map(static fn (array $r): array => [
			'quiz_type'                 => (string) $r['quiz_type'],
			'item_id'                   => (int) $r['item_id'],
			'title'                     => $titles[$r['quiz_type'] === 'topic' ? 'topic' : 'article'][(int) $r['item_id']] ?? '(deleted)',
			'attempts'                  => (int) $r['attempts'],
			'learners'                  => (int) $r['learners'],
			'attempt_pass_rate'         => (int) round((int) $r['passed_attempts'] / max(1, (int) $r['attempts']) * 100),
			'learners_passed'           => (int) $r['learners_passed'],
			'average_percentage'        => round((float) $r['average'], 1),
			'last_attempt'              => (string) $r['last'],
		], $rows);

		if ($itemId <= 0) {
			return ToolResult::json(['since' => $since ?: null, 'quizzes' => $quiz, 'popular_topics' => $this->popularTopics()]);
		}

		$read = 0;

		return ToolResult::json(array_filter([
			'since'     => $since ?: null,
			'quiz'      => $quiz[0] ?? null,
			'questions' => $this->perQuestion($type, $itemId, $since, $actor, $read),
			'note_cap'  => $read >= self::MAX_ATTEMPTS_READ ? 'Per-question numbers come from the latest ' . self::MAX_ATTEMPTS_READ . ' attempts (use since to look at an earlier period).' : null,
			'note'      => self::CSL_LEARNER_TEXT_NOTICE,
		], static fn ($v): bool => $v !== null));
	}

	/** Attempts read for per-question numbers, newest first. */
	private const MAX_ATTEMPTS_READ = 5000;

	/** @return array<int,array<string,mixed>> right-answer rate per question, hardest first */
	private function perQuestion(string $type, int $itemId, string $since, User $actor, int &$read): array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName('answers'))
			->from($db->quoteName(self::CSL_ATTEMPTS))
			->where($db->quoteName('quiz_type') . ' = :type')
			->where($db->quoteName('item_id') . ' = :item')
			->order($db->quoteName('created') . ' DESC')
			->bind(':type', $type)
			->bind(':item', $itemId, ParameterType::INTEGER);

		if ($since !== '') {
			$from = $since . ' 00:00:00';
			$query->where($db->quoteName('created') . ' >= :since')->bind(':since', $from);
		}

		$counts  = [];
		$answers = $db->setQuery($query, 0, self::MAX_ATTEMPTS_READ)->loadColumn() ?: [];
		$read    = \count($answers);

		foreach ($answers as $json) {
			foreach (json_decode((string) $json, true) ?: [] as $entry) {
				$ref = (int) ($entry['a'] ?? 0) . ':' . (string) ($entry['k'] ?? '');

				// Waiting for a person to mark it (an essay): neither right nor wrong yet.
				if (\array_key_exists('correct', $entry) && $entry['correct'] === null) {
					continue;
				}

				$counts[$ref] ??= ['asked' => 0, 'right' => 0, 'given' => []];
				$counts[$ref]['asked']++;
				$counts[$ref]['right'] += !empty($entry['correct']) ? 1 : 0;

				if (empty($entry['correct'])) {
					$given                          = (string) ($entry['given'] ?? '');
					$counts[$ref]['given'][$given] = ($counts[$ref]['given'][$given] ?? 0) + 1;
				}
			}
		}

		$articleIds = array_map(static fn (string $r): int => (int) explode(':', $r)[0], array_keys($counts));
		$questions  = $this->cslQuestionsByKey($articleIds);
		$rows       = $this->cslArticles($articleIds);
		$writer     = $this->cslCanWrite($actor);
		$out        = [];

		foreach ($counts as $ref => $c) {
			[$aid, $key] = explode(':', $ref, 2);
			$article     = $rows[(int) $aid] ?? null;
			$type        = (string) ($questions[(int) $aid][$key]['question_type'] ?? '');
			$given       = [];

			foreach ($c['given'] as $answer => $times) {
				$answer = $this->cslLearnerAnswer($type, (string) $answer);
				$label  = isset($questions[(int) $aid][$key]) ? $this->cslAnswerLabel($questions[(int) $aid][$key], $answer) : '';
				$answer = $label !== '' ? $label : $answer;

				if ($answer !== '') {
					$given[$answer] = ($given[$answer] ?? 0) + $times;
				}
			}

			$c['given'] = $given;
			arsort($c['given']);

			$out[] = [
				'ref'                  => $ref,
				'question'             => $article === null || !$this->cslMayReadQuestions($actor, (int) $aid, $article['created_by'], $article['access'])
					? '(hidden: you do not have this article\'s access level)'
					: (isset($questions[(int) $aid][$key]) ? BlankText::text($questions[(int) $aid][$key]) : '(no longer in the article)'),
				'asked'                => $c['asked'],
				'right'                => $c['right'],
				'right_rate'           => (int) round($c['right'] / max(1, $c['asked']) * 100),
				// Wrong answers narrow down the key: only where the key may be seen.
				'common_wrong_answers' => ($writer || (isset($rows[(int) $aid]) && $this->cslCanEditArticle($actor, (int) $aid, $rows[(int) $aid]['created_by'])))
					? \array_slice($c['given'], 0, 3, true) : '(hidden)',
			];
		}

		usort($out, static fn (array $x, array $y): int => $x['right_rate'] <=> $y['right_rate']);

		return $out;
	}

	/** Published topics by number of articles, as the dashboard ranks them (all articles, no visitor filter). */
	private function popularTopics(): array
	{
		$db      = $this->db;
		$fieldId = $this->cslFieldId('topics', false);

		if (!$fieldId) {
			return [];
		}

		return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'articles' => (int) $r['articles']], $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['t.id', 't.title']))
				->select('COUNT(DISTINCT ' . $db->quoteName('fv.item_id') . ') AS ' . $db->quoteName('articles'))
				->from($db->quoteName(self::CSL_TOPICS, 't'))
				->join('LEFT', $db->quoteName('#__fields_values', 'fv'), 'fv.value = t.id AND fv.field_id = ' . (int) $fieldId)
				->where($db->quoteName('t.state') . ' = 1')
				->group($db->quoteName(['t.id', 't.title']))
				->order('COUNT(DISTINCT ' . $db->quoteName('fv.item_id') . ') DESC')
				->order($db->quoteName('t.title') . ' ASC'),
			0,
			10
		)->loadAssocList() ?: []);
	}
}
