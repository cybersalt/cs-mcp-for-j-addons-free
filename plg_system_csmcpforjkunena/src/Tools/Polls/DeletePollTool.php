<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Polls;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;

/** Kunena's "delete poll" from the edit form: poll.edit + poll.delete, KunenaPoll::delete() (options and votes too). */
final class DeletePollTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'delete_kunena_poll'; }

	public function getDescription(): string
	{
		return 'Remove the poll from a Kunena topic, with its options and votes, through Kunena\'s own poll class. The topic stays.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['topic_id' => ['type' => 'integer']], 'required' => ['topic_id'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireUser($actor);

		$topicId = $this->requirePositiveInt($arguments, 'topic_id');

		$result = $this->kuRun($actor, function () use ($topicId): array {
			$topic = KunenaTopicHelper::get($topicId, true);

			if (!$topic->exists()) {
				return ['error' => 'No Kunena topic with id ' . $topicId . '.'];
			}

			if (!(int) $topic->poll_id) {
				return ['poll_id' => 0, 'note' => 'This topic has no poll.'];
			}

			$denied = $topic->tryAuthorise('poll.edit', null, false) ?: $topic->tryAuthorise('poll.delete', null, false);

			if ($denied) {
				return ['error' => 'Kunena refuses this for this account: ' . $denied->getMessage()];
			}

			$pollId = (int) $topic->poll_id;
			$topic->getPoll()->delete();
			$topic = KunenaTopicHelper::get($topicId, true);

			if ((int) $topic->poll_id === $pollId) {
				$topic->poll_id = 0;
				$topic->save();
			}

			$this->kuClearCache();

			return ['poll_id' => $pollId];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$gone = $result['poll_id'] === 0 || $this->kuCount('kunena_polls', 'id = ' . (int) $result['poll_id']) === 0;

		return ToolResult::json(['ok' => $gone, 'deleted_poll_id' => $result['poll_id'] ?: null, 'note' => $result['note'] ?? null], !$gone);
	}
}
