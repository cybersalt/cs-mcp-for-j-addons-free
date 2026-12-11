<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Topics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/** The Topics screen (TopicsModel): search, status, hierarchy, article counts, in the admin's order. */
final class ListTopicsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use TopicSupportTrait;

	public function getName(): string { return 'list_cslearningloop_topics'; }

	public function getDescription(): string
	{
		return 'List CS Learning Loop topics as the Topics screen does, in its order: id, title, alias, status, parent '
			. 'and level, how many articles each holds, and its quiz settings. Filter by status (default published + '
			. 'unpublished, like the screen), search (title or alias; "id:5" for one id) or parent_id.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'state'     => ['type' => 'string', 'enum' => ['default', 'published', 'unpublished', 'archived', 'trashed', 'all'], 'description' => 'default = published and unpublished.'],
				'search'    => ['type' => 'string', 'description' => 'Text in the title or alias, or "id:5".'],
				'parent_id' => ['type' => 'integer', 'description' => 'Only direct children of this topic (0 = top-level topics).'],
				'limit'     => ['type' => 'integer', 'description' => 'Default 100, max 500.'],
				'offset'    => ['type' => 'integer'],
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

		$db      = $this->db;
		$fieldId = $this->cslFieldId('topics', false);
		$query   = $db->createQuery();

		$query->select($db->quoteName([
				'a.id', 'a.title', 'a.alias', 'a.state', 'a.parent_id', 'a.level', 'a.lft', 'a.language', 'a.show_quiz',
				'a.quiz_passing_score', 'a.quiz_num_questions', 'a.quiz_order', 'a.quiz_pick', 'a.quiz_questions', 'a.note',
			]))
			->select($db->quoteName('p.title', 'parent_title'))
			->from($db->quoteName(self::CSL_TOPICS, 'a'))
			->join('LEFT', $db->quoteName(self::CSL_TOPICS, 'p'), $db->quoteName('p.id') . ' = ' . $db->quoteName('a.parent_id'));

		if ($fieldId) {
			$query->select('(SELECT COUNT(DISTINCT fv.item_id) FROM ' . $db->quoteName('#__fields_values', 'fv')
				. ' WHERE fv.field_id = ' . (int) $fieldId . ' AND fv.value = a.id) AS ' . $db->quoteName('article_count'));
		} else {
			$query->select('0 AS ' . $db->quoteName('article_count'));
		}

		$state = (string) ($arguments['state'] ?? 'default');

		if ($state === 'default') {
			$query->where($db->quoteName('a.state') . ' IN (0, 1)');
		} elseif (isset(self::CSL_STATES[$state])) {
			$value = self::CSL_STATES[$state];
			$query->where($db->quoteName('a.state') . ' = :state')->bind(':state', $value, ParameterType::INTEGER);
		} elseif ($state !== 'all') {
			throw new \InvalidArgumentException('state must be default, published, unpublished, archived, trashed or all.');
		}

		$search = trim((string) ($arguments['search'] ?? ''));

		if ($search !== '') {
			if (stripos($search, 'id:') === 0) {
				$id = (int) substr($search, 3);
				$query->where($db->quoteName('a.id') . ' = :sid')->bind(':sid', $id, ParameterType::INTEGER);
			} else {
				// % and _ typed in the search are literal characters, not wildcards; spaces still match anything between words.
				$like = '%' . str_replace(' ', '%', addcslashes($search, '\\%_')) . '%';
				$query->where('(' . $db->quoteName('a.title') . ' LIKE :s1 OR ' . $db->quoteName('a.alias') . ' LIKE :s2)')
					->bind([':s1', ':s2'], $like);
			}
		}

		if (\array_key_exists('parent_id', $arguments)) {
			$parent = $this->cslInt($arguments, 'parent_id', 0, 0, 2147483647);
			$query->where($db->quoteName('a.parent_id') . ' = :parent')->bind(':parent', $parent, ParameterType::INTEGER);
		}

		$total = (int) $db->setQuery((clone $query)->clear('select')->clear('order')->select('COUNT(*)'))->loadResult();

		$query->order($db->quoteName('a.lft') . ' ASC')->order($db->quoteName('a.id') . ' ASC');

		$rows = $db->setQuery($query, $this->cslOffset($arguments), $this->cslLimit($arguments, 100, 500))->loadAssocList() ?: [];
		$out  = [];

		foreach ($rows as $row) {
			$out[] = [
				'id'            => (int) $row['id'],
				'title'         => (string) $row['title'],
				'alias'         => (string) $row['alias'],
				'state'         => array_search((int) $row['state'], self::CSL_STATES, true) ?: (int) $row['state'],
				'parent'        => (int) $row['parent_id'] ? ['id' => (int) $row['parent_id'], 'title' => (string) ($row['parent_title'] ?? '(missing)')] : null,
				'level'         => (int) $row['level'],
				'ordering_lft'  => (int) $row['lft'],
				'language'      => (string) $row['language'],
				'note'          => (string) $row['note'],
				'article_count' => (int) $row['article_count'],
				'quiz'          => (int) $row['show_quiz'] === 1 ? [
					'passing_score' => (string) $row['quiz_passing_score'] === '' ? 'options default' : (int) $row['quiz_passing_score'],
					'questions'     => (int) $row['quiz_num_questions'] ?: 'all',
					'order'         => (string) $row['quiz_order'],
					'use'           => (int) $row['quiz_pick'] === 1
						? 'picked (' . \count($this->cslPicks($row['quiz_questions'])) . ')' . ($this->cslHasPro() ? '' : ', ignored: CS Learning Loop Pro is off')
						: 'all',
				] : 'off',
			];
		}

		return ToolResult::json(['total' => $total, 'count' => \count($out), 'topics' => $out]);
	}
}
