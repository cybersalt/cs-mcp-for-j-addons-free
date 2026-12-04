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
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;

/**
 * Kunena's "Delete permanently" for a post (TopicController::permdelete()
 * with a mesid): the topic's permdelete permission, then KunenaMessage::delete()
 * (the post, its text, attachments with their files, thank-yous; the topic and
 * counters updated). The first post of an article's Discuss topic is refused.
 */
final class DeleteMessagesTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'delete_kunena_messages'; }

	public function getDescription(): string
	{
		return 'Permanently delete Kunena posts (Kunena\'s own "Delete permanently"): the post, its text, its attachment files and '
			. 'thank-yous; the topic\'s first/last post and counters are updated, and a topic left with no posts goes too. Refused '
			. 'for the first post of an article\'s Kunena Discuss topic. dry_run lists what would go. Not reversible.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Post ids (max 100).'],
				'dry_run' => ['type' => 'boolean'],
			],
			'required'             => ['ids'],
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

		$this->kuRequireUser($actor);

		$ids  = $this->kuIds($arguments, 'post', 100);
		$db   = $this->db;
		$rows = $db->setQuery(
			'SELECT m.id, m.thread, m.subject, m.userid, m.name, m.hold, (SELECT COUNT(*) FROM ' . $db->quoteName('#__kunena_attachments') . ' a WHERE a.mesid = m.id) AS attachments'
			. ' FROM ' . $db->quoteName('#__kunena_messages') . ' m WHERE m.id IN (' . implode(',', $ids) . ')'
		)->loadAssocList('id') ?: [];

		$discuss = $this->kuDiscussMap();

		foreach ($rows as $row) {
			$isFirst = (int) $db->setQuery('SELECT first_post_id FROM ' . $db->quoteName('#__kunena_topics') . ' WHERE id = ' . (int) $row['thread'])->loadResult() === (int) $row['id'];

			if ($isFirst && isset($discuss[(int) $row['thread']])) {
				throw new \RuntimeException('Post ' . (int) $row['id'] . ' is the first post of topic ' . (int) $row['thread'] . ', an article\'s Kunena Discuss topic. Nothing was deleted.');
			}
		}

		$plan = array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'topic_id' => (int) $r['thread'], 'subject' => (string) $r['subject'], 'author' => (string) $r['name'], 'attachments' => (int) $r['attachments']], array_values($rows));

		if (!empty($arguments['dry_run'])) {
			return ToolResult::json(['ok' => true, 'dry_run' => true, 'would_delete' => $plan, 'not_found' => array_values(array_diff($ids, array_map('intval', array_keys($rows))))]);
		}

		$results = $this->kuRun($actor, function () use ($rows): array {
			$out = [];

			foreach ($rows as $id => $row) {
				$message = KunenaMessageHelper::get((int) $id, true);
				$topic   = KunenaTopicHelper::get((int) $message->thread, true);
				$denied  = $topic->tryAuthorise('permdelete', null, false);

				if ($denied) {
					$out[] = ['id' => (int) $id, 'ok' => false, 'error' => 'Kunena refuses permanent deletion for this account: ' . $denied->getMessage()];
					continue;
				}

				if ((int) $topic->attachments > 0 && (int) $row['attachments'] > 0) {
					$topic->attachments = max(0, (int) $topic->attachments - (int) $row['attachments']);
					$topic->save(false);
				}

				$message->delete();
				$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_POST_DESTROY, ['mesid' => (int) $id], $topic->getCategory(), $topic);
				$out[] = ['id' => (int) $id, 'ok' => true];
			}

			$this->kuClearCache();

			return $out;
		});

		foreach ($results as &$r) {
			if ($r['ok']) {
				$r['ok'] = $this->kuCount('kunena_messages', 'id = ' . $r['id']) === 0;
			}
		}

		unset($r);

		$failed = array_filter($results, static fn (array $r): bool => !$r['ok']);

		return ToolResult::json(['ok' => $failed === [], 'deleted' => $plan, 'results' => $results], $failed !== [] && \count($failed) === \count($results));
	}
}
