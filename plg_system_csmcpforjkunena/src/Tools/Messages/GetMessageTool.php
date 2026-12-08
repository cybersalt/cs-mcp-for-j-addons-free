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

final class GetMessageTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'get_kunena_message'; }

	public function getDescription(): string
	{
		return 'Read one Kunena post in full: BBCode text, author, IP, times, edit history fields, state, its topic, attachments, '
			. 'thank-yous, and its private part (visible to the author and moderators). Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['id' => ['type' => 'integer', 'description' => 'Post (message) id.']],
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
		$row = $db->setQuery(
			'SELECT m.*, t.message FROM ' . $db->quoteName('#__kunena_messages') . ' m LEFT JOIN ' . $db->quoteName('#__kunena_messages_text') . ' t ON t.mesid = m.id WHERE m.id = ' . $id
		)->loadAssoc();

		if (!$row) {
			return ToolResult::json(['ok' => false, 'error' => 'No Kunena post with id ' . $id . '.'], true);
		}

		$topic   = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__kunena_topics') . ' WHERE id = ' . (int) $row['thread'])->loadAssoc();
		$thanks  = $db->setQuery('SELECT userid, time FROM ' . $db->quoteName('#__kunena_thankyou') . ' WHERE postid = ' . $id)->loadAssocList() ?: [];
		$attach  = $db->setQuery('SELECT id, filename_real, filetype, size, inline, protected FROM ' . $db->quoteName('#__kunena_attachments') . ' WHERE mesid = ' . $id)->loadAssocList() ?: [];
		$private = [];

		if ($this->kuTableExists('kunena_private_post_map')) {
			$private = $db->setQuery(
				'SELECT p.id, p.author_id, p.created_at, p.body FROM ' . $db->quoteName('#__kunena_private') . ' p INNER JOIN '
				. $db->quoteName('#__kunena_private_post_map') . ' pm ON pm.private_id = p.id WHERE pm.message_id = ' . $id
			)->loadAssocList() ?: [];
		}

		// Private parts: the same gate as list_kunena_private_messages (core.admin on com_kunena), or your own.
		if (!$actor->authorise('core.admin', 'com_kunena')) {
			$private = array_values(array_filter($private, static fn (array $p): bool => (int) $p['author_id'] === (int) $actor->id));
		}

		$message = $this->kuStripContact($this->kuFormatMessageRow($row, true), $actor, (int) $row['userid']);

		return ToolResult::json([
			'ok'          => true,
			'message'     => $message,
			'is_first_post' => $topic && (int) $topic['first_post_id'] === $id,
			'topic'       => $topic ? $this->kuFormatTopicRow($topic, $this->kuDiscussMap()) : null,
			'thank_yous'  => array_map(static fn (array $t): array => ['user_id' => (int) $t['userid'], 'time' => (string) $t['time']], $thanks),
			'attachments' => array_map(static fn (array $a): array => ['id' => (int) $a['id'], 'name' => (string) $a['filename_real'], 'type' => (string) $a['filetype'], 'size' => (int) $a['size'], 'inline' => (bool) $a['inline'], 'protected' => (int) $a['protected']], $attach),
			'private'     => array_map(static fn (array $p): array => ['id' => (int) $p['id'], 'author_id' => (int) $p['author_id'], 'created' => (string) $p['created_at'], 'body' => (string) $p['body']], $private),
		]);
	}
}
