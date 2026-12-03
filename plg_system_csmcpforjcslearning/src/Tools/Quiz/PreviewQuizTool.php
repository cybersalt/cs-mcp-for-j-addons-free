<?php
/**
 * @package     MCP for CS Continuous Learning
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\Quiz;

\defined('_JEXEC') or die;

use CSLearning\Component\CSLearning\Administrator\Helper\QuestionTypes;
use CSLearning\Component\CSLearning\Administrator\Helper\QuizHelper;
use CSLearning\Component\CSLearning\Site\Helper\VisibilityHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\CsLearningBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\QuestionSupportTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * What a visitor's page gets for a quiz, worked out by CS Continuous
 * Learning's own code run as that visitor (guest by default): the article
 * check from QuizController, QuizHelper::articleQuiz(), and for a topic the
 * site ArticlesModel's getQuizTopic() + getTopicQuizQuestions() (the real draw:
 * picks, number of questions, order, repeats skipped). Only the keys
 * QuizHelper sends to the browser are returned, so this doubles as a check
 * that no answer reaches the page.
 */
final class PreviewQuizTool extends AbstractTool
{
	use CsLearningBootTrait;
	use QuestionSupportTrait;
	use TopicPoolTrait;

	/** QuizHelper::CLIENT_KEYS: what a question carries to the browser. */
	private const CLIENT_KEYS = ['question_type', 'question_text', 'question_image', 'option_a', 'option_b', 'option_c', 'option_d'];

	public function getName(): string { return 'preview_cslearning_quiz'; }

	public function getDescription(): string
	{
		return 'Show what a visitor gets for an article quiz or a topic quiz, using CS Continuous Learning\'s own code as that '
			. 'visitor (a guest by default, or as_user_id): whether the quiz shows at all and why not, the pass mark, and the '
			. 'questions as sent to the page, without answers. A topic quiz is drawn the way the topic page draws it (picks, '
			. 'number of questions, order), so a random draw differs each call. Nothing is saved.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'quiz_type'  => ['type' => 'string', 'enum' => ['article', 'topic']],
				'item_id'    => ['type' => 'integer', 'description' => 'Article id or topic id.'],
				'as_user_id' => ['type' => 'integer', 'description' => 'See it as this user (their access levels). Default: a guest.'],
			],
			'required'             => ['quiz_type', 'item_id'],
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

		$type    = (string) ($arguments['quiz_type'] ?? '');
		$itemId  = $this->requirePositiveInt($arguments, 'item_id');
		$visitor = $this->cslVisitor((int) ($arguments['as_user_id'] ?? 0));
		$as      = $visitor->guest ? 'guest' : ['id' => (int) $visitor->id];

		if ($type === 'article') {
			$result = $this->cslAsUser($visitor, fn (): array => $this->articlePreview($itemId));
		} elseif ($type === 'topic') {
			$result = $this->cslAsUser($visitor, fn (): array => $this->topicPreview($itemId));
		} else {
			throw new \InvalidArgumentException('quiz_type must be article or topic.');
		}

		return ToolResult::json(['quiz_type' => $type, 'item_id' => $itemId, 'as' => $as] + $result);
	}

	/** @return array<string,mixed> */
	private function articlePreview(int $articleId): array
	{
		$db      = $this->db;
		$article = $this->cslArticles([$articleId])[$articleId] ?? null;

		if ($article === null) {
			throw new \InvalidArgumentException('Article ' . $articleId . ' does not exist.');
		}

		// The check QuizController::articleQuestions() makes before marking.
		$query = $db->createQuery();
		$query->select('COUNT(*)')
			->from($db->quoteName('#__content', 'a'))
			->join('INNER', $db->quoteName('#__categories', 'c'), 'c.id = a.catid')
			->where($db->quoteName('a.id') . ' = :id')
			->where(VisibilityHelper::articleConditions($query, $db, 'a', 'c'))
			->bind(':id', $articleId, ParameterType::INTEGER);

		if (!(int) $db->setQuery($query)->loadResult()) {
			return ['shows' => false, 'reason' => 'This visitor may not see the article (unpublished, outside its publish dates, its category unpublished, or an access level they lack), so there is no quiz for them.'];
		}

		$quiz = QuizHelper::articleQuiz($db, $articleId);

		if ($quiz === null) {
			$show = $this->cslFieldValue($this->cslFieldId('show'), $articleId);

			return ['shows' => false, 'reason' => $show !== '1' ? 'Show Quiz is off for this article.' : 'The article has no questions with text.'];
		}

		return [
			'shows'         => true,
			'article'       => ['id' => $articleId, 'title' => $article['title']],
			'passing_score' => $quiz['passingScore'],
			'count'         => \count($quiz['questions']),
			'questions'     => $this->clientView($quiz['questions']),
		];
	}

	/** @return array<string,mixed> */
	private function topicPreview(int $topicId): array
	{
		$this->cslTopic($topicId);

		/** @var \CSLearning\Component\CSLearning\Site\Model\ArticlesModel $model */
		$model = $this->cslSiteArticlesModel();
		$topic = $model->getQuizTopic($topicId);

		if (!$topic) {
			return ['shows' => false, 'reason' => 'The topic is not published or its quiz is switched off (set_cslearning_topic_quiz show_quiz).'];
		}

		$questions = $model->getTopicQuizQuestions($topic);

		if ($questions === []) {
			return ['shows' => false, 'reason' => 'No question available to this visitor: none of the topic\'s articles they may see has questions'
				. ((int) $topic->quiz_pick === 1 ? ', or none of the picked questions is in such an article' : '') . '.'];
		}

		$score = (string) $topic->quiz_passing_score;
		$pool  = 0;

		foreach ($model->getTopicArticleQuestions($topicId) as $list) {
			$pool += \count($list);
		}

		return [
			'shows'          => true,
			'topic'          => ['id' => $topicId, 'title' => (string) $topic->title],
			'passing_score'  => QuizHelper::passingScore($score === '' ? null : (int) $score),
			'order'          => (string) $topic->quiz_order,
			'drawn'          => \count($questions),
			'visible_pool'   => $pool,
			'questions'      => $this->clientView($questions),
		];
	}

	/**
	 * The questions as the page gets them, plus where each came from.
	 *
	 * @param array<int,array<string,mixed>> $questions from QuizHelper::prepareQuestions()
	 * @return array<int,array<string,mixed>>
	 */
	private function clientView(array $questions): array
	{
		$out = [];

		foreach (array_values($questions) as $i => $q) {
			$client = array_intersect_key($q, array_flip(self::CLIENT_KEYS));

			// A CS Continuous Learning Pro type adds what its page needs (items in page order, pictures …), never its answer.
			if (class_exists(QuestionTypes::class) && ($type = QuestionTypes::get((string) $q['question_type']))) {
				$data = $type->getClientData($q);

				// Picture URLs made under the API application carry /api; show the site's own.
				array_walk_recursive($data, static function (&$value): void {
					if (\is_string($value) && preg_match('#^(?:https?://|/)\S*/api/#', $value)) {
						$value = (string) preg_replace('#/api/#', '/', $value, 1);
					}
				});

				$client += $data;
			}

			// QuizHelper makes the image a URL; under the API application that URL would carry /api, so show the stored path.
			if (($client['question_image'] ?? '') !== '') {
				$client['question_image'] = (string) preg_replace('#^.*?/api/#', '', (string) $client['question_image']);
			}

			$out[] = ['n' => $i + 1, 'ref' => (int) $q['article_id'] . ':' . (string) $q['key']] + array_filter($client, static fn ($v): bool => $v !== '' && $v !== []);
		}

		return $out;
	}
}
