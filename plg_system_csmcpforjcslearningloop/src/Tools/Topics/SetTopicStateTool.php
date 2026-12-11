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

/** The Topics toolbar's Publish / Unpublish / Archive / Trash, through the Topic model's publish(). */
final class SetTopicStateTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use TopicSupportTrait;

	public function getName(): string { return 'set_cslearningloop_topic_state'; }

	public function getDescription(): string
	{
		return 'Publish, unpublish, archive or trash CS Learning Loop topics (the Topics toolbar buttons). An unpublished '
			. 'topic disappears from the topics page and the article editor\'s Topics picker (saving an article then drops it '
			. 'from that article). Trash a topic before delete_cslearningloop_topic. Needs Edit State.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'topic_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
				'state'     => ['type' => 'string', 'enum' => array_keys(self::CSL_STATES)],
			],
			'required'             => ['topic_ids', 'state'],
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
		$this->cslRequire($actor, 'write', 'core.edit.state');

		$ids   = $this->cslIdList($arguments, 'topic_ids');
		$state = (string) ($arguments['state'] ?? '');

		if (!isset(self::CSL_STATES[$state])) {
			throw new \InvalidArgumentException('state must be one of ' . implode(', ', array_keys(self::CSL_STATES)) . '.');
		}

		$found   = $this->cslTopicsById($ids);
		$missing = array_values(array_diff($ids, array_keys($found)));

		if ($found === []) {
			throw new \InvalidArgumentException('None of these topics exist: ' . implode(', ', $ids) . '.');
		}

		/** @var \Cybersalt\Component\CSLearningLoop\Administrator\Model\TopicModel $model */
		$model = $this->getModel(self::CSL_COMPONENT, 'Topic');
		$pks   = array_keys($found);
		$ok    = $model->publish($pks, self::CSL_STATES[$state]);

		$this->cslCleanCache();

		$after = $this->cslTopicsById($pks);

		return ToolResult::json([
			'ok'        => (bool) $ok,
			'state'     => $state,
			'topics'    => array_map(static fn (array $t): array => [
				'id'    => $t['id'],
				'title' => $t['title'],
				'state' => array_search($t['state'], self::CSL_STATES, true) ?: $t['state'],
			], array_values($after)),
			'not_found' => $missing,
		] + ($ok ? [] : ['error' => $this->cslModelError((string) $model->getError(), $actor)]));
	}
}
