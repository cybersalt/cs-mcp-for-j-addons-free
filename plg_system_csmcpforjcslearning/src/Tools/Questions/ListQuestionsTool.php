<?php
/**
 * @package     MCP for CS Continuous Learning
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\Questions;

\defined('_JEXEC') or die;

use CSLearning\Component\CSLearning\Administrator\Helper\QuizHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\CsLearningBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\QuestionSupportTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Every article's quiz questions in one list: the questions the admin
 * dashboard's "Quiz Questions" tile counts (articles not trashed).
 */
final class ListQuestionsTool extends AbstractTool
{
	use CsLearningBootTrait;
	use QuestionSupportTrait;

	public function getName(): string { return 'list_cslearning_quiz_questions'; }

	public function getDescription(): string
	{
		return 'Every quiz question on the site in one list (the dashboard\'s "Quiz Questions" count), each with its article, '
			. 'question_id, type and text. Filter by topic_id, article_id, question_type or search (question text). '
			. 'include_answers adds correct answers for articles you may edit (or all, with CS Learning write permission). '
			. 'Trashed articles are left out, like the dashboard count.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'topic_id'        => ['type' => 'integer'],
				'article_id'      => ['type' => 'integer'],
				'question_type'   => ['type' => 'string', 'enum' => array_merge(self::CSL_TYPES, array_keys(self::CSL_PRO_NEEDS))],
				'search'          => ['type' => 'string'],
				'include_answers' => ['type' => 'boolean', 'description' => 'Default false.'],
				'limit'           => ['type' => 'integer', 'description' => 'Questions per page. Default 100, max 500.'],
				'offset'          => ['type' => 'integer'],
			],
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

		$db          = $this->db;
		$questionsId = $this->cslFieldId('questions');
		$query       = $db->createQuery();

		$query->select($db->quoteName(['a.id', 'a.title', 'a.state', 'a.created_by', 'a.access', 'fv.value']))
			->from($db->quoteName('#__fields_values', 'fv'))
			->join('INNER', $db->quoteName('#__content', 'a'), $db->quoteName('a.id') . ' = ' . $db->quoteName('fv.item_id'))
			->join('LEFT', $db->quoteName(self::CSL_ORDER, 'o'), $db->quoteName('o.article_id') . ' = ' . $db->quoteName('a.id'))
			->where($db->quoteName('fv.field_id') . ' = :qid')
			->where($db->quoteName('a.state') . ' >= 0')
			->order('COALESCE(' . $db->quoteName('o.ordering') . ', 999999) ASC')
			->order($db->quoteName('a.id') . ' ASC')
			->bind(':qid', $questionsId, ParameterType::INTEGER);

		if (!empty($arguments['article_id'])) {
			$aid = (int) $arguments['article_id'];
			$query->where($db->quoteName('a.id') . ' = :aid')->bind(':aid', $aid, ParameterType::INTEGER);
		}

		if (!empty($arguments['topic_id'])) {
			$topicField = $this->cslFieldId('topics');
			$topic      = (string) (int) $arguments['topic_id'];
			$query->join('INNER', $db->quoteName('#__fields_values', 'ft'), 'ft.item_id = a.id AND ft.field_id = ' . (int) $topicField . ' AND ft.value = :topic')
				->bind(':topic', $topic);
		}

		$type    = (string) ($arguments['question_type'] ?? '');
		$search  = $this->cslNormalText((string) ($arguments['search'] ?? ''));
		$answers = $this->cslBool($arguments, 'include_answers', false);
		$writer  = $this->cslCanWrite($actor);
		$offset  = $this->cslOffset($arguments);
		$limit   = $this->cslLimit($arguments, 100, 500);
		$all     = [];
		$hidden  = 0;
		$withheld = 0;

		foreach ($db->setQuery($query)->loadObjectList() ?: [] as $article) {
			if (!$this->cslMayReadQuestions($actor, (int) $article->id, (int) $article->created_by, (int) $article->access)) {
				$withheld++;
				continue;
			}

			$prepared = QuizHelper::prepareQuestions(json_decode((string) $article->value, true), (int) $article->id);
			$show     = $answers && ($writer || $this->cslCanEditArticle($actor, (int) $article->id, (int) $article->created_by));

			if ($answers && !$show) {
				$hidden++;
			}

			$rows = array_values(array_filter(json_decode((string) $article->value, true) ?: [], 'is_array'));

			foreach ($prepared as $q) {
				if ($type !== '' && $q['question_type'] !== $type) {
					continue;
				}

				if ($search !== '' && !str_contains($this->cslNormalText($q['question_text']), $search)) {
					continue;
				}

				$stored = null;

				foreach ($rows as $i => $row) {
					if ($this->cslQuestionKey($row) === $q['key']) {
						$stored = $this->cslQuestionView($row, $i + 1, $show);
						break;
					}
				}

				$all[] = ['article' => ['id' => (int) $article->id, 'title' => (string) $article->title, 'state' => (int) $article->state]]
					+ ($stored ?? ['question_id' => $q['key'], 'question_type' => $q['question_type'], 'question_text' => $q['question_text']]);
			}
		}

		return ToolResult::json(array_filter([
			'total'     => \count($all),
			'count'     => \count(\array_slice($all, $offset, $limit)),
			'questions' => \array_slice($all, $offset, $limit),
			'note'      => $hidden > 0 ? 'Answers left out for ' . $hidden . ' article(s) you may not edit.' : null,
			'withheld'  => $withheld > 0 ? $withheld . ' article(s) left out: they have an access level you do not have and you may not edit them.' : null,
		], static fn ($v): bool => $v !== null));
	}
}
