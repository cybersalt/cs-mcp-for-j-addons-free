<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Remove product images / files with HikaShop's class.file deleteEntries(). */
final class DeleteProductFilesTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'delete_hikashop_product_files'; }

	public function getDescription(): string
	{
		return 'Remove images or downloadable files from HikaShop products (HikaShop\'s own deleteEntries(): the file on disk and its '
			. 'thumbnails go too, unless another record still uses the same file or the store keeps images on delete). There is no undo.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['file_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'At most 50.']],
			'required'   => ['file_ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$ids  = $this->hkIds($arguments, 'file_ids', 50);
			$rows = $this->db->setQuery("SELECT * FROM #__hikashop_file WHERE file_id IN (" . implode(',', $ids) . ") AND file_type IN ('product','file')")->loadObjectList() ?: [];

			if ($rows === []) {
				return ['ok' => false, 'error' => 'None of those ids are product images or files. Nothing was deleted.'];
			}

			$fileClass = $this->hkClass('file');
			$done      = [];

			foreach (['product', 'file'] as $type) {
				$group = array_values(array_filter($rows, static fn ($r) => $r->file_type === $type));

				if ($group !== []) {
					$fileClass->deleteEntries($group, $type);
					$done = array_merge($done, array_map(static fn ($r) => (int) $r->file_id, $group));
				}
			}

			$left = array_map('intval', $this->db->setQuery('SELECT file_id FROM #__hikashop_file WHERE file_id IN (' . implode(',', $done) . ')')->loadColumn() ?: []);

			return ['ok' => $left === [], 'deleted' => array_values(array_diff($done, $left)), 'not_deleted' => $left, 'not_product_files' => array_values(array_diff($ids, $done))];
		});
	}
}
