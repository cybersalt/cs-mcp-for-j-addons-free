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
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;

/**
 * Kunena's Edit (TopicController::edit()): the post's "edit" permission for
 * this account (own post within the edit time, or moderator), then
 * KunenaMessage::edit() (text, subject, reason; modified_by / modified_time),
 * the topic's subject when it is the first post or this account moderates,
 * the activity integration and the moderation log. A moderated category puts
 * a non-moderator's edited post back in the queue, as Kunena does.
 */
final class UpdateMessageTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'update_kunena_message'; }

	public function getDescription(): string
	{
		return 'Edit a Kunena post with Kunena\'s own Edit: new BBCode text and/or subject, with an optional edit reason shown under '
			. 'the post; editing a topic\'s first post (or as a moderator) also renames the topic, which changes its URL. Sends '
			. 'nothing. Kunena\'s rules apply: your own posts within the edit time limit, any post as a moderator.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'              => ['type' => 'integer', 'description' => 'Post id.'],
				'message'         => ['type' => 'string', 'description' => 'New text (BBCode). Leave out to keep.'],
				'subject'         => ['type' => 'string', 'description' => 'New subject. Leave out to keep.'],
				'modified_reason' => ['type' => 'string', 'description' => 'Optional reason shown as "Last edit: … Reason: …".'],
				'icon_id'         => ['type' => 'integer', 'description' => 'New topic icon (first post).'],
			],
			'required'             => ['id'],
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

		$id   = $this->requirePositiveInt($arguments, 'id');
		$body = $this->kuBody($arguments, 'message', false);

		if ($body === null && !isset($arguments['subject']) && !isset($arguments['icon_id'])) {
			throw new \InvalidArgumentException('Nothing to change: give message, subject or icon_id.');
		}

		$result = $this->kuRun($actor, function () use ($arguments, $id, $body): array {
			$message = KunenaMessageHelper::get($id, true);

			if (!$message->exists()) {
				return ['error' => 'No Kunena post with id ' . $id . '.'];
			}

			$denied = $message->tryAuthorise('edit', null, false);

			if ($denied) {
				return ['error' => 'Kunena refuses this edit for this account: ' . $denied->getMessage()];
			}

			$topic    = $message->getTopic();
			$me       = $this->kuMe();
			$warnings = [];
			$fields   = [
				'name'            => $message->name,
				'email'           => $message->email,
				'subject'         => isset($arguments['subject']) ? $this->kuSubject((string) $arguments['subject']) : $message->subject,
				'message'         => $body ?? $message->message,
				'modified_reason' => isset($arguments['modified_reason']) ? trim((string) $arguments['modified_reason']) : '',
			];

			$message->edit($fields);

			// The same link and spam rules as a new post: an edit must not add what posting refuses.
			if ($body !== null || isset($arguments['subject'])) {
				$this->kuCheckPostText($topic, $message, $topic->getCategory());
			}

			if (isset($arguments['icon_id']) && $this->kuSetting('topicIcons', 0) && $topic->isAuthorised('edit')) {
				$topic->icon_id = (int) $arguments['icon_id'];
			}

			if (isset($arguments['subject']) && ((int) $topic->first_post_id === $id || ($this->kuSetting('allowChangeSubject', 0) && (int) $topic->first_post_userid === (int) $message->userid) || $me->isModerator())) {
				$topic->subject = $fields['subject'];

				if ($note = $this->kuUrlNote()) {
					$warnings[] = $note;
				}
			}

			$this->kuActivity()->onBeforeEdit($message);

			if ($message->save() !== true) {
				return ['error' => 'Kunena refused to save the edit. Nothing was changed.'];
			}

			$isMine = (int) $me->userid === (int) $message->userid;
			$this->kuLog($isMine ? KunenaLog::TYPE_ACTION : KunenaLog::TYPE_MODERATION, KunenaLog::LOG_POST_EDIT, ['mesid' => $id, 'reason' => $fields['modified_reason']], $topic->getCategory(), $topic, !$isMine ? $message->getAuthor() : null);
			$this->kuActivity()->onAfterEdit($message);

			if ((int) $message->hold === 1) {
				$warnings[] = 'The category is moderated, so Kunena put the edited post back in the moderation queue. No notification was sent.';
			}

			if ($body !== null && ($h = $this->kuHtmlWarning($body))) {
				$warnings[] = $h;
			}

			$this->kuClearCache();

			return ['warnings' => $warnings];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$row = $this->db->setQuery(
			'SELECT m.*, t.message FROM ' . $this->db->quoteName('#__kunena_messages') . ' m LEFT JOIN ' . $this->db->quoteName('#__kunena_messages_text') . ' t ON t.mesid = m.id WHERE m.id = ' . $id
		)->loadAssoc();

		$checks = ['text_saved' => $body === null || (string) $row['message'] === $body, 'marked_edited' => (int) $row['modified_by'] === (int) $actor->id];
		$ok     = !\in_array(false, $checks, true);

		return ToolResult::json(['ok' => $ok, 'message' => $this->kuStripContact($this->kuFormatMessageRow($row, true), $actor, (int) $row['userid']), 'checks' => $checks, 'warnings' => $result['warnings']], !$ok);
	}
}
