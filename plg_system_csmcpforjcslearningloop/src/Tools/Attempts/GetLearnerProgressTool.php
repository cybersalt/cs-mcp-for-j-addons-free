<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Attempts;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Helper\AttemptHelper;
use Cybersalt\Component\CSLearningLoop\Site\Helper\VisibilityHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The front-end Learning Dashboard for one learner, built the way the site
 * DashboardModel builds it: AttemptHelper::quizSummary() for the tiles and
 * results, and the topic progress worked out as the learner (VisibilityHelper
 * with their access levels). DashboardModel itself is not called for the topic
 * progress because it routes a site link per topic through the application's
 * menu, which the API application does not have; its counting is repeated
 * here without the links.
 */
final class GetLearnerProgressTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use AttemptSupportTrait;

	public function getName(): string { return 'get_cslearningloop_learner_progress'; }

	public function getDescription(): string
	{
		return 'One learner\'s CS Learning Loop dashboard, as they see it on the front end: quizzes taken and passed, '
			. 'average best score, attempts; progress per topic (article quizzes passed of those they can see, and the topic '
			. 'quiz); quizzes not passed yet; latest results. Built from their saved attempts and their own access levels.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'user_id' => ['type' => 'integer'],
				'recent'  => ['type' => 'integer', 'description' => 'How many latest results. Default 10, max 100.'],
			],
			'required'             => ['user_id'],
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

		$db        = $this->db;
		$learnerId = $this->requirePositiveInt($arguments, 'user_id');

		// Learners are users with saved results; anyone else needs the right to manage users, so this can't list accounts.
		if (!$actor->authorise('core.manage', 'com_users') && !$this->cslHasAttempts($learnerId)) {
			throw new \InvalidArgumentException('User ' . $learnerId . ' has no saved quiz results. list_cslearningloop_attempts lists the learners who do.');
		}

		$learner = $this->cslVisitor($learnerId);
		$userId  = (int) $learner->id;
		$summary = AttemptHelper::quizSummary($db, $userId);
		$titles  = $this->cslQuizTitles($summary);
		$best    = array_map(static fn ($r): float => (float) $r->best, $summary);

		$stats = [
			'quizzes_taken'   => \count($summary),
			'quizzes_passed'  => \count(array_filter($summary, static fn ($r): bool => (int) $r->passed === 1)),
			'average_best'    => $best ? (int) round(array_sum($best) / \count($best)) : 0,
			'attempts'        => array_sum(array_map(static fn ($r): int => (int) $r->attempts, $summary)),
		];

		$quizzes = array_map(static fn ($r): array => [
			'quiz_type' => (string) $r->quiz_type,
			'item_id'   => (int) $r->item_id,
			'title'     => $titles[$r->quiz_type === 'topic' ? 'topic' : 'article'][(int) $r->item_id] ?? '(deleted)',
			'best'      => (float) $r->best,
			'passed'    => (int) $r->passed === 1,
			'attempts'  => (int) $r->attempts,
			'last'      => (string) $r->last,
		], $summary);

		$recentLimit = max(1, min(100, (int) ($arguments['recent'] ?? 10)));
		$recent      = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['id', 'quiz_type', 'item_id', 'score', 'total', 'percentage', 'passed', 'created']))
				->from($db->quoteName(self::CSL_ATTEMPTS))
				->where($db->quoteName('user_id') . ' = :uid')
				->order($db->quoteName('created') . ' DESC')
				->order($db->quoteName('id') . ' DESC')
				->bind(':uid', $userId, ParameterType::INTEGER),
			0,
			$recentLimit
		)->loadAssocList() ?: [];

		$recentTitles = $this->cslQuizTitles($recent);

		foreach ($recent as &$r) {
			$r['title']  = $recentTitles[$r['quiz_type'] === 'topic' ? 'topic' : 'article'][(int) $r['item_id']] ?? '(deleted)';
			$r['passed']     = (int) $r['passed'] === 1;
			$r['percentage'] = (float) $r['percentage'];
		}

		unset($r);

		$progress = $this->cslAsUser($learner, fn (): array => $this->topicProgress($summary));

		return ToolResult::json([
			'learner'        => ['id' => $userId, 'name' => mb_substr((string) $learner->name, 0, 100), 'username' => mb_substr((string) $learner->username, 0, 100)],
			'tiles'          => $stats,
			'topic_progress' => $progress,
			'not_passed_yet' => array_values(array_filter($quizzes, static fn (array $q): bool => !$q['passed'])),
			'quizzes'        => $quizzes,
			'latest_results' => $recent,
		]);
	}

	private function cslHasAttempts(int $userId): bool
	{
		$db = $this->db;

		return (bool) $db->setQuery(
			$db->createQuery()
				->select('1')
				->from($db->quoteName(self::CSL_ATTEMPTS))
				->where($db->quoteName('user_id') . ' = :uid')
				->bind(':uid', $userId, ParameterType::INTEGER),
			0,
			1
		)->loadResult();
	}

	/**
	 * DashboardModel::getTopicProgress() without the routed links.
	 *
	 * @param object[] $summary
	 * @return array<int,array<string,mixed>>
	 */
	private function topicProgress(array $summary): array
	{
		$db          = $this->db;
		$topicsId    = $this->cslFieldId('topics', false);
		$showId      = $this->cslFieldId('show', false);
		$questionsId = $this->cslFieldId('questions', false);

		if (!$topicsId || !$showId || !$questionsId) {
			return [];
		}

		$query = $db->createQuery();
		$query->select([$db->quoteName('fvt.value', 'topic_id'), $db->quoteName('a.id', 'article_id')])
			->from($db->quoteName('#__content', 'a'))
			->join('INNER', $db->quoteName('#__categories', 'c'), 'c.id = a.catid')
			->join('INNER', $db->quoteName('#__fields_values', 'fvt'), 'fvt.item_id = a.id AND fvt.field_id = ' . (int) $topicsId)
			->join('INNER', $db->quoteName('#__fields_values', 'fvs'), 'fvs.item_id = a.id AND fvs.field_id = ' . (int) $showId . ' AND fvs.value = ' . $db->quote('1'))
			->join('INNER', $db->quoteName('#__fields_values', 'fvq'), 'fvq.item_id = a.id AND fvq.field_id = ' . (int) $questionsId
				. ' AND fvq.value NOT IN (' . $db->quote('') . ', ' . $db->quote('[]') . ', ' . $db->quote('{}') . ')')
			->where(VisibilityHelper::articleConditions($query, $db, 'a', 'c'));

		$perTopic = [];

		foreach ($db->setQuery($query)->loadObjectList() as $row) {
			$perTopic[(int) $row->topic_id][(int) $row->article_id] = true;
		}

		$passedArticles = [];
		$passedTopics   = [];

		foreach ($summary as $row) {
			if ((int) $row->passed === 1) {
				if ($row->quiz_type === 'article') {
					$passedArticles[(int) $row->item_id] = true;
				} else {
					$passedTopics[(int) $row->item_id] = true;
				}
			}
		}

		$topics = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['id', 'title', 'show_quiz']))
				->from($db->quoteName(self::CSL_TOPICS))
				->where($db->quoteName('state') . ' = 1')
				->order($db->quoteName('lft') . ' ASC')
				->order($db->quoteName('title') . ' ASC')
		)->loadObjectList() ?: [];

		$progress = [];

		foreach ($topics as $topic) {
			$articles = $perTopic[(int) $topic->id] ?? [];

			if ($articles === []) {
				continue;
			}

			$passed = \count(array_intersect_key($articles, $passedArticles));
			$total  = \count($articles);

			$progress[] = [
				'id'                => (int) $topic->id,
				'title'             => (string) $topic->title,
				'article_quizzes'   => $total,
				'passed'            => $passed,
				'percent'           => (int) round($passed / $total * 100),
				'has_topic_quiz'    => (int) $topic->show_quiz === 1,
				'topic_quiz_passed' => isset($passedTopics[(int) $topic->id]),
			];
		}

		// Started but unfinished first, then not started, then finished (as the dashboard shows them).
		usort($progress, static function (array $x, array $y): int {
			$rank = static fn (array $t): int => $t['passed'] === $t['article_quizzes'] ? 2 : ($t['passed'] > 0 ? 0 : 1);

			return $rank($x) <=> $rank($y);
		});

		return $progress;
	}
}
