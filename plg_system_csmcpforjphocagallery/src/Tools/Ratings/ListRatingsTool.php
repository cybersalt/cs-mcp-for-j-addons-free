<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Ratings;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** The "Category Rating" and "Image Rating" lists (phocagalleryra / phocagalleryraimg). */
final class ListRatingsTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'list_phocagallery_ratings'; }

	public function getDescription(): string
	{
		return 'List Phoca Gallery category ratings or image ratings (who voted, 1-5, when), newest first, filtered by item or '
			. 'user; with item_id also its count and average as Phoca Gallery shows them.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'kind'    => ['type' => 'string', 'enum' => ['category', 'image']],
				'item_id' => ['type' => 'integer'],
				'user_id' => ['type' => 'integer'],
				'limit'   => ['type' => 'integer'],
				'offset'  => ['type' => 'integer'],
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

		$image = ($arguments['kind'] ?? '') === 'image';

		if (!$image && ($arguments['kind'] ?? '') !== 'category') {
			throw new \InvalidArgumentException('kind must be "category" or "image".');
		}

		[$table, $col, $stats, $itemTable] = $image
			? ['phocagallery_img_votes', 'imgid', 'phocagallery_img_votes_statistics', 'phocagallery']
			: ['phocagallery_votes', 'catid', 'phocagallery_votes_statistics', 'phocagallery_categories'];

		$db    = $this->db;
		$where = [];

		if (\array_key_exists('item_id', $arguments)) {
			$where[] = 'a.' . $col . ' = ' . (int) $arguments['item_id'];
		}

		if (\array_key_exists('user_id', $arguments)) {
			$where[] = 'a.userid = ' . (int) $arguments['user_id'];
		}

		$sql = ' FROM ' . $db->quoteName('#__' . $table) . ' a'
			. ' LEFT JOIN ' . $db->quoteName('#__' . $itemTable) . ' i ON i.id = a.' . $col
			. ' LEFT JOIN ' . $db->quoteName('#__users') . ' u ON u.id = a.userid'
			. ($where ? ' WHERE ' . implode(' AND ', $where) : '');

		$rows = $db->setQuery(
			'SELECT a.id, a.' . $col . ' AS item_id, i.title AS item_title, a.userid, u.name AS user_name, a.rating, a.date, a.published' . $sql . ' ORDER BY a.date DESC, a.id DESC',
			$this->pgOffset($arguments),
			$this->pgLimit($arguments)
		)->loadAssocList() ?: [];

		$out = ['total' => (int) $db->setQuery('SELECT COUNT(*)' . $sql)->loadResult(), 'ratings' => array_map(static fn (array $r): array => [
			'id' => (int) $r['id'], 'item_id' => (int) $r['item_id'], 'item_title' => (string) $r['item_title'], 'user_id' => (int) $r['userid'],
			'user' => (string) $r['user_name'], 'rating' => (int) $r['rating'], 'date' => (string) $r['date'], 'published' => (int) $r['published'],
		], $rows)];

		if (\array_key_exists('item_id', $arguments)) {
			$out['statistics'] = $db->setQuery('SELECT count, average FROM ' . $db->quoteName('#__' . $stats) . ' WHERE ' . $col . ' = ' . (int) $arguments['item_id'])->loadAssoc() ?: ['count' => 0, 'average' => 0];
		}

		return ToolResult::json($out);
	}
}
