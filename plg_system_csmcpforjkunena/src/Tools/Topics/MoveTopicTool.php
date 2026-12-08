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
use Joomla\CMS\Date\Date;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;

/**
 * Kunena's moderator Move form (TopicController::move()), which is one call,
 * KunenaTopic::move(), for four jobs:
 *
 *   move   whole topic to another category: topics.category_id,
 *          messages.catid, user_topics + read marks, both categories' counters;
 *          with shadow: true a "moved" placeholder stays in the old category.
 *   merge  whole topic into another topic: its posts join the target, it
 *          becomes a shadow pointing there (hidden unless shadow: true).
 *   split  some posts (message_ids, or from_message_id and every later post)
 *          into a new topic in a category, or into an existing topic.
 *
 * Authorisation is Kunena's: "move" on the topic (or on the post, for a
 * split) and "read" on the target, for this account.
 */
final class MoveTopicTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'move_kunena_topic'; }

	public function getDescription(): string
	{
		return 'Move, merge or split Kunena topics with Kunena\'s own KunenaTopic::move() (what its moderator Move form runs), so '
			. 'posts, user topics, read marks and both categories\' counters follow. move: whole topic to target_category_id '
			. '(shadow: true leaves a "moved" placeholder). merge: whole topic into target_topic_id. split: message_ids (or '
			. 'from_message_id plus every later post) into a new topic in target_category_id (new subject) or into '
			. 'target_topic_id. Optional new subject (for all posts with change_all_subjects) and topic icon. Moving changes '
			. 'the topic\'s URL. Sections cannot hold topics.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'topic_id'            => ['type' => 'integer', 'description' => 'The topic to move, merge or split.'],
				'mode'                => ['type' => 'string', 'enum' => ['move', 'merge', 'split'], 'description' => 'Default move.'],
				'target_category_id'  => ['type' => 'integer', 'description' => 'move / split: the category to put it in.'],
				'target_topic_id'     => ['type' => 'integer', 'description' => 'merge / split: the topic to put the posts in.'],
				'message_ids'         => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'split: the posts to move.'],
				'from_message_id'     => ['type' => 'integer', 'description' => 'split: this post and every later one.'],
				'shadow'              => ['type' => 'boolean', 'description' => 'move / merge: leave a visible "moved" placeholder in the old place. Default false.'],
				'subject'             => ['type' => 'string', 'description' => 'New subject (for a split into a new topic, its subject).'],
				'change_all_subjects' => ['type' => 'boolean', 'description' => 'Also change the subject of every moved post.'],
				'icon_id'             => ['type' => 'integer', 'description' => 'New topic icon.'],
				'keep_poll'           => ['type' => 'boolean', 'description' => 'split: leave the poll on the original topic.'],
			],
			'required'             => ['topic_id'],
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

		$topicId = $this->requirePositiveInt($arguments, 'topic_id');
		$mode    = (string) ($arguments['mode'] ?? 'move');

		if (!\in_array($mode, ['move', 'merge', 'split'], true)) {
			throw new \InvalidArgumentException('mode must be move, merge or split.');
		}

		$before = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kunena_topics') . ' WHERE id = ' . $topicId)->loadAssoc();

		if (!$before) {
			return ToolResult::json(['ok' => false, 'error' => 'No Kunena topic with id ' . $topicId . '.'], true);
		}

		$result = $this->kuRun($actor, function () use ($arguments, $topicId, $mode): array {
			$topic    = KunenaTopicHelper::get($topicId, true);
			$object   = $topic;
			$ids      = false;
			$warnings = [];

			if ($mode === 'split') {
				if (!empty($arguments['from_message_id'])) {
					$object = KunenaMessageHelper::get((int) $arguments['from_message_id']);

					if (!$object->exists() || (int) $object->thread !== $topicId) {
						return ['error' => 'Post ' . (int) $arguments['from_message_id'] . ' is not in topic ' . $topicId . '.'];
					}

					$ids = new Date((int) $object->time);
				} else {
					$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['message_ids'] ?? [])))));

					if ($ids === []) {
						return ['error' => 'split needs message_ids or from_message_id.'];
					}

					$inTopic = array_map('intval', $this->db->setQuery(
						'SELECT id FROM ' . $this->db->quoteName('#__kunena_messages') . ' WHERE thread = ' . $topicId . ' AND id IN (' . implode(',', $ids) . ')'
					)->loadColumn() ?: []);

					if (\count($inTopic) !== \count($ids)) {
						return ['error' => 'Not in topic ' . $topicId . ': post(s) ' . implode(', ', array_diff($ids, $inTopic)) . '. Nothing was moved.'];
					}

					$object = KunenaMessageHelper::get($ids[0]);
				}
			}

			if ($mode === 'move' || ($mode === 'split' && empty($arguments['target_topic_id']))) {
				if (empty($arguments['target_category_id'])) {
					return ['error' => 'target_category_id is required for ' . $mode . '.'];
				}

				$target = KunenaCategoryHelper::get((int) $arguments['target_category_id']);

				if (!$target->exists()) {
					return ['error' => 'No Kunena category with id ' . (int) $arguments['target_category_id'] . '.'];
				}

				if ($target->isSection()) {
					return ['error' => '"' . $target->name . '" is a section (top-level); sections hold categories, not topics.'];
				}
			} else {
				if (empty($arguments['target_topic_id'])) {
					return ['error' => 'target_topic_id is required for ' . $mode . '.'];
				}

				$target = KunenaTopicHelper::get((int) $arguments['target_topic_id']);

				if (!$target->exists()) {
					return ['error' => 'No Kunena topic with id ' . (int) $arguments['target_topic_id'] . '.'];
				}
			}

			$denied = $object->tryAuthorise('move', null, false) ?: $target->tryAuthorise('read', null, false);

			if ($denied) {
				return ['error' => 'Kunena refuses this for this account: ' . $denied->getMessage()];
			}

			if ($mode === 'merge' && isset($this->kuDiscussMap()[$topicId]) && (int) $target->hold !== 0) {
				return ['error' => 'This topic is an article\'s Kunena Discuss topic, and topic ' . (int) $target->id . ' is not published (' . $this->kuHoldLabel((int) $target->hold)
					. '). After the merge the article would render a hidden topic and fail with a 500 error, so the merge is refused. Nothing was moved.'];
			}

			if ($mode === 'merge' && isset($this->kuDiscussMap()[$topicId])) {
				$warnings[] = 'This topic is an article\'s Kunena Discuss topic. After the merge it is a shadow pointing at topic ' . (int) $target->id
					. '; Kunena Discuss follows that and updates its link on the next view of the article.';
			}

			$subject = trim((string) ($arguments['subject'] ?? ''));
			$moved   = $topic->move(
				$target,
				$ids,
				!empty($arguments['shadow']),
				$subject !== '' ? $this->kuSubject($subject) : '',
				!empty($arguments['change_all_subjects']),
				isset($arguments['icon_id']) ? (int) $arguments['icon_id'] : null,
				!empty($arguments['keep_poll']) ? 1 : 0
			);

			if (!$moved) {
				return ['error' => 'Kunena\'s move returned failure. Check the topic with get_kunena_topic.'];
			}

			$this->kuLog(
				\Kunena\Forum\Libraries\Log\KunenaLog::TYPE_MODERATION,
				$mode === 'split' ? \Kunena\Forum\Libraries\Log\KunenaLog::LOG_POST_MODERATE : \Kunena\Forum\Libraries\Log\KunenaLog::LOG_TOPIC_MODERATE,
				[
					'move'    => ['id' => $topicId, 'mesid' => $mode === 'split' ? (int) $object->id : 0, 'mode' => $mode === 'split' ? (\is_array($ids) ? 'selected' : 'newer') : 'topic'],
					'target'  => ['category_id' => (int) ($arguments['target_category_id'] ?? 0), 'topic_id' => (int) ($arguments['target_topic_id'] ?? 0)],
					'options' => ['emo' => $arguments['icon_id'] ?? null, 'subject' => $subject, 'changeAll' => !empty($arguments['change_all_subjects']), 'shadow' => !empty($arguments['shadow'])],
				],
				$topic->getCategory(),
				$topic
			);

			$this->kuClearCache();

			return [
				'result_topic_id' => $moved instanceof KunenaTopic ? (int) $moved->id : $topicId,
				'warnings'        => $warnings,
			];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result + ['note' => 'Nothing was moved.'], true);
		}

		$db     = $this->db;
		$after  = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__kunena_topics') . ' WHERE id = ' . $topicId)->loadAssoc();
		$target = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__kunena_topics') . ' WHERE id = ' . (int) $result['result_topic_id'])->loadAssoc();
		$checks = [];

		if ($mode === 'move') {
			$cat    = (int) $arguments['target_category_id'];
			$checks = [
				'topic_in_target_category' => (int) ($target['category_id'] ?? 0) === $cat,
				'posts_moved'              => $this->kuCount('kunena_messages', 'thread = ' . (int) $result['result_topic_id'] . ' AND catid <> ' . $cat) === 0,
			];
		} elseif ($mode === 'merge') {
			$checks = [
				'source_is_shadow' => (int) ($after['moved_id'] ?? 0) === (int) $arguments['target_topic_id'],
				'no_posts_left'    => $this->kuCount('kunena_messages', 'thread = ' . $topicId) === 0,
			];
		} else {
			$checks = ['new_or_target_topic_has_posts' => $this->kuCount('kunena_messages', 'thread = ' . (int) $result['result_topic_id']) > 0];
		}

		$ok       = !\in_array(false, $checks, true);
		$warnings = $result['warnings'];

		if ($note = $this->kuUrlNote()) {
			$warnings[] = $note;
		}

		return ToolResult::json([
			'ok'           => $ok,
			'mode'         => $mode,
			'source_topic' => $after ? $this->kuFormatTopicRow($after) : null,
			'result_topic' => $target ? $this->kuFormatTopicRow($target) : null,
			'checks'       => $checks,
			'warnings'     => $warnings,
			'note'         => 'Category counters were updated by Kunena; run check_kunena_health to compare them with a fresh count.',
		], !$ok);
	}
}
