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

/** Change a product image's or file's title, description, order, free download or download limit. */
final class UpdateProductFileTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'update_hikashop_product_file'; }

	public function getDescription(): string
	{
		return 'Change a HikaShop product image or downloadable file (see get_hikashop_product → files): title, description, '
			. 'ordering (1 = the main image), free_download, download_limit, time_limit (seconds). The stored file itself is not changed.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'file_id'        => ['type' => 'integer'],
				'title'          => ['type' => 'string'],
				'description'    => ['type' => 'string'],
				'ordering'       => ['type' => 'integer'],
				'free_download'  => ['type' => 'boolean'],
				'download_limit' => ['type' => 'integer'],
				'time_limit'     => ['type' => 'integer'],
			],
			'required'             => ['file_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$fid = (int) $arguments['file_id'];
			$row = $this->db->setQuery("SELECT * FROM #__hikashop_file WHERE file_id = " . $fid . " AND file_type IN ('product','file')")->loadAssoc();

			if (!$row) {
				return ['ok' => false, 'error' => 'No product image or file with file_id ' . $fid . '.'];
			}

			$map = ['title' => 'file_name', 'description' => 'file_description', 'ordering' => 'file_ordering', 'free_download' => 'file_free_download', 'download_limit' => 'file_limit', 'time_limit' => 'file_time_limit'];
			$obj = (object) ['file_id' => $fid];

			foreach ($map as $arg => $col) {
				if (\array_key_exists($arg, $arguments)) {
					$obj->$col = \is_bool($arguments[$arg]) ? (int) $arguments[$arg] : (\in_array($col, ['file_description', 'file_name'], true) ? $this->hkCleanValue('file', $col, $arguments[$arg]) : $arguments[$arg]);
				}
			}

			if (\count((array) $obj) < 2) {
				return ['ok' => false, 'error' => 'Nothing to change.'];
			}

			if (!$this->hkClass('file')->save($obj)) {
				return ['ok' => false, 'error' => 'HikaShop refused to save the file. See hikashop_messages.'];
			}

			return ['ok' => true, 'file' => $this->db->setQuery('SELECT * FROM #__hikashop_file WHERE file_id = ' . $fid)->loadAssoc()];
		});
	}
}
