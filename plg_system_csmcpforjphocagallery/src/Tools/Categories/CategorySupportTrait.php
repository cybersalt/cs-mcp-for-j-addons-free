<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;

/**
 * Create and update share one path: the category form's fields, checked, then
 * Phoca Gallery's own category model save (owner rule, rights lists, plugin
 * events, the owner's user row), run inside pgRun().
 */
trait CategorySupportTrait
{
	/** Input schema properties shared by create and update. */
	protected function pgCategoryProperties(): array
	{
		$rights = ['type' => 'array', 'items' => ['type' => 'integer']];

		return [
			'title'          => ['type' => 'string'],
			'alias'          => ['type' => 'string', 'description' => 'Made from the title when empty.'],
			'parent_id'      => ['type' => 'integer', 'description' => '0 = top level.'],
			'description'    => ['type' => 'string', 'description' => 'HTML; your Joomla Text Filters apply, as in the category form.'],
			'published'      => ['type' => 'boolean'],
			'approved'       => ['type' => 'boolean'],
			'access'         => ['type' => 'integer', 'description' => 'Joomla access level id (1 Public, 2 Registered...).'],
			'view_rights'    => $rights + ['description' => 'Front-end viewing: user ids, or -1 all registered users, -2 nobody; [] = not set (the access level decides).'],
			'upload_rights'  => $rights + ['description' => 'Who may upload in the front end: user ids, -1 all registered users, -2 nobody; [] = nobody.'],
			'delete_rights'  => $rights + ['description' => 'Who may delete in the front end: user ids, -1 all registered users, -2 nobody; [] = nobody.'],
			'owner_id'       => ['type' => 'integer', 'description' => 'User who owns this category in the front-end user panel; 0 = none. A user can own only one top-level category, and a subcategory only under their own.'],
			'userfolder'     => ['type' => 'string', 'description' => 'Folder inside images/phocagallery where this category\'s front-end uploads and YouTube imports go. Created if missing.'],
			'image_id'       => ['type' => 'integer', 'description' => 'Phoca Gallery image shown as the category\'s image; 0 = automatic.'],
			'language'       => ['type' => 'string', 'description' => '"*" or a content language tag.'],
			'date'           => ['type' => 'string', 'description' => 'Y-m-d H:i:s'],
			'latitude'       => ['type' => 'string'],
			'longitude'      => ['type' => 'string'],
			'zoom'           => ['type' => 'integer'],
			'geotitle'       => ['type' => 'string'],
			'metakey'        => ['type' => 'string'],
			'metadesc'       => ['type' => 'string'],
			'robots'         => $this->pgRobotsSchema(),
			'author'         => ['type' => 'string'],
			'rights'         => ['type' => 'string', 'description' => 'Content rights (metadata).'],
			'imgur_client_id' => ['type' => 'string', 'description' => 'Imgur API client id for import_phocagallery_imgur_album. Never shown back.'],
			'imgur_album'    => ['type' => 'string', 'description' => 'Imgur album id to import into this category.'],
		];
	}

