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
use Kunena\Forum\Libraries\Log\KunenaLog;

/** Kunena's "reset votes" (TopicController::resetvotes()): category moderators only, KunenaTopic::resetvotes(). */
final class ResetPollVotesTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'reset_kunena_poll_votes'; }

	public function getDescription(): string
	{
		return 'Reset every vote in a Kunena topic\'s poll to zero and forget who voted (Kunena\'s moderator "reset votes"). '
			. 'Options stay. Moderators of the topic\'s category only.';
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

			if (!$topic->exists() || !(int) $topic->poll_id) {
				return ['error' => 'Topic ' . $topicId . ' does not exist or has no poll.'];
			}

			if (!$this->kuMe()->isModerator($topic->getCategory())) {
				return ['error' => 'Only moderators of the topic\'s category may reset its poll.'];
			}

			$topic->resetvotes();
			$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_POLL_MODERATE, [], $topic->getCategory(), $topic);
			$this->kuClearCache();

			return ['poll_id' => (int) $topic->poll_id];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$votes  = (int) $this->db->setQuery('SELECT COALESCE(SUM(votes), 0) FROM ' . $this->db->quoteName('#__kunena_polls_options') . ' WHERE pollid = ' . (int) $result['poll_id'])->loadResult();
		$voters = $this->kuCount('kunena_polls_users', 'pollid = ' . (int) $result['poll_id']);

		return ToolResult::json(['ok' => $votes === 0 && $voters === 0, 'poll_id' => $result['poll_id'], 'votes' => $votes, 'voters' => $voters]);
	}
}
