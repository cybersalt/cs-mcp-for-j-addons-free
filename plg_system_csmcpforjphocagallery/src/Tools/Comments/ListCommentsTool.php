<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Comments;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

final class ListCommentsTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use CommentSupportTrait;

	public function getName(): string { return 'list_phocagallery_comments'; }

	public function getDescription(): string
	{
		return 'List Phoca Gallery comments, newest first: category comments or image comments, with the item and author; '
			. 'filter by item, author, published state or a text search.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'kind'      => $this->pgCommentKindSchema(),
				'item_id'   => ['type' => 'integer', 'description' => 'The category or image.'],
				'user_id'   => ['type' => 'integer'],
				'published' => ['type' => 'boolean'],
				'search'    => ['type' => 'string'],
				'limit'     => ['type' => 'integer'],
				'offset'    => ['type' => 'integer'],
			],
			'required'   => ['kind'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor);

		[$kind, $table, $itemCol, , , $itemTable] = $this->pgCommentKind($arguments);

		$db    = $this->db;
		$where = [];

		if (\array_key_exists('item_id', $arguments)) {
			$where[] = 'a.' . $itemCol . ' = ' . (int) $arguments['item_id'];
		}

		if (\array_key_exists('user_id', $arguments)) {
			$where[] = 'a.userid = ' . (int) $arguments['user_id'];
		}

		if (\array_key_exists('published', $arguments)) {
			$where[] = 'a.published = ' . (int) (bool) $arguments['published'];
		}

		$search = trim((string) ($arguments['search'] ?? ''));

		if ($search !== '') {
			$like    = $db->quote('%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%');
			$where[] = '(a.title LIKE ' . $like . ' OR a.comment LIKE ' . $like . ')';
		}

		$sql = ' FROM ' . $db->quoteName('#__' . $table) . ' a'
			. ' LEFT JOIN ' . $db->quoteName('#__' . $itemTable) . ' i ON i.id = a.' . $itemCol
			. ' LEFT JOIN ' . $db->quoteName('#__users') . ' u ON u.id = a.userid'
			. ($where ? ' WHERE ' . implode(' AND ', $where) : '');

		$rows = $db->setQuery(
			'SELECT a.*, i.title AS item_title, u.name AS user_name' . $sql . ' ORDER BY a.date DESC, a.id DESC',
			$this->pgOffset($arguments),
			$this->pgLimit($arguments)
		)->loadAssocList() ?: [];

		return ToolResult::json([
			'total'    => (int) $db->setQuery('SELECT COUNT(*)' . $sql)->loadResult(),
			'comments' => array_map(fn (array $r): array => $this->pgFormatComment($r, $kind, $itemCol), $rows),
		]);
	}
}
