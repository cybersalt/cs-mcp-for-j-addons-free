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
 * The Topics screen's drag-and-drop order (TopicsController::saveOrderAjax).
 * CS Learning keeps the order in lft/rgt as position × 2 and +1, not as a real
 * nested set; the front end and the dashboard sort by lft. The topics given
 * come first in that order, every other topic follows in its current order, so
 * no two topics end up sharing a position.
 */
final class ReorderTopicsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use TopicSupportTrait;

	public function getName(): string { return 'reorder_cslearningloop_topics'; }

	public function getDescription(): string
	{
		return 'Set the order of CS Learning Loop topics (the Topics screen\'s drag and drop): pass topic ids in the '
			. 'order wanted. They go first; the rest keep their current order after them. The topics page, the learner '
			. 'dashboard and the admin list all follow it. Needs Edit State.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'topic_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Topic ids, first to last.'],
			],
			'required'             => ['topic_ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'write', 'core.edit.state');

		$db    = $this->db;
		$given = $this->cslIdList($arguments, 'topic_ids');
		$all   = array_map('intval', $db->setQuery(
			$db->createQuery()
				->select($db->quoteName('id'))
				->from($db->quoteName(self::CSL_TOPICS))
				->order($db->quoteName('lft') . ' ASC')
				->order($db->quoteName('id') . ' ASC')
		)->loadColumn() ?: []);

		$missing = array_values(array_diff($given, $all));

		if ($missing !== []) {
			throw new \InvalidArgumentException('No such topic: ' . implode(', ', $missing) . '. Nothing was reordered.');
		}

		$order = array_merge($given, array_values(array_diff($all, $given)));

		foreach ($order as $i => $id) {
			$lft = ($i + 1) * 2;
			$rgt = $lft + 1;

			$db->setQuery(
				$db->createQuery()
					->update($db->quoteName(self::CSL_TOPICS))
					->set($db->quoteName('lft') . ' = :lft')
					->set($db->quoteName('rgt') . ' = :rgt')
					->where($db->quoteName('id') . ' = :id')
					->bind(':lft', $lft, ParameterType::INTEGER)
					->bind(':rgt', $rgt, ParameterType::INTEGER)
					->bind(':id', $id, ParameterType::INTEGER)
			)->execute();
		}

		$this->cslCleanCache();

		$titles = $this->cslTopicsById($order);

		return ToolResult::json([
			'ok'    => true,
			'order' => array_map(static fn (int $id): array => ['id' => $id, 'title' => $titles[$id]['title'] ?? ''], $order),
		]);
	}
}
