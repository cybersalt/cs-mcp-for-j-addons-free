<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Messages;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;

/**
 * Kunena's post buttons (TopicController approve(), delete() and undelete()
 * with a mesid): Kunena's permission check, KunenaMessage::publish() (which
 * moves the post's count in and out of the topic, category and author, and
 * finds a new first/last post), the moderation log and, for undelete, the
 * activity integration. This is how the moderation queue is worked.
 */
final class SetMessageStateTool extends AbstractTool
{
	use KunenaBootTrait;

	private const ACTIONS = ['approve', 'trash', 'restore'];

	public function getName(): string { return 'set_kunena_message_state'; }

	public function getDescription(): string
	{
		return 'Moderate individual Kunena posts with Kunena\'s own buttons: approve (publish a post from the moderation queue), '
			. 'trash (Kunena\'s "Delete": hidden, restorable) or restore. Up to 100 posts per call. Approving sends NO '
			. 'notification unless notify: true. Trashing the first post of an article\'s Kunena Discuss topic is refused.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Post ids.'],
				'action' => ['type' => 'string', 'enum' => self::ACTIONS],
				'notify' => ['type' => 'boolean', 'description' => 'approve only. Default false. True: Kunena\'s notification for the approved post (queued).'],
			],
			'required'             => ['ids', 'action'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireUser($actor);

		$ids    = $this->kuIds($arguments, 'post', 100);
		$action = (string) ($arguments['action'] ?? '');
		$notify = ($arguments['notify'] ?? false) === true;

		if (!\in_array($action, self::ACTIONS, true)) {
			throw new \InvalidArgumentException('action must be approve, trash or restore.');
		}

		if ($action === 'trash') {
			$discuss = $this->kuDiscussMap();
			$firsts  = $this->db->setQuery(
				'SELECT id, first_post_id FROM ' . $this->db->quoteName('#__kunena_topics') . ' WHERE first_post_id IN (' . implode(',', $ids) . ')'
			)->loadAssocList('first_post_id', 'id') ?: [];

			foreach ($firsts as $mesid => $topicId) {
				if (isset($discuss[(int) $topicId])) {
					throw new \RuntimeException('Post ' . (int) $mesid . ' is the first post of topic ' . (int) $topicId . ', the Kunena Discuss topic of article(s) '
						. implode(', ', $discuss[(int) $topicId]) . '. Trashing it can hide the topic and break the article page. Nothing was changed.');
				}
			}
		}

		$results = $this->kuRun($actor, function () use ($ids, $action, $notify): array {
			$out = [];

			foreach ($ids as $id) {
				$message = KunenaMessageHelper::get($id, true);

				if (!$message->exists()) {
					$out[] = ['id' => $id, 'ok' => false, 'error' => 'no such post'];
					continue;
				}

				$auth   = ['approve' => 'approve', 'trash' => 'delete', 'restore' => 'undelete'][$action];
				$denied = $message->tryAuthorise($auth, null, false);

				if ($denied) {
					$out[] = ['id' => $id, 'ok' => false, 'error' => 'Kunena refuses "' . $action . '" for this account: ' . $denied->getMessage()];
					continue;
				}

				$topic    = $message->getTopic();
				$category = $topic->getCategory();
				$queue    = $this->kuMailQueue();
				$extra    = [];

				if ($action === 'approve') {
					$message->publish(KunenaForum::PUBLISHED);
					$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_POST_APPROVE, ['mesid' => $id], $category, $topic, $message->getAuthor());

					if ($notify && (int) $message->modified_by !== (int) $message->userid) {
						$message->processNotification(null, true);
					}

					$extra['mail'] = ['notify' => $notify, 'queue_before' => $queue, 'queue_after' => $this->kuMailQueue()];
				} elseif ($action === 'trash') {
					$message->publish(KunenaForum::DELETED);
					$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_POST_DELETE, ['mesid' => $id], $category, $topic);
				} else {
					$message->publish(KunenaForum::PUBLISHED);
					$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_POST_UNDELETE, ['mesid' => $id], $category, $topic);
					$this->kuActivity()->onAfterUndelete($message);
				}

				$fresh = KunenaMessageHelper::get($id, true);
				$out[] = ['id' => $id, 'ok' => (int) $fresh->hold === ($action === 'trash' ? KunenaForum::DELETED : KunenaForum::PUBLISHED), 'state' => $this->kuHoldLabel((int) $fresh->hold), 'topic_id' => (int) $fresh->thread] + $extra;
			}

			$this->kuClearCache();

			return $out;
		});

		$failed = array_filter($results, static fn (array $r): bool => !$r['ok']);

		return ToolResult::json(['ok' => $failed === [], 'action' => $action, 'results' => $results], $failed !== [] && \count($failed) === \count($results));
	}
}
