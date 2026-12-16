<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Tags;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** Phoca Gallery's own tags (#__phocagallery_tags, not Joomla's tags). */
final class ListTagsTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'list_phocagallery_tags'; }

	public function getDescription(): string
	{
		return 'List Phoca Gallery\'s own tags (separate from Joomla tags) with their link (a gallery category or an outside URL), '
			. 'state, language, order and how many images carry each.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'published' => ['type' => 'boolean'],
				'search'    => ['type' => 'string'],
				'limit'     => ['type' => 'integer'],
				'offset'    => ['type' => 'integer'],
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

		if (\array_key_exists('published', $arguments)) {
			$where[] = 't.published = ' . (int) (bool) $arguments['published'];
		}

		$search = trim((string) ($arguments['search'] ?? ''));

		if ($search !== '') {
			$like    = $db->quote('%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%');
			$where[] = '(t.title LIKE ' . $like . ' OR t.alias LIKE ' . $like . ')';
		}

		$sql  = ' FROM ' . $db->quoteName('#__phocagallery_tags') . ' t' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
		$rows = $db->setQuery(
			'SELECT t.*, (SELECT COUNT(*) FROM ' . $db->quoteName('#__phocagallery_tags_ref') . ' r WHERE r.tagid = t.id) AS images' . $sql . ' ORDER BY t.ordering, t.id',
			$this->pgOffset($arguments),
			$this->pgLimit($arguments, 100)
		)->loadAssocList() ?: [];

		return ToolResult::json([
			'total' => (int) $db->setQuery('SELECT COUNT(*)' . $sql)->loadResult(),
			'tags'  => array_map(static fn (array $r): array => [
				'id'          => (int) $r['id'],
				'title'       => (string) $r['title'],
				'alias'       => (string) $r['alias'],
				'link_category_id' => (int) $r['link_cat'],
				'link_url'    => (string) $r['link_ext'],
				'description' => (string) $r['description'],
				'published'   => (int) $r['published'],
				'ordering'    => (int) $r['ordering'],
				'language'    => (string) $r['language'],
				'images'      => (int) $r['images'],
			], $rows),
		]);
	}
}
