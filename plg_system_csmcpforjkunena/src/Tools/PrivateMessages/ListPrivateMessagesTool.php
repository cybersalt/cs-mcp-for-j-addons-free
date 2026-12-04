<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\PrivateMessages;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/**
 * Kunena 7's "private messages" are private parts of forum posts
 * (#__kunena_private, mapped to posts and to the users who may see them):
 * written with the private_text argument of create_kunena_topic /
 * create_kunena_reply. Kunena has no inbox of its own; person-to-person
 * messaging goes through an integration (Community Builder, UddeIM...).
 */
final class ListPrivateMessagesTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'list_kunena_private_messages'; }

	public function getDescription(): string
	{
		return 'List Kunena 7\'s private message parts (text attached to a forum post, visible only to its author, the people '
			. 'mapped to it and moderators): author, created, the posts and users it belongs to, and the text. Filter by user or '
			. 'post. Kunena has no separate inbox; new ones are written with private_text on create_kunena_topic / '
			. 'create_kunena_reply. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['user_id' => ['type' => 'integer', 'description' => 'Author or recipient.'], 'message_id' => ['type' => 'integer'], 'limit' => ['type' => 'integer']],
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

		$this->kuRequireManage($actor, 'core.admin');

		if (!$this->kuTableExists('kunena_private')) {
			return ToolResult::json(['count' => 0, 'items' => [], 'note' => 'This Kunena has no private-message tables.']);
		}

		$db    = $this->db;
		$where = [];

		if (!empty($arguments['user_id'])) {
			$u       = (int) $arguments['user_id'];
			$where[] = '(p.author_id = ' . $u . ' OR p.id IN (SELECT private_id FROM ' . $db->quoteName('#__kunena_private_user_map') . ' WHERE user_id = ' . $u . '))';
		}

		if (!empty($arguments['message_id'])) {
			$where[] = 'p.id IN (SELECT private_id FROM ' . $db->quoteName('#__kunena_private_post_map') . ' WHERE message_id = ' . (int) $arguments['message_id'] . ')';
		}

		$rows = $db->setQuery(
			'SELECT p.* FROM ' . $db->quoteName('#__kunena_private') . ' p' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY p.id DESC',
			0,
			max(1, min(200, (int) ($arguments['limit'] ?? 50)))
		)->loadAssocList() ?: [];

		$items = [];

		foreach ($rows as $r) {
			$id      = (int) $r['id'];
			$items[] = [
				'id'        => $id,
				'author_id' => (int) $r['author_id'],
				'created'   => (string) $r['created_at'],
				'subject'   => (string) $r['subject'],
				'body'      => (string) $r['body'],
				'posts'     => array_map('intval', $db->setQuery('SELECT message_id FROM ' . $db->quoteName('#__kunena_private_post_map') . ' WHERE private_id = ' . $id)->loadColumn() ?: []),
				'users'     => array_map('intval', $db->setQuery('SELECT user_id FROM ' . $db->quoteName('#__kunena_private_user_map') . ' WHERE private_id = ' . $id)->loadColumn() ?: []),
			];
		}

		return ToolResult::json(['count' => \count($items), 'items' => $items]);
	}
}
