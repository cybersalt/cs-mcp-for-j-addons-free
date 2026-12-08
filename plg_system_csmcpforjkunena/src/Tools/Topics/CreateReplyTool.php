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
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;

/**
 * Reply in a topic as the MCP token's own account.
 *
 * Kunena's TopicController::post() for a reply: the parent post's "reply"
 * permission for this account (topic readable, not locked unless moderator,
 * category allows replies), KunenaMessage::newReply(), the same checks and
 * save as a new topic (see KunenaBootTrait::kuSavePost()).
 */
final class CreateReplyTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'create_kunena_reply'; }

	public function getDescription(): string
	{
		return 'Reply in a Kunena topic as the Joomla account this MCP token belongs to, through Kunena\'s own classes. Give '
			. 'topic_id (replies to the first post) or message_id (replies to that post). BBCode message; optional subject, '
			. 'quote of the post answered, private part, subscribe, past posting time. Sends and queues NO email by default; '
			. 'notify: true runs Kunena\'s own notification step (topic subscribers, moderators, administrators per Kunena\'s '
			. 'settings). The same text by this account in the same topic in the last 24 hours is refused, so a retry cannot '
			. 'post twice.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'topic_id'        => ['type' => 'integer', 'description' => 'Topic to reply in (the reply answers its first post).'],
				'message_id'      => ['type' => 'integer', 'description' => 'Or: the post being answered.'],
				'message'         => ['type' => 'string', 'description' => 'Reply text in Kunena BBCode. Line breaks are kept.'],
				'subject'         => ['type' => 'string', 'description' => 'Optional subject. Default: the subject of the post answered.'],
				'quote'           => ['type' => 'boolean', 'description' => 'Put the answered post in a [quote] block before the text, as Kunena\'s Quote button does.'],
				'time'            => ['type' => 'string', 'description' => 'Optional past posting time (UTC unless a zone is given). Must be after the topic\'s last post, or Kunena moves it to one second after. Moderators of the category only.'],
				'private_text'    => ['type' => 'string', 'description' => 'Optional private part, shown only to the author and moderators.'],
				'subscribe'       => ['type' => 'boolean', 'description' => 'Subscribe this account to the topic.'],
				'notify'          => ['type' => 'boolean', 'description' => 'Default false: nothing is queued or sent. True: Kunena\'s own notification step.'],
				'allow_duplicate' => ['type' => 'boolean', 'description' => 'Skip the 24-hour same-text guard.'],
			],
			'required'             => ['message'],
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

		$topicId = (int) ($arguments['topic_id'] ?? 0);
		$mesId   = (int) ($arguments['message_id'] ?? 0);

		if ($topicId <= 0 && $mesId <= 0) {
			throw new \InvalidArgumentException('Give topic_id or message_id.');
		}

		$body   = (string) $this->kuBody($arguments, 'message');
		$result = $this->kuRun($actor, fn (): array => $this->reply($arguments, $topicId, $mesId, $body));

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$msgRow = $this->db->setQuery(
			'SELECT m.*, t.message FROM ' . $this->db->quoteName('#__kunena_messages') . ' m LEFT JOIN ' . $this->db->quoteName('#__kunena_messages_text')
			. ' t ON t.mesid = m.id WHERE m.id = ' . (int) $result['message_id']
		)->loadAssoc();
		$topicRow = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kunena_topics') . ' WHERE id = ' . (int) $result['topic_id'])->loadAssoc();

		$checks = [
			'message_exists'      => \is_array($msgRow),
			'in_topic'            => \is_array($msgRow) && (int) $msgRow['thread'] === (int) $result['topic_id'],
			'author_is_this_user' => \is_array($msgRow) && (int) $msgRow['userid'] === (int) $actor->id,
			'topic_post_count'    => \is_array($topicRow) && ((int) $msgRow['hold'] !== 0 || (int) $topicRow['posts'] === (int) $result['posts_before'] + 1),
		];

		$ok = !\in_array(false, $checks, true);

		return ToolResult::json([
			'ok'       => $ok,
			'message'  => \is_array($msgRow) ? $this->kuFormatMessageRow($msgRow) : null,
			'topic'    => \is_array($topicRow) ? $this->kuFormatTopicRow($topicRow) : null,
			'extras'   => $result['extras'],
			'mail'     => $result['mail'],
			'checks'   => $checks,
			'warnings' => $result['warnings'],
		], !$ok);
	}

	private function reply(array $arguments, int $topicId, int $mesId, string $body): array
	{
		$time = $this->kuTime($arguments['time'] ?? null, 'time');

		if ($mesId > 0) {
			$parent = KunenaMessageHelper::get($mesId);

			if (!$parent->exists()) {
				return ['error' => 'No Kunena post with id ' . $mesId . '.'];
			}
		} else {
			$topic = KunenaTopicHelper::get($topicId);

			if (!$topic->exists()) {
				return ['error' => 'No Kunena topic with id ' . $topicId . '.'];
			}

			if ((int) $topic->moved_id > 0) {
				return ['error' => 'Topic ' . $topicId . ' is a shadow of a moved topic; reply in topic ' . (int) $topic->moved_id . ' instead.'];
			}

			$parent = KunenaMessageHelper::get((int) $topic->first_post_id);
		}

		$denied = $parent->tryAuthorise('reply', null, false);

		if ($denied) {
			return ['error' => 'Kunena refuses a reply to post ' . (int) $parent->id . ' for this account: ' . $denied->getMessage()];
		}

		$me    = $this->kuMe();
		$topic = $parent->getTopic();

		if (empty($arguments['allow_duplicate'])) {
			$dup = (int) $this->db->setQuery(
				'SELECT m.id FROM ' . $this->db->quoteName('#__kunena_messages') . ' m INNER JOIN ' . $this->db->quoteName('#__kunena_messages_text') . ' t ON t.mesid = m.id'
				. ' WHERE m.thread = ' . (int) $topic->id
				. ' AND m.userid = ' . (int) $me->userid
				. ' AND m.time > ' . (time() - 86400)
				. ' AND t.message = ' . $this->db->quote($body),
				0,
				1
			)->loadResult();

			if ($dup > 0) {
				return ['error' => 'This account already posted this exact text in topic ' . (int) $topic->id . ' in the last 24 hours (post ' . $dup . '). Refused so a retry cannot post twice; pass allow_duplicate: true if it is wanted.', 'duplicate_of' => $dup];
			}
		}

		$fields = ['message' => $body, 'quote' => false];

		if (isset($arguments['subject']) && trim((string) $arguments['subject']) !== '') {
			$fields['subject'] = $this->kuSubject((string) $arguments['subject']);
		}

		if (!empty($arguments['quote'])) {
			// newReply() with quote builds the [quote] block and ignores the text, as Kunena's Quote button does; add ours after it.
			[$topic, $message] = $parent->newReply(['quote' => true], (int) $parent->userid);
			$message->message .= "\n" . $body;

			if (isset($fields['subject'])) {
				$message->subject = $fields['subject'];
			}
		} else {
			[$topic, $message] = $parent->newReply($fields);
		}

		$postsBefore = (int) $topic->posts;

		$saved = $this->kuSavePost($topic, $message, $topic->getCategory(), [
			'notify'       => ($arguments['notify'] ?? false) === true,
			'time'         => $time,
			'subscribe'    => !empty($arguments['subscribe']),
			'private_text' => isset($arguments['private_text']) ? trim((string) $arguments['private_text']) : null,
			'poll'         => null,
			'is_new_topic' => false,
			'parent_id'    => (int) $parent->id,
		]);

		if ($html = $this->kuHtmlWarning($body)) {
			$saved['warnings'][] = $html;
		}

		return [
			'topic_id'     => (int) $topic->id,
			'message_id'   => (int) $message->id,
			'posts_before' => $postsBefore,
			'warnings'     => $saved['warnings'],
			'extras'       => $saved['extras'],
			'mail'         => $saved['mail'],
		];
	}
}
