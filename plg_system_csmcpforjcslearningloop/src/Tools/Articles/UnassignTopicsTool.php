<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Articles;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\User\User;

/** The Articles screen's Batch → "Remove from topic", and the X on an article's topic badge. */
final class UnassignTopicsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use AssignmentSupportTrait;

	public function getName(): string { return 'unassign_cslearningloop_topics'; }

	public function getDescription(): string
	{
		return 'Take articles out of a CS Learning Loop topic (the batch "remove", or the X on a topic badge). The '
			. 'articles themselves are not changed otherwise. Only articles you may edit in Joomla\'s Articles are changed; '
			. 'others are listed as refused.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
				'topic_id'    => ['type' => 'integer'],
			],
			'required'             => ['article_ids', 'topic_id'],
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
		$this->cslRequire($actor, 'write');

		$ids     = $this->cslIdList($arguments, 'article_ids');
		$topicId = $this->requirePositiveInt($arguments, 'topic_id');
		$fieldId = $this->cslFieldId('topics');
		$split   = $this->cslSplitEditable($actor, $ids);
		$removed = [];
		$notIn   = [];

		foreach (array_keys($split['allowed']) as $articleId) {
			if ($this->cslUnassign($fieldId, $articleId, $topicId) > 0) {
				$removed[] = $articleId;
			} else {
				$notIn[] = $articleId;
			}
		}

		if ($removed !== []) {
			$this->cslCleanCache();
		}

		return ToolResult::json(array_filter([
			'ok'          => $split['allowed'] !== [],
			'topic_id'    => $topicId,
			'removed'     => $removed,
			'was_not_in'  => $notIn,
			'refused'     => $split['refused'],
			'missing'     => $split['missing'],
		], static fn ($v): bool => $v !== []));
	}
}
