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

/** Replace the categories of a main product (HikaShop's updateCategories). */
final class SetProductCategoriesTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'set_hikashop_product_categories'; }

	public function getDescription(): string
	{
		return 'Set the WHOLE category list of a HikaShop main product (replaces it; existing positions are kept, '
			. 'HikaShop re-orders the categories that change). Use mode "add" or "remove" to change only the categories you list. '
			. 'Variants take their parent\'s categories. A product left with no category goes to the root product category.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'           => ['type' => 'integer'],
				'category_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
				'mode'         => ['type' => 'string', 'enum' => ['replace', 'add', 'remove'], 'description' => 'Default replace.'],
			],
			'required'             => ['id', 'category_ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$id  = (int) ($arguments['id'] ?? 0);
			$this->hkRequireProduct($id, ['main', 'trash']);
			$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['category_ids'] ?? [])))));

			foreach ($ids as $c) {
				if (!(int) $this->db->setQuery("SELECT COUNT(*) FROM #__hikashop_category WHERE category_id = " . $c . " AND category_type IN ('product','root')")->loadResult()) {
					return ['ok' => false, 'error' => 'category ' . $c . ' is not a HikaShop product category. Nothing was changed.'];
				}
			}

			$current = array_map('intval', $this->db->setQuery('SELECT category_id FROM #__hikashop_product_category WHERE product_id = ' . $id)->loadColumn() ?: []);
			$mode    = (string) ($arguments['mode'] ?? 'replace');
			$target  = match ($mode) {
				'add'    => array_values(array_unique(array_merge($current, $ids))),
				'remove' => array_values(array_diff($current, $ids)),
				default  => $ids,
			};

			$obj = (object) ['product_id' => $id, 'product_type' => 'main', 'categories' => $target];
			$this->hkClass('product')->updateCategories($obj, $id);

			$after = array_map('intval', $this->db->setQuery('SELECT category_id FROM #__hikashop_product_category WHERE product_id = ' . $id)->loadColumn() ?: []);

			return ['ok' => true, 'product_id' => $id, 'before' => $current, 'after' => $after] + ($target === [] ? ['note' => 'No category was given, so HikaShop put the product in the root product category.'] : []);
		});
	}
}
