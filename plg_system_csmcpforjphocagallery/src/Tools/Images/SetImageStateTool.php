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

/** The image list's Publish / Unpublish / Approve / Disapprove buttons, through the image model's publish() and approve(). */
final class SetImageStateTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'set_phocagallery_image_state'; }

	public function getDescription(): string
	{
		return 'Publish / unpublish and approve / disapprove Phoca Gallery images (by ids, or every image in a category), as the '
			. 'image list\'s buttons do. An image that is unpublished or not approved does not show on the site.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'         => ['type' => 'array', 'items' => ['type' => 'integer']],
				'category_id' => ['type' => 'integer', 'description' => 'Instead of ids: every image in this category (up to 1000).'],
				'published'   => ['type' => 'boolean'],
				'approved'    => ['type' => 'boolean'],
			],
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

		$db = $this->db;

		if (!empty($arguments['category_id'])) {
			$ids = array_map('intval', $db->setQuery(
				'SELECT id FROM ' . $db->quoteName('#__phocagallery') . ' WHERE catid = ' . (int) $arguments['category_id'] . ' ORDER BY ordering', 0, 1000
			)->loadColumn() ?: []);

			if (!$ids) {
				throw new \InvalidArgumentException('Category ' . (int) $arguments['category_id'] . ' has no images.');
			}
		} else {
			$ids = $this->pgIds($arguments, 'ids', 1000);
		}

		if (!\array_key_exists('published', $arguments) && !\array_key_exists('approved', $arguments)) {
			throw new \InvalidArgumentException('Send published and/or approved.');
		}

		$found   = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__phocagallery') . ' WHERE id IN (' . implode(',', $ids) . ')')->loadColumn() ?: []);
		$missing = array_values(array_diff($ids, $found));

		if ($missing) {
			throw new \InvalidArgumentException('No Phoca Gallery image with id ' . implode(', ', $missing) . '.');
		}

		$this->pgRun($actor, function () use ($ids, $arguments): void {
			$model = $this->pgModel('PhocaGalleryImg');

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

		$rows       = $db->setQuery('SELECT id, title, published, approved, checked_out FROM ' . $db->quoteName('#__phocagallery') . ' WHERE id IN (' . implode(',', $ids) . ')')->loadAssocList() ?: [];
		$notChanged = [];

		foreach ($rows as $row) {
			if ((\array_key_exists('published', $arguments) && (int) $row['published'] !== (int) (bool) $arguments['published'])
				|| (\array_key_exists('approved', $arguments) && (int) $row['approved'] !== (int) (bool) $arguments['approved'])) {
				$notChanged[] = ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'checked_out' => (int) $row['checked_out']];
			}
		}

		return ToolResult::json([
			'ok'          => $notChanged === [],
			'changed'     => \count($rows) - \count($notChanged),
			'not_changed' => $notChanged,
			'note'        => $notChanged ? 'Phoca Gallery skips rows checked out by someone else; check them in first.' : null,
		], $notChanged !== []);
	}
}
