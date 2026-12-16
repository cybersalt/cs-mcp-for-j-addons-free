<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Users;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** Phoca Gallery's Users list (phocagalleryusers): members with a gallery profile (avatar, owned categories). */
final class ListUsersTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'list_phocagallery_users'; }

	public function getDescription(): string
	{
		return 'List the members Phoca Gallery knows (its Users screen): avatar (file, on disk, approved or waiting), published, '
			. 'how many categories each owns and how many images are in them. Filter by approval, state or a name search.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'approved'  => ['type' => 'boolean', 'description' => 'false = avatars waiting for approval.'],
				'published' => ['type' => 'boolean'],
				'search'    => ['type' => 'string', 'description' => 'Part of the name or username.'],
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

		foreach (['approved', 'published'] as $flag) {
			if (\array_key_exists($flag, $arguments)) {
				$where[] = 'a.' . $flag . ' = ' . (int) (bool) $arguments[$flag];
			}
		}

		$search = trim((string) ($arguments['search'] ?? ''));

		if ($search !== '') {
			$like    = $db->quote('%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%');
			$where[] = '(u.name LIKE ' . $like . ' OR u.username LIKE ' . $like . ')';
		}

		$sql  = ' FROM ' . $db->quoteName('#__phocagallery_user') . ' a LEFT JOIN ' . $db->quoteName('#__users') . ' u ON u.id = a.userid' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
		$rows = $db->setQuery(
			'SELECT a.*, u.name, u.username,'
			. ' (SELECT COUNT(*) FROM ' . $db->quoteName('#__phocagallery_categories') . ' c WHERE c.owner_id = a.userid AND a.userid > 0) AS categories,'
			. ' (SELECT COUNT(*) FROM ' . $db->quoteName('#__phocagallery') . ' i JOIN ' . $db->quoteName('#__phocagallery_categories') . ' c2 ON c2.id = i.catid WHERE c2.owner_id = a.userid AND a.userid > 0) AS images'
			. $sql . ' ORDER BY a.ordering, a.id',
			$this->pgOffset($arguments),
			$this->pgLimit($arguments)
		)->loadAssocList() ?: [];

		return ToolResult::json([
			'total' => (int) $db->setQuery('SELECT COUNT(*)' . $sql)->loadResult(),
			'users' => array_map(fn (array $r): array => [
				'id'         => (int) $r['id'],
				'user_id'    => (int) $r['userid'],
				'name'       => (string) $r['name'],
				'username'   => (string) $r['username'],
				'avatar'     => (string) $r['avatar'] !== '' ? ['file' => 'images/phocagallery/avatars/' . $r['avatar'], 'exists' => is_file($this->pgImagesRoot() . '/avatars/' . basename((string) $r['avatar']))] : null,
				'published'  => (int) $r['published'],
				'approved'   => (int) $r['approved'],
				'categories' => (int) $r['categories'],
				'images'     => (int) $r['images'],
			], $rows),
		]);
	}
}
