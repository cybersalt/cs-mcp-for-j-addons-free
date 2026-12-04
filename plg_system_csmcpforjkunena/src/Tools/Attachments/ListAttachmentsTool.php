<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Attachments;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

final class ListAttachmentsTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'list_kunena_attachments'; }

	public function getDescription(): string
	{
		return 'List Kunena attachments (Kunena\'s admin Attachments list): file name, type, size, uploader, the post and topic it '
			. 'belongs to, inline/protected flags, and whether the file is on disk. Orphans (no post) with orphans_only. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'message_id'   => ['type' => 'integer'],
				'topic_id'     => ['type' => 'integer'],
				'user_id'      => ['type' => 'integer'],
				'orphans_only' => ['type' => 'boolean', 'description' => 'Only attachments not attached to any post.'],
				'limit'        => ['type' => 'integer', 'description' => 'Default 50, max 200.'],
				'offset'       => ['type' => 'integer'],
			],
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

		$db    = $this->db;
		$where = [];

		if (!empty($arguments['message_id'])) {
			$where[] = 'a.mesid = ' . (int) $arguments['message_id'];
		}

		if (!empty($arguments['topic_id'])) {
			$where[] = 'm.thread = ' . (int) $arguments['topic_id'];
		}

		if (!empty($arguments['user_id'])) {
			$where[] = 'a.userid = ' . (int) $arguments['user_id'];
		}

		if (!empty($arguments['orphans_only'])) {
			$where[] = 'm.id IS NULL';
		}

		$from  = ' FROM ' . $db->quoteName('#__kunena_attachments') . ' a LEFT JOIN ' . $db->quoteName('#__kunena_messages') . ' m ON m.id = a.mesid' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
		$total = (int) $db->setQuery('SELECT COUNT(*)' . $from)->loadResult();
		$rows  = $db->setQuery('SELECT a.*, m.thread' . $from . ' ORDER BY a.id DESC', $this->kuOffset($arguments), $this->kuLimit($arguments))->loadAssocList() ?: [];

		return ToolResult::json([
			'total'       => $total,
			'count'       => \count($rows),
			'attachments' => array_map(static fn (array $a): array => [
				'id' => (int) $a['id'], 'name' => (string) $a['filename_real'], 'stored_as' => (string) $a['folder'] . '/' . (string) $a['filename'],
				'type' => (string) $a['filetype'], 'size' => (int) $a['size'], 'user_id' => (int) $a['userid'],
				'message_id' => (int) $a['mesid'], 'topic_id' => $a['thread'] !== null ? (int) $a['thread'] : null,
				'inline' => (bool) $a['inline'], 'protected' => (int) $a['protected'], 'caption' => (string) $a['caption'],
				'file_exists' => is_file(JPATH_ROOT . '/' . $a['folder'] . '/' . $a['filename']),
			], $rows),
		]);
	}
}
