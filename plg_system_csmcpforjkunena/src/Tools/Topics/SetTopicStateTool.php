<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;

/**
 * The topic buttons of Kunena's moderator bar (TopicController sticky(),
 * unsticky(), lock(), unlock(), delete(), undelete(), approve()), each with
 * Kunena's own permission check for this account, its KunenaTopic method, its
 * moderation log entry and its activity-integration call.
 */
final class SetTopicStateTool extends AbstractTool
{
	use KunenaBootTrait;

	private const ACTIONS = ['sticky', 'unsticky', 'lock', 'unlock', 'trash', 'restore', 'approve'];

	public function getName(): string { return 'set_kunena_topic_state'; }

	public function getDescription(): string
	{
		return 'Moderate whole Kunena topics with Kunena\'s own topic buttons: sticky / unsticky, lock / unlock, trash (Kunena\'s '
			. '"Delete": the topic and its posts are hidden, restorable), restore, approve (publish an unapproved topic). One '
			. 'action for up to 100 topics. Trashing an article\'s Kunena Discuss topic is refused (it would break the article '
			. 'page). Approving sends NO notification unless notify: true. Use delete_kunena_topics for permanent deletion.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Topic ids.'],
				'action' => ['type' => 'string', 'enum' => self::ACTIONS],
				'notify' => ['type' => 'boolean', 'description' => 'approve only. Default false. True: Kunena\'s approval notification (queued).'],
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

		$ids    = $this->kuIds($arguments, 'topic', 100);
		$action = (string) ($arguments['action'] ?? '');

		if (!\in_array($action, self::ACTIONS, true)) {
			throw new \InvalidArgumentException('action must be one of: ' . implode(', ', self::ACTIONS) . '.');
		}

		if ($action === 'trash') {
			foreach ($ids as $id) {
				$this->kuRefuseDiscussTopic($id, 'trashing it');
			}
		}

		$notify = ($arguments['notify'] ?? false) === true;

		$results = $this->kuRun($actor, function () use ($ids, $action, $notify): array {
			$out = [];

			foreach ($ids as $id) {
				$topic = KunenaTopicHelper::get($id, true);

				if (!$topic->exists()) {
					$out[] = ['id' => $id, 'ok' => false, 'error' => 'no such topic'];
					continue;
				}

				$auth   = ['sticky' => 'sticky', 'unsticky' => 'sticky', 'lock' => 'lock', 'unlock' => 'lock', 'trash' => 'delete', 'restore' => 'undelete', 'approve' => 'approve'][$action];
				$denied = $topic->tryAuthorise($auth, null, false);

				if ($denied) {
					$out[] = ['id' => $id, 'ok' => false, 'error' => 'Kunena refuses "' . $action . '" for this account: ' . $denied->getMessage()];
					continue;
				}

				$category = $topic->getCategory();
				$activity = $this->kuActivity();
				$extra    = [];

				switch ($action) {
					case 'sticky':
					case 'unsticky':
						$topic->sticky($action === 'sticky' ? 1 : 0);
						$this->kuLog(KunenaLog::TYPE_MODERATION, $action === 'sticky' ? KunenaLog::LOG_TOPIC_STICKY : KunenaLog::LOG_TOPIC_UNSTICKY, [], $category, $topic);
						$activity->onAfterSticky($topic, $action === 'sticky' ? 1 : 0);
						break;

					case 'lock':
					case 'unlock':
						$topic->lock($action === 'lock' ? 1 : 0);
						$this->kuLog(KunenaLog::TYPE_MODERATION, $action === 'lock' ? KunenaLog::LOG_TOPIC_LOCK : KunenaLog::LOG_TOPIC_UNLOCK, [], $category, $topic);
						$activity->onAfterLock($topic, $action === 'lock' ? 1 : 0);
						break;

					case 'trash':
						$topic->publish(KunenaForum::TOPIC_DELETED);
						$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_TOPIC_DELETE, [], $category, $topic);
						break;

					case 'restore':
						$topic->publish(KunenaForum::PUBLISHED);
						$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_TOPIC_UNDELETE, [], $category, $topic);
						break;

					case 'approve':
						$queue = $this->kuMailQueue();
						$topic->publish(KunenaForum::PUBLISHED);
						$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_TOPIC_APPROVE, ['mesid' => (int) $topic->first_post_id], $category, $topic);

						if ($notify) {
							$topic->sendNotification(null, true);
						}

						$extra['mail'] = ['notify' => $notify, 'queue_before' => $queue, 'queue_after' => $this->kuMailQueue()];
						break;
				}

				$fresh = KunenaTopicHelper::get($id, true);
				$out[] = ['id' => $id, 'ok' => true, 'state' => $this->kuHoldLabel((int) $fresh->hold), 'sticky' => (int) $fresh->ordering > 0, 'locked' => (int) $fresh->locked === 1] + $extra;
			}

			$this->kuClearCache();

			return $out;
		});

		$failed = array_filter($results, static fn (array $r): bool => !$r['ok']);

		return ToolResult::json([
			'ok'      => $failed === [],
			'action'  => $action,
			'results' => $results,
		], $failed !== [] && \count($failed) === \count($results));
	}
}
