<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Articles;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Helper\QuizHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The Articles screen, run through CS Learning Loop's own admin
 * ArticlesModel with its filters set as state (ignore_request skips the
 * request-driven populateState()).
 */
final class ListArticlesTool extends AbstractTool
{
	use CsLearningLoopBootTrait;

	private const SORTS = ['ordering', 'a.id', 'a.title', 'a.state', 'a.created', 'a.catid', 'a.hits'];

	public function getName(): string { return 'list_cslearningloop_articles'; }

	public function getDescription(): string
	{
		return 'The CS Learning Loop Articles screen: Joomla articles with the topics each is in, CS Learning\'s own '
			. 'order, and each article\'s quiz (on/off, number of questions, pass mark). Filters: assignment (assigned / '
			. 'unassigned to any topic), topic_ids, category_ids, tag_ids, state (default published + unpublished), search '
			. '(title, or "id:5"). Sort by CS Learning order (default), id, title, state, created, category or hits.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'assignment'   => ['type' => 'string', 'enum' => ['all', 'assigned', 'unassigned']],
				'topic_ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Articles in any of these topics.'],
				'category_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
				'tag_ids'      => ['type' => 'array', 'items' => ['type' => 'integer']],
				'state'        => ['type' => 'string', 'enum' => ['default', 'published', 'unpublished', 'archived', 'trashed', 'all']],
				'search'       => ['type' => 'string'],
				'sort'         => ['type' => 'string', 'enum' => self::SORTS],
				'direction'    => ['type' => 'string', 'enum' => ['asc', 'desc']],
				'limit'        => ['type' => 'integer', 'description' => 'Default 50, max 200.'],
				'offset'       => ['type' => 'integer'],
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

		$states = ['default' => '', 'published' => '1', 'unpublished' => '0', 'archived' => '2', 'trashed' => '-2', 'all' => '*'];
		$state  = (string) ($arguments['state'] ?? 'default');

		if (!isset($states[$state])) {
			throw new \InvalidArgumentException('state must be one of ' . implode(', ', array_keys($states)) . '.');
		}

		$assignment = (string) ($arguments['assignment'] ?? 'all');
		$sort       = (string) ($arguments['sort'] ?? 'ordering');

		if (!\in_array($sort, self::SORTS, true)) {
			throw new \InvalidArgumentException('sort must be one of ' . implode(', ', self::SORTS) . '.');
		}

		/** @var \Cybersalt\Component\CSLearningLoop\Administrator\Model\ArticlesModel $model */
		$model = $this->getModel(self::CSL_COMPONENT, 'Articles');

		$model->setState('filter.search', (string) ($arguments['search'] ?? ''));
		$model->setState('filter.published', $states[$state]);
		$model->setState('filter.assignment', \in_array($assignment, ['assigned', 'unassigned'], true) ? $assignment : '');
		$model->setState('filter.topic', $this->cslIdList($arguments, 'topic_ids', false));
		$model->setState('filter.category', $this->cslIdList($arguments, 'category_ids', false));
		$model->setState('filter.tag', $this->cslIdList($arguments, 'tag_ids', false));
		$model->setState('list.ordering', $sort);
		$model->setState('list.direction', strtolower((string) ($arguments['direction'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC');
		$model->setState('list.start', $this->cslOffset($arguments));
		$model->setState('list.limit', $this->cslLimit($arguments));

		$items = $model->getItems() ?: [];
		$total = (int) $model->getTotal();
		$ids   = array_map(static fn ($i): int => (int) $i->id, $items);
		$map   = $model->getArticleTopicsMap($ids);
		$quiz  = $this->quizInfo($ids);
		$out   = [];

		foreach ($items as $item) {
			$id    = (int) $item->id;
			$out[] = [
				'id'         => $id,
				'title'      => (string) $item->title,
				'state'      => (int) $item->state,
				'category'   => ['id' => (int) $item->catid, 'title' => (string) ($item->category_title ?? '')],
				'author'     => (string) ($item->author_name ?? ''),
				'created'    => (string) $item->created,
				'hits'       => (int) $item->hits,
				'ordering'   => (int) $item->ordering,
				'topics'     => array_map(static fn ($t): array => ['id' => (int) $t->id, 'title' => (string) $t->title], $map[$id] ?? []),
				'quiz'       => $quiz[$id] ?? ['show_quiz' => false, 'questions' => 0, 'passing_score' => 'options default'],
			];
		}

		return ToolResult::json(['total' => $total, 'count' => \count($out), 'articles' => $out]);
	}

	/**
	 * Show Quiz, number of questions and pass mark per article.
	 *
	 * @param int[] $ids
	 * @return array<int,array<string,mixed>>
	 */
	private function quizInfo(array $ids): array
	{
		if ($ids === []) {
			return [];
		}

		$db     = $this->db;
		$fields = [
			$this->cslFieldId('show', false)      => 'show',
			$this->cslFieldId('score', false)     => 'score',
			$this->cslFieldId('questions', false) => 'questions',
		];
		unset($fields[0]);

		if ($fields === []) {
			return [];
		}

		$query = $db->createQuery();
		$items = array_map('strval', $ids);
		$query->select($db->quoteName(['field_id', 'item_id', 'value']))
			->from($db->quoteName('#__fields_values'))
			->whereIn($db->quoteName('field_id'), array_keys($fields))
			->where($db->quoteName('item_id') . ' IN (' . implode(',', $query->bindArray($items, ParameterType::STRING)) . ')');

		$out = [];

		foreach ($db->setQuery($query)->loadObjectList() as $row) {
			$id   = (int) $row->item_id;
			$kind = $fields[(int) $row->field_id] ?? null;

			$out[$id] ??= ['show_quiz' => false, 'questions' => 0, 'passing_score' => 'options default'];

			if ($kind === 'show') {
				$out[$id]['show_quiz'] = (string) $row->value === '1';
			} elseif ($kind === 'score' && (string) $row->value !== '') {
				$out[$id]['passing_score'] = (int) $row->value;
			} elseif ($kind === 'questions') {
				$out[$id]['questions'] = \count(QuizHelper::prepareQuestions(json_decode((string) $row->value, true), $id));
			}
		}

		return $out;
	}
}
