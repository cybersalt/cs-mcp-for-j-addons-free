<?php
/**
 * @package     MCP for CS Continuous Learning
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\Quiz;

\defined('_JEXEC') or die;

use CSLearning\Component\CSLearning\Administrator\Helper\QuizHelper;
use Joomla\Database\ParameterType;

/**
 * The questions a topic quiz can use, listed the way the topic editor's
 * question picker lists them (Field/QuizpickerField.php): every article in the
 * topic that is not trashed and has questions, in CS Learning order, flagged
 * when unpublished or when its own quiz is off. Which of them a visitor is
 * actually asked is narrower (only articles they may see); preview shows that.
 */
trait TopicPoolTrait
{
	/**
	 * @return array<int,array{id:int,title:string,state:int,created_by:int,access:int,show_quiz:bool,rows:array,row_index:array<string,int>,questions:array}>
	 */
	protected function cslTopicPool(int $topicId): array
	{
		$db          = $this->db;
		$topicsId    = $this->cslFieldId('topics');
		$questionsId = $this->cslFieldId('questions');
		$showId      = $this->cslFieldId('show', false);
		$topic       = (string) $topicId;

		$rows = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['a.id', 'a.title', 'a.state', 'a.created_by', 'a.access']))
				->select($db->quoteName('fvq.value', 'questions'))
				->select($db->quoteName('fvs.value', 'show_quiz'))
				->from($db->quoteName('#__content', 'a'))
				->join('INNER', $db->quoteName('#__fields_values', 'fvt'), 'fvt.item_id = a.id AND fvt.field_id = ' . (int) $topicsId . ' AND fvt.value = :topic')
				->join('INNER', $db->quoteName('#__fields_values', 'fvq'), 'fvq.item_id = a.id AND fvq.field_id = ' . (int) $questionsId)
				->join('LEFT', $db->quoteName('#__fields_values', 'fvs'), 'fvs.item_id = a.id AND fvs.field_id = ' . (int) $showId)
				->join('LEFT', $db->quoteName(self::CSL_ORDER, 'o'), $db->quoteName('o.article_id') . ' = ' . $db->quoteName('a.id'))
				->where($db->quoteName('a.state') . ' >= 0')
				->order('COALESCE(' . $db->quoteName('o.ordering') . ', 999999) ASC')
				->order($db->quoteName('a.title') . ' ASC')
				->bind(':topic', $topic, ParameterType::STRING)
		)->loadObjectList() ?: [];

		$pool = [];

		foreach ($rows as $row) {
			$stored    = array_values(array_filter(json_decode((string) $row->questions, true) ?: [], 'is_array'));
			$questions = QuizHelper::prepareQuestions($stored, (int) $row->id);

			if ($questions === []) {
				continue;
			}

			// Stored row index by question key, worked out once (prepareQuestions per row would be N² on a big article).
			$index = [];

			foreach ($stored as $i => $one) {
				$key = (string) (QuizHelper::prepareQuestions([$one], (int) $row->id)[0]['key'] ?? '');

				if ($key !== '' && !isset($index[$key])) {
					$index[$key] = $i;
				}
			}

			$pool[(int) $row->id] = [
				'id'         => (int) $row->id,
				'title'      => (string) $row->title,
				'state'      => (int) $row->state,
				'created_by' => (int) $row->created_by,
				'access'     => (int) $row->access,
				'show_quiz'  => (string) $row->show_quiz === '1',
				'rows'       => $stored,
				'row_index'  => $index,
				'questions'  => $questions,
			];
		}

		return $pool;
	}

	/**
	 * "article id:key" refs from a list of strings or {article_id, question_id}.
	 *
	 * @return string[]
	 */
	protected function cslRefList(mixed $value, string $key): array
	{
		if (!\is_array($value)) {
			throw new \InvalidArgumentException($key . ' must be a list of "article_id:question_id" strings or {article_id, question_id} objects.');
		}

		$refs = [];

		foreach ($value as $item) {
			if (\is_array($item)) {
				if (array_diff(array_keys($item), ['article_id', 'question_id']) !== [] || !\is_int($item['article_id'] ?? null) || !\is_string($item['question_id'] ?? null)) {
					throw new \InvalidArgumentException($key . ': each object has exactly an integer article_id and a question_id string.');
				}

				$item = $item['article_id'] . ':' . $item['question_id'];
			}

			if (!\is_string($item) || !preg_match('/^\d+:[A-Za-z0-9]{1,40}$/', $item)) {
				throw new \InvalidArgumentException($key . ': ' . json_encode($item) . ' is not "article_id:question_id".');
			}

			$refs[] = $item;
		}

		return array_values(array_unique($refs));
	}

	/** The site ArticlesModel of CS Continuous Learning (topic draw, visible questions). */
	protected function cslSiteArticlesModel(): object
	{
		return $this->bootComponent(self::CSL_COMPONENT)->getMVCFactory()
			->createModel('Articles', 'Site', ['ignore_request' => true]);
	}
}
