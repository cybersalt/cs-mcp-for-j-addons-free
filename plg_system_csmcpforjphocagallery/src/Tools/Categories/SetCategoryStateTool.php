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

/** The category list's Publish / Unpublish / Approve / Disapprove buttons, through the category model's publish() and approve(). */
final class SetCategoryStateTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'set_phocagallery_category_state'; }

	public function getDescription(): string
	{
		return 'Publish / unpublish and approve / disapprove Phoca Gallery categories, as the category list\'s buttons do '
			. '(Phoca Gallery\'s own publish and approve). A category that is unpublished or not approved does not show on the site.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'       => ['type' => 'array', 'items' => ['type' => 'integer']],
				'published' => ['type' => 'boolean'],
				'approved'  => ['type' => 'boolean'],
			],
			'required'   => ['ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor, 'core.edit.state');

		$ids = $this->pgIds($arguments);

		if (!\array_key_exists('published', $arguments) && !\array_key_exists('approved', $arguments)) {
			throw new \InvalidArgumentException('Send published and/or approved.');
		}

		$found   = $this->db->setQuery('SELECT id FROM ' . $this->db->quoteName('#__phocagallery_categories') . ' WHERE id IN (' . implode(',', $ids) . ')')->loadColumn() ?: [];
		$missing = array_values(array_diff($ids, array_map('intval', $found)));

		if ($missing) {
			throw new \InvalidArgumentException('No Phoca Gallery category with id ' . implode(', ', $missing) . '.');
		}

		$this->pgRun($actor, function () use ($ids, $arguments): void {
			$model = $this->pgModel('PhocaGalleryC');

			if (\array_key_exists('published', $arguments)) {
				$pks = $ids;

				if (!$model->publish($pks, (int) (bool) $arguments['published'])) {
					throw new \RuntimeException('Phoca Gallery did not change the published state: ' . $this->pgModelError($model, 'unknown error') . '.');
				}
			}

			if (\array_key_exists('approved', $arguments)) {
				$pks = $ids;

				if (!$model->approve($pks, (int) (bool) $arguments['approved'])) {
					throw new \RuntimeException('Phoca Gallery did not change the approval: ' . $this->pgModelError($model, 'unknown error') . '.');
				}
			}
		});

		$rows = $this->db->setQuery(
			'SELECT id, title, published, approved, checked_out FROM ' . $this->db->quoteName('#__phocagallery_categories') . ' WHERE id IN (' . implode(',', $ids) . ')'
		)->loadAssocList() ?: [];

		$notChanged = [];

		foreach ($rows as $row) {
			if ((\array_key_exists('published', $arguments) && (int) $row['published'] !== (int) (bool) $arguments['published'])
				|| (\array_key_exists('approved', $arguments) && (int) $row['approved'] !== (int) (bool) $arguments['approved'])) {
				$notChanged[] = ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'checked_out' => (int) $row['checked_out']];
			}
		}

		return ToolResult::json([
			'ok'          => $notChanged === [],
			'categories'  => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'published' => (int) $r['published'], 'approved' => (int) $r['approved']], $rows),
			'not_changed' => $notChanged,
			'note'        => $notChanged ? 'Phoca Gallery skips rows checked out by someone else; check them in first.' : null,
		], $notChanged !== []);
	}
}
