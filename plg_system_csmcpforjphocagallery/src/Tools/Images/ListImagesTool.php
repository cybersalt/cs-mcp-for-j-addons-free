<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

final class ListImagesTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	private const ORDER = ['ordering' => 'a.catid, a.ordering', 'title' => 'a.title', 'date' => 'a.date', 'hits' => 'a.hits', 'id' => 'a.id'];

	public function getName(): string { return 'list_phocagallery_images'; }

	public function getDescription(): string
	{
		return 'List Phoca Gallery images with category, file, state, approval, hits and whether the original and thumbnails '
			. 'are on disk; filter by category (with or without subcategories), state, approval, tag, language, owner, a title or '
			. 'file name search, or only images with a missing file or thumbnails.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'category_id'   => ['type' => 'integer'],
				'subcategories' => ['type' => 'boolean', 'description' => 'With category_id: include images of its subcategories.'],
				'published'     => ['type' => 'boolean'],
				'approved'      => ['type' => 'boolean'],
				'tag_id'        => ['type' => 'integer'],
				'language'      => ['type' => 'string'],
				'owner_id'      => ['type' => 'integer', 'description' => 'Images a user uploaded in the front end.'],
				'external'      => ['type' => 'boolean', 'description' => 'true = only imported images hosted elsewhere; false = only uploaded ones.'],
				'search'        => ['type' => 'string', 'description' => 'Part of the title, alias or file name, or "id:12".'],
				'problems'      => ['type' => 'string', 'enum' => ['missing_original', 'missing_thumbnails'], 'description' => 'Only images with that problem (checks the disk; up to 2000 scanned).'],
				'order'         => ['type' => 'string', 'enum' => array_keys(self::ORDER)],
				'direction'     => ['type' => 'string', 'enum' => ['asc', 'desc']],
				'limit'         => ['type' => 'integer', 'description' => 'Default 50, max 500.'],
				'offset'        => ['type' => 'integer'],
			],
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

		$db    = $this->db;
		$where = [];

		if (\array_key_exists('category_id', $arguments)) {
			$cats = [(int) $arguments['category_id']];

			if (!empty($arguments['subcategories'])) {
				$frontier = $cats;

				for ($depth = 0; $frontier && $depth < 50; $depth++) {
					$frontier = array_map('intval', $db->setQuery(
						'SELECT id FROM ' . $db->quoteName('#__phocagallery_categories') . ' WHERE parent_id IN (' . implode(',', $frontier) . ')'
					)->loadColumn() ?: []);
					$frontier = array_values(array_diff($frontier, $cats));
					$cats     = array_merge($cats, $frontier);
				}
			}

			$where[] = 'a.catid IN (' . implode(',', $cats) . ')';
		}

		foreach (['published', 'approved'] as $flag) {
			if (\array_key_exists($flag, $arguments)) {
				$where[] = 'a.' . $flag . ' = ' . (int) (bool) $arguments[$flag];
			}
		}

		if (\array_key_exists('tag_id', $arguments)) {
			$where[] = 'a.id IN (SELECT imgid FROM ' . $db->quoteName('#__phocagallery_tags_ref') . ' WHERE tagid = ' . (int) $arguments['tag_id'] . ')';
		}

		if (!empty($arguments['language'])) {
			$where[] = 'a.language = ' . $db->quote((string) $arguments['language']);
		}

		if (\array_key_exists('owner_id', $arguments)) {
			$where[] = 'a.userid = ' . (int) $arguments['owner_id'];
		}

		if (\array_key_exists('external', $arguments)) {
			$where[] = $arguments['external'] ? "(a.extid <> '' AND a.extid <> '0')" : "(a.extid = '' OR a.extid = '0')";
		}

		$search = trim((string) ($arguments['search'] ?? ''));

		if ($search !== '') {
			if (preg_match('/^id:(\d+)$/i', $search, $m)) {
				$where[] = 'a.id = ' . (int) $m[1];
			} else {
				$like    = $db->quote('%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%');
				$where[] = '(a.title LIKE ' . $like . ' OR a.alias LIKE ' . $like . ' OR a.filename LIKE ' . $like . ')';
			}
		}

		$order = self::ORDER[(string) ($arguments['order'] ?? 'ordering')] ?? self::ORDER['ordering'];
		$dir   = strtolower((string) ($arguments['direction'] ?? 'asc')) === 'desc' ? ' DESC' : ' ASC';
		$sql   = ' FROM ' . $db->quoteName('#__phocagallery') . ' a LEFT JOIN ' . $db->quoteName('#__phocagallery_categories')
			. ' c ON c.id = a.catid' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');

		$problem = (string) ($arguments['problems'] ?? '');

		if ($problem !== '') {
			$rows = $db->setQuery('SELECT a.*, c.title AS category_title' . $sql . ' ORDER BY ' . $order . $dir, 0, 2000)->loadAssocList() ?: [];
			$rows = array_values(array_filter($rows, function (array $r) use ($problem): bool {
				if ($this->pgIsExternal($r)) {
					return false;
				}

				$info = $this->pgFileInfo((string) $r['filename']);

				return $problem === 'missing_original'
					? !$info['original_exists']
					: $info['original_exists'] && (!$info['thumbnails']['small']['exists'] || !$info['thumbnails']['medium']['exists'] || !$info['thumbnails']['large']['exists']);
			}));
			$total = \count($rows);
			$rows  = \array_slice($rows, $this->pgOffset($arguments), $this->pgLimit($arguments));
		} else {
			$total = (int) $db->setQuery('SELECT COUNT(*)' . $sql)->loadResult();
			$rows  = $db->setQuery('SELECT a.*, c.title AS category_title' . $sql . ' ORDER BY ' . $order . $dir . ', a.id', $this->pgOffset($arguments), $this->pgLimit($arguments))->loadAssocList() ?: [];
		}

		$items = [];

		foreach ($rows as $row) {
			$item                   = $this->pgFormatImage($row);
			$item['category_title'] = (string) ($row['category_title'] ?? '');

			if (!$this->pgIsExternal($row)) {
				$info                    = $this->pgFileInfo((string) $row['filename']);
				$item['original_exists'] = $info['original_exists'];
				$item['thumbnails_ok']   = $info['thumbnails']['small']['exists'] && $info['thumbnails']['medium']['exists'] && $info['thumbnails']['large']['exists'];
				$item['thumbnail']       = $info['thumbnails']['medium']['path'];
			} else {
				$item['thumbnail'] = (string) $row['extm'];
			}

			$items[] = $item;
		}

		return ToolResult::json(['total' => $total, 'images' => $items]);
	}
}
