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

/** The category list's Batch dialog, through the category model's own batch(). */
final class BatchCategoriesTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use CategorySupportTrait;

	public function getName(): string { return 'batch_phocagallery_categories'; }

	public function getDescription(): string
	{
		return 'Phoca Gallery\'s Batch for categories: move or copy them under another category (0 = top level; copies get '
			. 'a new title and no images), and/or set their access level, front-end view rights or language, in one call. '
			. 'Runs Phoca Gallery\'s own batch code.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'         => ['type' => 'array', 'items' => ['type' => 'integer']],
				'parent_id'   => ['type' => 'integer', 'description' => 'Move or copy under this category; 0 = top level.'],
				'mode'        => ['type' => 'string', 'enum' => ['move', 'copy'], 'description' => 'With parent_id. Default move.'],
				'access'      => ['type' => 'integer', 'description' => 'Joomla access level id.'],
				'view_rights' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'User ids, -1 all registered users, -2 nobody.'],
				'language'    => ['type' => 'string'],
			],
			'required'   => ['ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$mode = (string) ($arguments['mode'] ?? 'move');
		$this->pgRequire($actor, 'core.edit', ...(\array_key_exists('parent_id', $arguments) ? ['core.create'] : []));

		$ids = $this->pgIds($arguments);

		foreach ($ids as $id) {
			if (!$this->pgCategoryRow($id)) {
				throw new \InvalidArgumentException('No Phoca Gallery category with id ' . $id . '.');
			}
		}

		$commands = ['category_id' => '', 'move_copy' => $mode === 'copy' ? 'c' : 'm'];
		$did      = [];

		if (\array_key_exists('parent_id', $arguments)) {
			$parent = (int) $arguments['parent_id'];

			if ($parent > 0 && !$this->pgCategoryRow($parent)) {
				throw new \InvalidArgumentException('No Phoca Gallery category with id ' . $parent . ' (parent_id).');
			}

			if ($mode === 'move') {
				foreach ($ids as $id) {
					if ($this->pgIsDescendant($parent, $id)) {
						throw new \InvalidArgumentException('Category ' . $id . ' cannot be moved under itself or one of its own subcategories.');
					}
				}
			}

			$commands['category_id'] = (string) $parent;
			$did[]                   = $mode . ' under ' . $parent;
		}

		if (\array_key_exists('access', $arguments)) {
			$commands['assetgroup_id'] = $this->pgAccessLevel((int) $arguments['access']);
			$did[]                     = 'access';
		}

		if (\array_key_exists('view_rights', $arguments)) {
			$rights = array_values(array_unique(array_map('intval', (array) $arguments['view_rights'])));

			foreach ($rights as $r) {
				if ($r < -2 || ($r > 0 && !$this->pgUsers([$r]))) {
					throw new \InvalidArgumentException('view_rights: ' . $r . ' is not a user id, -1 or -2.');
				}
			}

			$commands['accessuserid'] = $rights ?: [0];
			$did[]                    = 'view_rights';
		}

		if (\array_key_exists('language', $arguments)) {
			$commands['language_id'] = $this->pgLanguage((string) $arguments['language']);
			$did[]                   = 'language';
		}

		if (!$did) {
			throw new \InvalidArgumentException('Nothing to do: send parent_id, access, view_rights and/or language.');
		}

		$before = (int) $this->db->setQuery('SELECT MAX(id) FROM ' . $this->db->quoteName('#__phocagallery_categories'))->loadResult();

		$this->pgRun($actor, function () use ($commands, $ids): void {
			$model    = $this->pgModel('PhocaGalleryC');
			$contexts = [];

			foreach ($ids as $id) {
				$contexts[$id] = 'com_phocagallery';
			}

			if (!$model->batch($commands, $ids, $contexts)) {
				throw new \RuntimeException('Phoca Gallery\'s batch failed: ' . $this->pgModelError($model, 'unknown error') . '.');
			}
		}, ['option' => 'com_phocagallery']);

		$copies = $mode === 'copy' && \array_key_exists('parent_id', $arguments)
			? $this->db->setQuery('SELECT id, title, parent_id FROM ' . $this->db->quoteName('#__phocagallery_categories') . ' WHERE id > ' . $before . ' ORDER BY id')->loadAssocList() ?: []
			: [];

		$rows = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__phocagallery_categories') . ' WHERE id IN (' . implode(',', $ids) . ')')->loadAssocList() ?: [];

		return ToolResult::json([
			'ok'         => true,
			'done'       => $did,
			'categories' => array_map(fn (array $r): array => $this->pgFormatCategory($r), $rows),
			'copies'     => $copies,
		]);
	}
}
