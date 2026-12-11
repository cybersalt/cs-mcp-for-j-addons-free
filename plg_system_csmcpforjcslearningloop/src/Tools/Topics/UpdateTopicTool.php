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

/** Save on the topic edit screen, for only the fields given. */
final class UpdateTopicTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use TopicSupportTrait;

	public function getName(): string { return 'update_cslearningloop_topic'; }

	public function getDescription(): string
	{
		return 'Change a CS Learning Loop topic: pass topic_id and only the fields to change (any field of the topic '
			. 'form; see get_cslearningloop_topic). Everything else is kept, including the parent, the alias and the picked quiz '
			. 'questions (set_cslearningloop_topic_quiz changes those). Saved through its own Topic model. Changing state needs '
			. 'Edit State as well as Edit.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['topic_id' => ['type' => 'integer']] + $this->cslTopicProperties(),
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
		$this->cslRequire($actor, 'write', 'core.edit');

		if (\array_key_exists('state', $arguments)) {
			$this->cslRequire($actor, 'core.edit.state');
		}

		$topicId = $this->requirePositiveInt($arguments, 'topic_id');
		$current = $this->cslTopic($topicId);
		$changes = $arguments;
		unset($changes['topic_id']);

		if ($changes === []) {
			throw new \InvalidArgumentException('Pass at least one field to change.');
		}

		$data = $this->cslTopicData($changes, $current);

		if (isset($data['alias']) && $this->cslAliasTaken($data['alias'], $topicId)) {
			throw new \InvalidArgumentException('Another topic already uses the alias "' . $data['alias'] . '"; the router finds topics by alias, so it must be unique.');
		}

		// TopicModel::save() resets the parent and regenerates the alias when they are missing.
		$data += [
			'id'        => $topicId,
			'title'     => (string) $current['title'],
			'alias'     => (string) $current['alias'],
			'parent_id' => (int) $current['parent_id'],
		];

		$before = $this->cslTopicView($current);
		$after  = $this->cslTopicView($row = $this->cslSaveTopic($data, $actor));
		$diff   = [];

		foreach ($after as $key => $value) {
			if (($before[$key] ?? null) !== $value && !\in_array($key, ['modified_time', 'modified_user_id'], true)) {
				$diff[$key] = ['before' => $before[$key] ?? null, 'after' => $value];
			}
		}

		return ToolResult::json(['ok' => true, 'changes' => $diff, 'topic' => $after] + (isset($row['_warning']) ? ['warning' => $row['_warning']] : []));
	}
}
