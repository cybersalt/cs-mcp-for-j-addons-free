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

/**
 * Kunena's poll Vote button (TopicController::vote()) as this account:
 * "poll.vote" (not locked, not expired, Kunena's vote limits), then
 * KunenaPoll::saveVote().
 *
 * Only a FIRST vote. Changing a vote is refused: Kunena 7.1.1's saveVote()
 * writes a changed vote as "INSERT ... WHERE", which MySQL rejects after it has
 * already moved the option counts, so the counts would go wrong.
 */
final class VotePollTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'vote_kunena_poll'; }

	public function getDescription(): string
	{
		return 'Vote in a Kunena topic\'s poll as the Joomla account this MCP token belongs to, through Kunena\'s own poll class '
			. 'and vote rules. First vote only (Kunena 7.1.1 cannot change a vote correctly). get_kunena_topic shows option ids.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['topic_id' => ['type' => 'integer'], 'option_id' => ['type' => 'integer']],
			'required'             => ['topic_id', 'option_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireUser($actor);

		$topicId  = $this->requirePositiveInt($arguments, 'topic_id');
		$optionId = $this->requirePositiveInt($arguments, 'option_id');

		$result = $this->kuRun($actor, function () use ($topicId, $optionId): array {
			$topic = KunenaTopicHelper::get($topicId, true);

			if (!$topic->exists() || !(int) $topic->poll_id) {
				return ['error' => 'Topic ' . $topicId . ' does not exist or has no poll.'];
			}

			$poll = $topic->getPoll();

			if ($poll->getMyVotes()) {
				return ['error' => 'This account has already voted in this poll; Kunena 7.1.1 cannot change a vote without corrupting the counts, so it is refused.'];
			}

			$denied = $topic->tryAuthorise('poll.vote', null, false);

			if ($denied) {
				return ['error' => 'Kunena refuses this vote for this account: ' . $denied->getMessage()];
			}

			$poll->saveVote($optionId, $topic);
			$this->kuClearCache();

			return ['poll_id' => (int) $poll->id];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$voted = $this->kuCount('kunena_polls_users', 'pollid = ' . (int) $result['poll_id'] . ' AND userid = ' . (int) $actor->id . ' AND lastvote = ' . $optionId) > 0;

		return ToolResult::json(['ok' => $voted, 'poll_id' => $result['poll_id'], 'option_id' => $optionId, 'votes_on_option' => (int) $this->db->setQuery('SELECT votes FROM ' . $this->db->quoteName('#__kunena_polls_options') . ' WHERE id = ' . $optionId)->loadResult()], !$voted);
	}
}
