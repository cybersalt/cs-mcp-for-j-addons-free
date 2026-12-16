<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

final class GetCategoryTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'get_phocagallery_category'; }

	public function getDescription(): string
	{
		return 'One Phoca Gallery category with every field of its form: description, access level, front-end view / upload / '
			. 'delete rights with user names, owner, upload folder, category image, geo, metadata, Imgur settings (the client id '
			. 'only as set / not set); plus its path, subcategories, image counts, rating statistics and comment count.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['id' => ['type' => 'integer']],
			'required'   => ['id'],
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

		$id  = $this->requirePositiveInt($arguments, 'id');
		$row = $this->pgCategoryRow($id);

		if (!$row) {
			throw new \InvalidArgumentException('No Phoca Gallery category with id ' . $id . '.');
		}

		$db  = $this->db;
		$out = $this->pgFormatCategory($row, true);

		// Path from the top.
		$path   = [];
		$parent = (int) $row['parent_id'];
		$guard  = 0;

		while ($parent > 0 && $guard++ < 50) {
			$p = $this->pgCategoryRow($parent);

			if (!$p) {
				break;
			}

			array_unshift($path, ['id' => (int) $p['id'], 'title' => (string) $p['title']]);
			$parent = (int) $p['parent_id'];
		}

		$out['path']          = $path;
		$out['owner']         = $this->pgUsers([(int) $row['owner_id']])[(int) $row['owner_id']] ?? null;
		$out['subcategories'] = array_map(
			static fn (array $s): array => ['id' => (int) $s['id'], 'title' => (string) $s['title'], 'published' => (int) $s['published']],
			$db->setQuery('SELECT id, title, published FROM ' . $db->quoteName('#__phocagallery_categories') . ' WHERE parent_id = ' . $id . ' ORDER BY ordering')->loadAssocList() ?: []
		);
		$out['images'] = [
			'total'       => $this->pgCount('phocagallery', 'catid = ' . $id),
			'published'   => $this->pgCount('phocagallery', 'catid = ' . $id . ' AND published = 1'),
			'unapproved'  => $this->pgCount('phocagallery', 'catid = ' . $id . ' AND approved = 0'),
		];
		$out['rating'] = $this->pgTableExists('phocagallery_votes_statistics')
			? ($db->setQuery('SELECT count, average FROM ' . $db->quoteName('#__phocagallery_votes_statistics') . ' WHERE catid = ' . $id)->loadAssoc() ?: ['count' => 0, 'average' => 0])
			: null;
		$out['comments'] = $this->pgTableExists('phocagallery_comments') ? $this->pgCount('phocagallery_comments', 'catid = ' . $id) : null;
		$out['access_level'] = (string) $db->setQuery('SELECT title FROM ' . $db->quoteName('#__viewlevels') . ' WHERE id = ' . (int) $row['access'])->loadResult();

		return ToolResult::json(['category' => $out]);
	}
}
