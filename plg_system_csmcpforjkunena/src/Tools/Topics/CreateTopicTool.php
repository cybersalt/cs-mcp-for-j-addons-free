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
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;

/**
 * Start a topic as the MCP token's own account.
 *
 * Follows Kunena's TopicController::post() for a new topic: the category's
 * topic.create permission for this account, KunenaCategory::newTopic(), the
 * controller's checks (new-user hold, links, link count, empty text), the
 * activity integration, KunenaMessage::save() (which creates the topic and
 * updates the category, user and user-topic counters), the moderation log,
 * then the optional poll, private part and subscription. The notification
 * step (processNotification(), which queues mail to category subscribers,
 * moderators and administrators) runs only with notify: true.
 */
final class CreateTopicTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'create_kunena_topic'; }

	public function getDescription(): string
	{
		return 'Start a new Kunena forum topic as the Joomla account this MCP token belongs to, through Kunena\'s own classes, '
			. 'so counters, the author\'s post count and read marks update as on the forum. Subject + BBCode message; optional '
			. 'poll, sticky, locked, topic icon, a private part (visible to the author and moderators), subscribe, and a past '
			. 'posting time. Sends and queues NO email by default; notify: true runs Kunena\'s own notification step (mail to '
			. 'category subscribers, moderators, administrators per Kunena\'s settings). A topic with the same subject by this '
			. 'account in the same category in the last 24 hours is refused, so a retry cannot post twice. Sections (top-level '
			. 'categories) cannot hold topics.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'category_id'     => ['type' => 'integer', 'description' => 'Kunena category id (not a section). list_kunena_categories shows them.'],
				'subject'         => ['type' => 'string', 'description' => 'Topic subject (max 255 bytes).'],
				'message'         => ['type' => 'string', 'description' => 'First post, in Kunena BBCode ([b], [i], [url=...]...[/url], [img], [quote], [code], [list]...). Line breaks are kept. HTML is shown as text.'],
				'icon_id'         => ['type' => 'integer', 'description' => 'Topic icon id, when Kunena\'s topic icons are on.'],
				'time'            => ['type' => 'string', 'description' => 'Optional past posting time (YYYY-MM-DD HH:MM:SS UTC, ISO with zone, or Unix timestamp). Default now. Future times are refused. Moderators of the category only.'],
				'sticky'          => ['type' => 'boolean', 'description' => 'Pin the topic to the top of its category (needs moderator rights there).'],
				'locked'          => ['type' => 'boolean', 'description' => 'Lock the topic so members cannot reply (needs moderator rights there).'],
				'poll'            => [
					'type'        => 'object',
					'description' => 'Optional poll: {title, options: [at least 2], ends?: date}. The category must allow polls.',
					'properties'  => [
						'title'   => ['type' => 'string'],
						'options' => ['type' => 'array', 'items' => ['type' => 'string']],
						'ends'    => ['type' => 'string'],
					],
				],
				'private_text'    => ['type' => 'string', 'description' => 'Optional private part, shown only to the author and moderators.'],
				'subscribe'       => ['type' => 'boolean', 'description' => 'Subscribe this account to the topic. Default false.'],
				'notify'          => ['type' => 'boolean', 'description' => 'Default false: nothing is queued or sent. True: Kunena\'s own notification step.'],
				'allow_duplicate' => ['type' => 'boolean', 'description' => 'Skip the 24-hour same-subject guard.'],
			],
			'required'             => ['category_id', 'subject', 'message'],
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

		$catid = $this->requirePositiveInt($arguments, 'category_id');
		$body  = (string) $this->kuBody($arguments, 'message');
		$poll  = $this->kuPollArg($arguments);

		$result = $this->kuRun($actor, function () use ($arguments, $catid, $body, $poll): array {
			$subject  = $this->kuSubject((string) ($arguments['subject'] ?? ''));
			$time     = $this->kuTime($arguments['time'] ?? null, 'time');
			$category = KunenaCategoryHelper::get($catid);

			if (!$category->exists()) {
				return ['error' => 'No Kunena category with id ' . $catid . '.'];
			}

			// Kunena's own check for this account: published, readable, not a
			// section, not locked (unless moderator), not banned, may create topics.
			$denied = $category->tryAuthorise('topic.create', null, false);

			if ($denied) {
				return ['error' => 'Kunena refuses a new topic in "' . $category->name . '" (id ' . $catid . ') for this account: ' . $denied->getMessage()
					. ($category->isSection() ? ' It is a section (top-level category); sections hold categories, not topics.' : '')];
			}

			$me = $this->kuMe();

			if (empty($arguments['allow_duplicate'])) {
				$dup = (int) $this->db->setQuery(
					'SELECT id FROM ' . $this->db->quoteName('#__kunena_topics')
					. ' WHERE category_id = ' . (int) $catid
					. ' AND first_post_userid = ' . (int) $me->userid
					. ' AND subject = ' . $this->db->quote($subject)
					. ' AND first_post_time > ' . (time() - 86400)
					. ' AND moved_id = 0',
					0,
					1
				)->loadResult();

				if ($dup > 0) {
					return ['error' => 'This account already started a topic with this subject in this category in the last 24 hours (topic ' . $dup . '). Refused so a retry cannot post twice; pass allow_duplicate: true if a second one is wanted.', 'duplicate_of' => $dup];
				}
			}

			$fields = ['subject' => $subject, 'message' => $body];

			[$topic, $message] = $category->newTopic($fields, null, ['category_id' => (int) $category->id]);

			// As Kunena's post controller: the topic icon only with topic icons on and the right to edit the topic.
			if (isset($arguments['icon_id']) && $this->kuSetting('topicIcons', 0) && $topic->isAuthorised('edit')) {
				$topic->icon_id = max(0, (int) $arguments['icon_id']);
			}

			$saved = $this->kuSavePost($topic, $message, $category, [
				'notify'       => ($arguments['notify'] ?? false) === true,
				'time'         => $time,
				'subscribe'    => !empty($arguments['subscribe']),
				'private_text' => isset($arguments['private_text']) ? trim((string) $arguments['private_text']) : null,
				'poll'         => $poll,
				'is_new_topic' => true,
				'parent_id'    => 0,
			]);

			$warnings = $saved['warnings'];
			$topic    = KunenaTopicHelper::get((int) $message->thread, true);

			foreach (['sticky' => 'sticky', 'locked' => 'lock'] as $arg => $action) {
				if (empty($arguments[$arg])) {
					continue;
				}

				if ($topic->isAuthorised($action)) {
					$arg === 'sticky' ? $topic->sticky(1) : $topic->lock(1);
					$this->kuLog(\Kunena\Forum\Libraries\Log\KunenaLog::TYPE_MODERATION, $arg === 'sticky' ? \Kunena\Forum\Libraries\Log\KunenaLog::LOG_TOPIC_STICKY : \Kunena\Forum\Libraries\Log\KunenaLog::LOG_TOPIC_LOCK, [], $category, $topic);
				} else {
					$warnings[] = 'The topic was created but NOT made ' . $arg . ': this account may not do that in this category.';
				}
			}

			if ($html = $this->kuHtmlWarning($body)) {
				$warnings[] = $html;
			}

			return [
				'topic_id'   => (int) $topic->id,
				'message_id' => (int) $message->id,
				'warnings'   => $warnings,
				'extras'     => $saved['extras'],
				'mail'       => $saved['mail'],
				'category'   => ['id' => (int) $category->id, 'name' => (string) $category->name],
			];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		// Verify independently.
		$topicRow = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kunena_topics') . ' WHERE id = ' . (int) $result['topic_id'])->loadAssoc();
		$msgRow   = $this->db->setQuery(
			'SELECT m.*, t.message FROM ' . $this->db->quoteName('#__kunena_messages') . ' m LEFT JOIN ' . $this->db->quoteName('#__kunena_messages_text')
			. ' t ON t.mesid = m.id WHERE m.id = ' . (int) $result['message_id']
		)->loadAssoc();

		$checks = [
			'topic_exists'        => \is_array($topicRow),
			'message_exists'      => \is_array($msgRow),
			'first_post_is_this'  => \is_array($topicRow) && (int) $topicRow['first_post_id'] === (int) $result['message_id'],
			'author_is_this_user' => \is_array($msgRow) && (int) $msgRow['userid'] === (int) $actor->id,
			'text_stored'         => \is_array($msgRow) && trim((string) $msgRow['message']) !== '',
		];

		$ok = !\in_array(false, $checks, true);

		return ToolResult::json([
			'ok'       => $ok,
			'topic'    => \is_array($topicRow) ? $this->kuFormatTopicRow($topicRow) : null,
			'message'  => \is_array($msgRow) ? $this->kuFormatMessageRow($msgRow) : null,
			'category' => $result['category'],
			'extras'   => $result['extras'],
			'mail'     => $result['mail'],
			'checks'   => $checks,
			'warnings' => $result['warnings'],
		], !$ok);
	}
}
