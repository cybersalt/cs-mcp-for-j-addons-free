<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** One HikaShop category with its parents, children and images. */
final class GetCategoryTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'get_hikashop_category'; }

	public function getDescription(): string
	{
		return 'One HikaShop category: every column (custom fields included), its path of parents, direct children, image(s) and product count.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'category', 'view', function () use ($arguments): array {
			$db  = $this->db;
			$id  = (int) $arguments['id'];
			$row = $db->setQuery('SELECT * FROM #__hikashop_category WHERE category_id = ' . $id)->loadAssoc();

			if (!$row) {
				return ['ok' => false, 'error' => 'No HikaShop category ' . $id . '.'];
			}

			return [
				'category' => $row,
				'path'     => $db->setQuery('SELECT category_id, category_name, category_type FROM #__hikashop_category WHERE category_left < ' . (int) $row['category_left'] . ' AND category_right > ' . (int) $row['category_right'] . ' ORDER BY category_left')->loadAssocList() ?: [],
				'children' => $db->setQuery('SELECT category_id, category_name, category_published, category_ordering FROM #__hikashop_category WHERE category_parent_id = ' . $id . ' ORDER BY category_ordering')->loadAssocList() ?: [],
				'images'   => $db->setQuery("SELECT file_id, file_name, file_path, file_ordering FROM #__hikashop_file WHERE file_type = 'category' AND file_ref_id = " . $id . ' ORDER BY file_ordering')->loadAssocList() ?: [],
				'product_count' => (int) $db->setQuery('SELECT COUNT(*) FROM #__hikashop_product_category WHERE category_id = ' . $id)->loadResult(),
			];
		});
	}
}
