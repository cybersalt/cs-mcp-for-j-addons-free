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

/**
 * Topics → Empty Trash, through the Topic model's delete(). Two things the
 * admin's delete leaves behind are handled here: the articles' Topics field
 * rows that still name the topic (removed unless keep_assignments), and
 * sub-topics, which would be left pointing at a parent that no longer exists
 * (refused). Saved attempts at the topic's quiz are history and are kept.
 */
final class DeleteTopicTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use TopicSupportTrait;

	public function getName(): string { return 'delete_cslearningloop_topic'; }

	public function getDescription(): string
	{
		return 'Delete a CS Learning Loop topic for good. It must be trashed first (set_cslearningloop_topic_state). '
			. 'Refused while it has sub-topics. Also removes the topic from every article\'s Topics field (keep_assignments: '
			. 'true leaves those rows). The articles and saved quiz attempts are not deleted. Needs Delete.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'topic_id'         => ['type' => 'integer'],
				'keep_assignments' => ['type' => 'boolean', 'description' => 'Leave the articles\' Topics field rows that name this topic. Default false.'],
			],
			'required'             => ['topic_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'write', 'core.delete');

		$db      = $this->db;
		$topicId = $this->requirePositiveInt($arguments, 'topic_id');
		$topic   = $this->cslTopic($topicId);

		if ((int) $topic['state'] !== -2) {
			throw new \InvalidArgumentException('Topic ' . $topicId . ' ("' . $topic['title'] . '") is not trashed. Trash it first with '
				. 'set_cslearningloop_topic_state (state: trashed), the same two steps as in the admin. Nothing was deleted.');
		}

		$children = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['id', 'title', 'state']))
				->from($db->quoteName(self::CSL_TOPICS))
				->where($db->quoteName('parent_id') . ' = :id')
				->bind(':id', $topicId, ParameterType::INTEGER)
		)->loadAssocList() ?: [];

		if ($children !== []) {
			return ToolResult::json([
				'ok'       => false,
				'error'    => 'Topic ' . $topicId . ' has sub-topics, which would be left under a parent that no longer exists. '
					. 'Move them (update_cslearningloop_topic parent_id) or delete them first. Nothing was deleted.',
				'children' => $children,
			], true);
		}

		/** @var \Cybersalt\Component\CSLearningLoop\Administrator\Model\TopicModel $model */
		$model = $this->getModel(self::CSL_COMPONENT, 'Topic');
		$pks   = [$topicId];

		if (!$model->delete($pks)) {
			throw new \RuntimeException('CS Learning Loop\'s Topic model refused the delete: ' . $this->cslModelError((string) $model->getError(), $actor));
		}

		$assignments = 0;
		$fieldId     = $this->cslFieldId('topics', false);

		if ($fieldId && !$this->cslBool($arguments, 'keep_assignments', false)) {
			$value = (string) $topicId;
			$db->setQuery(
				$db->createQuery()
					->delete($db->quoteName('#__fields_values'))
					->where($db->quoteName('field_id') . ' = :fid')
					->where($db->quoteName('value') . ' = :value')
					->bind(':fid', $fieldId, ParameterType::INTEGER)
					->bind(':value', $value)
			)->execute();
			$assignments = (int) $db->getAffectedRows();
		}

		$type     = 'topic';
		$attempts = $this->cslState()['tables']['cslearningloop_attempts'] ? (int) $db->setQuery(
			$db->createQuery()->select('COUNT(*)')->from($db->quoteName(self::CSL_ATTEMPTS))
				->where($db->quoteName('quiz_type') . ' = :type')->where($db->quoteName('item_id') . ' = :id')
				->bind(':type', $type)->bind(':id', $topicId, ParameterType::INTEGER)
		)->loadResult() : 0;

		$this->cslCleanCache();

		return ToolResult::json([
			'ok'                  => true,
			'deleted'             => ['id' => $topicId, 'title' => (string) $topic['title']],
			'assignments_removed' => $assignments,
			'attempts_kept'       => $attempts,
		]);
	}
}
