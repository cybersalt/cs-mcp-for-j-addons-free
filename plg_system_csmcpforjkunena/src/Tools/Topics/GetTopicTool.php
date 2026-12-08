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

final class GetTopicTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'get_kunena_topic'; }

	public function getDescription(): string
	{
		return 'Read one Kunena topic with its posts (full BBCode text, oldest first, any state), its poll with options and votes, '
			. 'ratings, subscribers and favourites counts, attachments, and the articles whose Kunena Discuss topic it is. '
			. 'A shadow (moved) topic says where it went. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'             => ['type' => 'integer', 'description' => 'Topic id.'],
				'posts_limit'    => ['type' => 'integer', 'description' => 'Most posts to return (default 100, max 500).'],
				'posts_offset'   => ['type' => 'integer'],
				'published_only' => ['type' => 'boolean', 'description' => 'Only published posts.'],
			],
			'required'             => ['id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor);

		$id  = $this->requirePositiveInt($arguments, 'id');
		$db  = $this->db;
		$row = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__kunena_topics') . ' WHERE id = ' . $id)->loadAssoc();

		if (!$row) {
			return ToolResult::json(['ok' => false, 'error' => 'No Kunena topic with id ' . $id . '.'], true);
		}

		$discuss = $this->kuDiscussMap();
		$topic   = $this->kuFormatTopicRow($row, $discuss);
		$topic['category_name'] = (string) $db->setQuery('SELECT name FROM ' . $db->quoteName('#__kunena_categories') . ' WHERE id = ' . (int) $row['category_id'])->loadResult();

		$limit  = max(1, min(500, (int) ($arguments['posts_limit'] ?? 100)));
		$offset = max(0, (int) ($arguments['posts_offset'] ?? 0));
		$posts  = $db->setQuery(
			'SELECT m.*, t.message FROM ' . $db->quoteName('#__kunena_messages') . ' m LEFT JOIN ' . $db->quoteName('#__kunena_messages_text') . ' t ON t.mesid = m.id'
			. ' WHERE m.thread = ' . $id . (!empty($arguments['published_only']) ? ' AND m.hold = 0' : '') . ' ORDER BY m.time, m.id',
			$offset,
			$limit
		)->loadAssocList() ?: [];

		$attach = $db->setQuery(
			'SELECT a.id, a.mesid, a.userid, a.filename_real, a.filetype, a.size, a.inline, a.protected FROM ' . $db->quoteName('#__kunena_attachments') . ' a'
			. ' INNER JOIN ' . $db->quoteName('#__kunena_messages') . ' m ON m.id = a.mesid WHERE m.thread = ' . $id
		)->loadAssocList() ?: [];

		$poll = null;

		if ((int) $row['poll_id'] > 0) {
			$p = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__kunena_polls') . ' WHERE id = ' . (int) $row['poll_id'])->loadAssoc();

			if ($p) {
				$poll = [
					'id'      => (int) $p['id'],
					'title'   => (string) $p['title'],
					'ends'    => $p['polltimetolive'] !== '1000-01-01 00:00:00' ? (string) $p['polltimetolive'] . ' UTC' : null,
					'options' => array_map(static fn (array $o): array => ['id' => (int) $o['id'], 'text' => (string) $o['text'], 'votes' => (int) $o['votes']], $db->setQuery(
						'SELECT id, text, votes FROM ' . $db->quoteName('#__kunena_polls_options') . ' WHERE pollid = ' . (int) $p['id'] . ' ORDER BY id'
					)->loadAssocList() ?: []),
					'voters'  => $this->kuCount('kunena_polls_users', 'pollid = ' . (int) $p['id']),
				];
			}
		}

		$rating = $db->setQuery('SELECT COUNT(*) AS votes, AVG(rate) AS average FROM ' . $db->quoteName('#__kunena_rate') . ' WHERE topic_id = ' . $id)->loadAssoc();

		return ToolResult::json([
			'ok'          => true,
			'topic'       => $topic,
			'posts_total' => $this->kuCount('kunena_messages', 'thread = ' . $id),
			'posts'       => array_map(fn (array $p): array => $this->kuStripContact($this->kuFormatMessageRow($p, true), $actor, (int) $p['userid']), $posts),
			'attachments' => array_map(static fn (array $a): array => [
				'id' => (int) $a['id'], 'message_id' => (int) $a['mesid'], 'user_id' => (int) $a['userid'], 'name' => (string) $a['filename_real'],
				'type' => (string) $a['filetype'], 'size' => (int) $a['size'], 'inline' => (bool) $a['inline'], 'protected' => (int) $a['protected'],
			], $attach),
			'poll'        => $poll,
			'rating'      => ['votes' => (int) ($rating['votes'] ?? 0), 'average' => $rating['average'] !== null ? round((float) $rating['average'], 2) : null],
			'subscribers' => $this->kuCount('kunena_user_topics', 'topic_id = ' . $id . ' AND subscribed > 0'),
			'favourites'  => $this->kuCount('kunena_user_topics', 'topic_id = ' . $id . ' AND favorite = 1'),
		]);
	}
}
