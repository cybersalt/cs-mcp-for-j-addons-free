<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;

/**
 * Kunena's admin user actions "Trash user messages" (UsersController::
 * trashusermessages(): KunenaMessage::publish(DELETED) on each) and "Move user
 * messages" (UserController::moveMessages(): KunenaTopic::move()). Unlike
 * Kunena's, "move" moves only the topics the members started: Kunena's moves
 * every topic they ever replied in, other people's included.
 */
final class ModerateUserMessagesTool extends AbstractTool
{
	use KunenaBootTrait;

	private const MAX_USERS = 20;

	private const MAX_POSTS = 2000;

	private const MAX_TOPICS = 500;

	public function getName(): string { return 'moderate_kunena_user_messages'; }

	public function getDescription(): string
	{
		return 'Act on every post by one or more members (up to 20): "trash" hides all their posts (restorable, up to 2000), '
			. '"move" moves the topics they STARTED to a category (up to 500; other people\'s topics they only replied in stay '
			. 'put). Articles\' Kunena Discuss topics and their first posts are never moved or trashed. dry_run lists the topic '
			. 'ids that would change.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'user_ids'           => ['type' => 'array', 'items' => ['type' => 'integer']],
				'action'             => ['type' => 'string', 'enum' => ['trash', 'move']],
				'target_category_id' => ['type' => 'integer', 'description' => 'move: the category.'],
				'dry_run'            => ['type' => 'boolean'],
			],
			'required'             => ['user_ids', 'action'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.edit.state');

		$users  = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['user_ids'] ?? [])))));
		$action = (string) ($arguments['action'] ?? '');

		if ($users === [] || !\in_array($action, ['trash', 'move'], true)) {
			throw new \InvalidArgumentException('user_ids and action (trash or move) are required.');
		}

		foreach ($users as $u) {
			$this->requireCanEditTargetUser($actor, $u);
		}

		if (\count($users) > self::MAX_USERS) {
			throw new \InvalidArgumentException('At most ' . self::MAX_USERS . ' members per call. Nothing was changed.');
		}

		$in      = implode(',', $users);
		$count   = $this->kuCount('kunena_messages', 'userid IN (' . $in . ') AND hold = 0');
		$discuss = $this->kuDiscussMap();

		// move: the topics these members STARTED, never an article's Discuss topic
		// (other people's topics they only replied in stay where they are).
		$started = array_map('intval', $this->db->setQuery(
			'SELECT id FROM ' . $this->db->quoteName('#__kunena_topics') . ' WHERE first_post_userid IN (' . $in . ') AND moved_id = 0 AND hold = 0 ORDER BY id'
		)->loadColumn() ?: []);
		$topics      = array_values(array_filter($started, static fn (int $t): bool => !isset($discuss[$t])));
		$discussOwn  = array_values(array_diff($started, $topics));

		if ($action === 'trash' && $count > self::MAX_POSTS) {
			throw new \InvalidArgumentException('These members have ' . $count . ' published posts; one call trashes at most ' . self::MAX_POSTS . '. Pass fewer members. Nothing was changed.');
		}

		if ($action === 'move' && \count($topics) > self::MAX_TOPICS) {
			throw new \InvalidArgumentException('These members started ' . \count($topics) . ' topics; one call moves at most ' . self::MAX_TOPICS . '. Pass fewer members. Nothing was changed.');
		}

		if (!empty($arguments['dry_run'])) {
			return ToolResult::json($action === 'trash'
				? ['ok' => true, 'dry_run' => true, 'action' => 'trash', 'published_posts' => $count, 'topics_touched' => array_map('intval', $this->db->setQuery(
					'SELECT DISTINCT thread FROM ' . $this->db->quoteName('#__kunena_messages') . ' WHERE userid IN (' . $in . ') AND hold = 0 ORDER BY thread'
				)->loadColumn() ?: [])]
				: ['ok' => true, 'dry_run' => true, 'action' => 'move', 'topics_to_move' => $topics, 'skipped_discuss_topics' => $discussOwn]);
		}

		$catid = (int) ($arguments['target_category_id'] ?? 0);

		if ($action === 'move' && $catid <= 0) {
			throw new \InvalidArgumentException('move needs target_category_id.');
		}

		$result = $this->kuRun($actor, function () use ($users, $action, $catid, $discuss, $topics, $actor): array {
			$done    = 0;
			$skipped = 0;
			$errors  = [];

			if ($action === 'move') {
				$target = KunenaCategoryHelper::get($catid);

				if (!$target->exists() || $target->isSection()) {
					return ['error' => 'Category ' . $catid . ' does not exist or is a section.'];
				}

				foreach ($topics as $topicId) {
					$topic = KunenaTopicHelper::get($topicId);

					if ($topic->tryAuthorise('move', null, false)) {
						$errors[] = 'topic ' . $topicId . ': not allowed to move';
						continue;
					}

					try {
						$topic->move($target, false, false, '', false);
						$done++;
					} catch (\Throwable $e) {
						$errors[] = 'topic ' . $topicId . ': ' . $this->exceptionTextForClient($e, $actor);
					}
				}
			} else {
				foreach ($users as $userId) {
					[, $messages] = KunenaMessageHelper::getLatestMessages(false, 0, 0, ['starttime' => '-1', 'nolimit' => -1, 'user' => $userId]);

					foreach ($messages as $message) {
						$topic = $message->getTopic();

						if (isset($discuss[(int) $topic->id]) && (int) $topic->first_post_id === (int) $message->id) {
							$skipped++;
							continue;
						}

						if ($message->tryAuthorise('delete', null, false)) {
							$errors[] = 'post ' . (int) $message->id . ': not allowed to trash';
							continue;
						}

						$message->publish(KunenaForum::DELETED);
						$done++;
					}
				}
			}

			$this->kuClearCache();

			return ['changed' => $done, 'skipped_discuss_first_posts' => $skipped, 'errors' => $errors];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$left = $this->kuCount('kunena_messages', 'userid IN (' . implode(',', $users) . ') AND hold = 0');

		return ToolResult::json([
			'ok'                  => $result['errors'] === [],
			'action'              => $action,
			'published_before'    => $count,
			'published_after'     => $left,
			($action === 'trash' ? 'posts_trashed' : 'topics_moved') => $result['changed'],
			'skipped_discuss_first_posts' => $result['skipped_discuss_first_posts'],
			'skipped_discuss_topics' => $action === 'move' ? $discussOwn : [],
			'errors'              => $result['errors'],
			'note'                => $action === 'move' ? $this->kuUrlNote() : null,
		]);
	}
}
