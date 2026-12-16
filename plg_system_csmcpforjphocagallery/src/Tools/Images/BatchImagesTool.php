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

/** The image list's Batch dialog, through the image model's own batch (its batchMove / batchCopy keep tags on copies). */
final class BatchImagesTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'batch_phocagallery_images'; }

	public function getDescription(): string
	{
		return 'Phoca Gallery\'s Batch for images: move or copy them to another category (copies keep their tags, get a new '
			. 'title and zero hits, and use the same file), and/or set their language. Runs Phoca Gallery\'s own batch code.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'         => ['type' => 'array', 'items' => ['type' => 'integer']],
				'category_id' => ['type' => 'integer'],
				'mode'        => ['type' => 'string', 'enum' => ['move', 'copy'], 'description' => 'With category_id. Default move.'],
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

		$this->pgRequire($actor, 'core.edit', ...(\array_key_exists('category_id', $arguments) ? ['core.create'] : []));

		$db   = $this->db;
		$ids  = $this->pgIds($arguments, 'ids', 500);
		$mode = (string) ($arguments['mode'] ?? 'move');

		$found   = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__phocagallery') . ' WHERE id IN (' . implode(',', $ids) . ')')->loadColumn() ?: []);
		$missing = array_values(array_diff($ids, $found));

		if ($missing) {
			throw new \InvalidArgumentException('No Phoca Gallery image with id ' . implode(', ', $missing) . '.');
		}

		$commands = ['category_id' => '', 'move_copy' => $mode === 'copy' ? 'c' : 'm'];
		$did      = [];

		if (\array_key_exists('category_id', $arguments)) {
			$cat = (int) $arguments['category_id'];

			if (!$this->pgCategoryRow($cat)) {
				throw new \InvalidArgumentException('No Phoca Gallery category with id ' . $cat . '.');
			}

			$commands['category_id'] = (string) $cat;
			$did[]                   = $mode . ' to category ' . $cat;
		}

		if (\array_key_exists('language', $arguments)) {
			$commands['language_id'] = $this->pgLanguage((string) $arguments['language']);
			$did[]                   = 'language';
		}

		if (!$did) {
			throw new \InvalidArgumentException('Nothing to do: send category_id and/or language.');
		}

		$before = (int) $db->setQuery('SELECT MAX(id) FROM ' . $db->quoteName('#__phocagallery'))->loadResult();

		$this->pgRun($actor, function () use ($commands, $ids): void {
			$model    = $this->pgModel('PhocaGalleryImg');
			$contexts = [];

			foreach ($ids as $id) {
				$contexts[$id] = 'com_phocagallery';
			}

			if (!$model->batch($commands, $ids, $contexts)) {
				throw new \RuntimeException('Phoca Gallery\'s batch failed: ' . $this->pgModelError($model, 'unknown error') . '.');
			}
		}, ['option' => 'com_phocagallery']);

		$copies = $mode === 'copy' && \array_key_exists('category_id', $arguments)
			? array_map(fn (array $r): array => $this->pgFormatImage($r), $db->setQuery('SELECT * FROM ' . $db->quoteName('#__phocagallery') . ' WHERE id > ' . $before . ' ORDER BY id')->loadAssocList() ?: [])
			: [];

		$rows = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__phocagallery') . ' WHERE id IN (' . implode(',', $ids) . ')')->loadAssocList() ?: [];

		return ToolResult::json([
			'ok'     => true,
			'done'   => $did,
			'images' => array_map(fn (array $r): array => $this->pgFormatImage($r), $rows),
			'copies' => $copies,
		]);
	}
}