	/**
	 * @param  array      $args     the tool's arguments
	 * @param  array|null $existing the stored row (update) or null (create)
	 * @return array{id:int,changed:string[],warnings:string[]}
	 */
	protected function pgSaveCategory(User $actor, array $args, ?array $existing): array
	{
		$db       = $this->db;
		$warnings = [];
		$data     = $existing ?? [
			'id' => 0, 'parent_id' => 0, 'owner_id' => 0, 'image_id' => 0, 'title' => '', 'alias' => '', 'description' => '',
			'published' => 1, 'approved' => 1, 'access' => 1, 'accessuserid' => '0', 'uploaduserid' => '0', 'deleteuserid' => '0',
			'userfolder' => '', 'latitude' => '', 'longitude' => '', 'zoom' => 0, 'geotitle' => '', 'metakey' => '', 'metadesc' => '',
			'metadata' => '', 'language' => '*', 'imgurclient' => '', 'imguralbum' => '', 'hits' => 0,
		];
		$changed = [];

		$map = [
			'title' => 'title', 'alias' => 'alias', 'description' => 'description', 'geotitle' => 'geotitle',
			'latitude' => 'latitude', 'longitude' => 'longitude', 'metakey' => 'metakey', 'metadesc' => 'metadesc',
			'imgur_client_id' => 'imgurclient', 'imgur_album' => 'imguralbum', 'date' => 'date',
		];

		foreach ($map as $arg => $col) {
			if (\array_key_exists($arg, $args)) {
				$data[$col] = \in_array($col, ['title', 'geotitle', 'metakey', 'metadesc'], true) ? $this->pgPlain((string) $args[$arg]) : trim((string) $args[$arg]);
				$changed[]  = $arg;
			}
		}

		foreach (['latitude', 'longitude'] as $col) {
			if (\array_key_exists($col, $args) && $data[$col] !== '' && !preg_match('/^-?[0-9]{1,3}(\.[0-9]{1,15})?$/', $data[$col])) {
				throw new \InvalidArgumentException($col . ' must be a number in decimal degrees, like 49.2827.');
			}
		}

		if (\array_key_exists('title', $args) && ($data['title'] === '' || mb_strlen($data['title']) > 255)) {
			throw new \InvalidArgumentException('title must be 1 to 255 characters.');
		}

		if (\array_key_exists('date', $args) && $data['date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $data['date'])) {
			throw new \InvalidArgumentException('date must be Y-m-d H:i:s.');
		}

		foreach (['published', 'approved'] as $flag) {
			if (\array_key_exists($flag, $args)) {
				$data[$flag] = (int) (bool) $args[$flag];
				$changed[]   = $flag;
			}
		}

		if (\array_key_exists('zoom', $args)) {
			$data['zoom'] = max(0, min(25, (int) $args['zoom']));
			$changed[]    = 'zoom';
		}

		if (\array_key_exists('access', $args)) {
			$data['access'] = $this->pgAccessLevel((int) $args['access']);
			$changed[]      = 'access';
		}

		if (\array_key_exists('language', $args)) {
			$data['language'] = $this->pgLanguage((string) $args['language']);
			$changed[]        = 'language';
		}

		if (\array_key_exists('parent_id', $args)) {
			$parent = (int) $args['parent_id'];

			if ($parent !== 0) {
				if (!$this->pgCategoryRow($parent)) {
					throw new \InvalidArgumentException('No Phoca Gallery category with id ' . $parent . ' (parent_id).');
				}

				if ($existing && $this->pgIsDescendant($parent, (int) $existing['id'])) {
					throw new \InvalidArgumentException('A category cannot be moved under itself or one of its own subcategories.');
				}
			}

			$data['parent_id'] = $parent;
			$changed[]         = 'parent_id';
		}

		if (\array_key_exists('image_id', $args)) {
			$imageId = (int) $args['image_id'];

			if ($imageId > 0 && !$this->pgImageRow($imageId)) {
				throw new \InvalidArgumentException('No Phoca Gallery image with id ' . $imageId . ' (image_id).');
			}

			$data['image_id'] = $imageId;
			$changed[]        = 'image_id';
		}

		if (\array_key_exists('owner_id', $args)) {
			$owner = (int) $args['owner_id'];

			if ($owner > 0 && !$this->pgUsers([$owner])) {
				throw new \InvalidArgumentException('No Joomla user with id ' . $owner . ' (owner_id).');
			}

			$data['owner_id'] = $owner;
			$changed[]        = 'owner_id';
		}

		foreach (['view_rights' => 'accessuserid', 'upload_rights' => 'uploaduserid', 'delete_rights' => 'deleteuserid'] as $arg => $col) {
			if (\array_key_exists($arg, $args)) {
				$ids = array_values(array_unique(array_map('intval', (array) $args[$arg])));

				foreach ($ids as $id) {
					if ($id < -2) {
						throw new \InvalidArgumentException($arg . ': ' . $id . ' is not a valid value (user ids, -1 or -2).');
					}
				}

				$users = array_filter($ids, static fn (int $i): bool => $i > 0);
				$found = $this->pgUsers($users);

				foreach ($users as $u) {
					if (!isset($found[$u])) {
						throw new \InvalidArgumentException($arg . ': no Joomla user with id ' . $u . '.');
					}
				}

				$data[$col] = $ids;
				$changed[]  = $arg;
			} else {
				$data[$col] = $this->pgRightIds((string) $data[$col]) ?: [0];
			}
		}

		if (\array_key_exists('userfolder', $args)) {
			$newFolder          = $this->pgSafeRelPath((string) $args['userfolder']);
			$data['userfolder'] = $newFolder;
			$changed[]          = 'userfolder';
		}

		$metadata = new \Joomla\Registry\Registry((string) ($data['metadata'] ?? ''));

		foreach (['robots', 'author', 'rights'] as $key) {
			if (\array_key_exists($key, $args)) {
				$value = trim((string) $args[$key]);
				$metadata->set($key, $key === 'robots' ? $this->pgRobotsValue($value) : $this->pgPlain($value));
				$changed[] = $key;
			}
		}

		$data['metadata'] = $metadata->toArray();

		if (!$existing && trim((string) $data['title']) === '') {
			throw new \InvalidArgumentException('title is required.');
		}

		if ($existing && !$changed) {
			throw new \InvalidArgumentException('Nothing to change: send at least one field.');
		}

		$newFolder ??= '';

		$id = (int) $this->pgRun($actor, function () use ($data, $existing, $newFolder, &$warnings): int {
			$model = $this->pgModel('PhocaGalleryC');
			$data  = $this->pgFilterText($data, ['description']);

			// Checked out by someone else in the admin? The form would refuse.
			if ($existing && (int) $existing['checked_out'] > 0 && (int) $existing['checked_out'] !== (int) \Joomla\CMS\Factory::getUser()->id) {
				throw new \RuntimeException('Category ' . (int) $existing['id'] . ' is checked out by user ' . (int) $existing['checked_out'] . '. Check it in first (core\'s checkin_items).');
			}

			// Not before this point, so a change refused above leaves no folder behind.
			if ($newFolder !== '' && $this->pgMakeFolder($newFolder)) {
				$warnings[] = 'Created images/phocagallery/' . $newFolder . '.';
			}

			if (!$model->save($data)) {
				throw new \RuntimeException('Phoca Gallery did not save the category: ' . $this->pgModelError($model, 'unknown error') . '.');
			}

			return (int) $model->getState($model->getName() . '.id');
		});

		if ($id <= 0) {
			throw new \RuntimeException('Phoca Gallery reported the category saved but returned no id.');
		}

		return ['id' => $id, 'changed' => $changed, 'warnings' => $warnings];
	}

	/** Is $candidate equal to $ancestor or below it? */
	protected function pgIsDescendant(int $candidate, int $ancestor): bool
	{
		$seen = [];

		while ($candidate > 0 && !isset($seen[$candidate])) {
			if ($candidate === $ancestor) {
				return true;
			}

			$seen[$candidate] = true;
			$candidate        = (int) $this->db->setQuery(
				'SELECT parent_id FROM ' . $this->db->quoteName('#__phocagallery_categories') . ' WHERE id = ' . $candidate
			)->loadResult();
		}

		return false;
	}
}
