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

/**
 * Kunena's admin user actions "Trash user messages" (UsersController::
 * trashusermessages(): KunenaMessage::publish(DELETED) on each) and "Move user
 * messages" (UserController::moveMessages(): KunenaTopic::move() of each
 * post's topic to a category).
 */
final class ModerateUserMessagesTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'moderate_kunena_user_messages'; }

	public function getDescription(): string
	{
		return 'Act on every post by one or more members, as Kunena\'s admin user actions do: "trash" hides all their posts '
			. '(restorable), "move" moves the topics their posts are in to a category. Posts that are the first post of an '
			. 'article\'s Kunena Discuss topic are skipped. dry_run counts what would change.';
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

		$count = $this->kuCount('kunena_messages', 'userid IN (' . implode(',', $users) . ') AND hold = 0');

		if (!empty($arguments['dry_run'])) {
			return ToolResult::json(['ok' => true, 'dry_run' => true, 'published_posts' => $count]);
		}

		$catid = (int) ($arguments['target_category_id'] ?? 0);

		if ($action === 'move' && $catid <= 0) {
			throw new \InvalidArgumentException('move needs target_category_id.');
		}

		$result = $this->kuRun($actor, function () use ($users, $action, $catid): array {
			$discuss = $this->kuDiscussMap();
			$done    = 0;
			$skipped = 0;
			$errors  = [];
			$target  = $action === 'move' ? KunenaCategoryHelper::get($catid) : null;

			if ($target && (!$target->exists() || $target->isSection())) {
				return ['error' => 'Category ' . $catid . ' does not exist or is a section.'];
			}

			foreach ($users as $userId) {
				[, $messages] = KunenaMessageHelper::getLatestMessages(false, 0, 0, ['starttime' => '-1', 'nolimit' => -1, 'user' => $userId]);
				$movedTopics  = [];

				foreach ($messages as $message) {
					$topic = $message->getTopic();

					if (isset($discuss[(int) $topic->id]) && (int) $topic->first_post_id === (int) $message->id) {
						$skipped++;
						continue;
					}

					if ($action === 'trash') {
						$message->publish(KunenaForum::DELETED);
						$done++;
					} elseif (!isset($movedTopics[(int) $topic->id])) {
						if ($message->tryAuthorise('move', null, false)) {
							$errors[] = 'post ' . (int) $message->id . ': not allowed to move';
							continue;
						}

						try {
							$topic->move($target, false, false, '', false);
							$movedTopics[(int) $topic->id] = true;
							$done++;
						} catch (\Throwable $e) {
							$errors[] = 'topic ' . (int) $topic->id . ': ' . $e->getMessage();
						}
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
			'errors'              => $result['errors'],
			'note'                => $action === 'move' ? $this->kuUrlNote() : null,
		]);
	}
}
