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

/** HikaShop's product list with filters. */
final class ListProductsTool extends AbstractTool
{
	use HikashopBootTrait;

	private const ORDER = ['product_id', 'product_name', 'product_code', 'product_created', 'product_modified', 'product_quantity', 'product_sort_price', 'product_sales', 'product_hit'];

	public function getName(): string { return 'list_hikashop_products'; }

	public function getDescription(): string
	{
		return 'List HikaShop products (HikaShop → Products): text search in name / code, category (with sub-categories), '
			. 'published, type (main, variant, trash), parent (a product\'s variants), manufacturer, low stock. '
			. 'Returns id, code, name, published, stock (-1 = unlimited), sort price, sales. Use get_hikashop_product for everything about one.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'search'          => ['type' => 'string', 'description' => 'Text in product_name or product_code.'],
				'category_id'     => ['type' => 'integer', 'description' => 'Only products in this category.'],
				'with_subcategories' => ['type' => 'boolean', 'description' => 'With category_id: include sub-categories. Default true.'],
				'published'       => ['type' => 'boolean'],
				'type'            => ['type' => 'string', 'enum' => ['main', 'variant', 'trash', 'any'], 'description' => 'Default main.'],
				'parent_id'       => ['type' => 'integer', 'description' => 'Variants of this product (implies type variant).'],
				'manufacturer_id' => ['type' => 'integer'],
				'stock_below'     => ['type' => 'integer', 'description' => 'Only products with 0 <= stock < this (unlimited stock never matches).'],
				'order_by'        => ['type' => 'string', 'enum' => self::ORDER],
				'order_dir'       => ['type' => 'string', 'enum' => ['ASC', 'DESC']],
			] + $this->hkPagingSchema(),
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'view', function () use ($arguments): array {
			$db = $this->db;
			$q  = $db->getQuery(true)->from($db->quoteName('#__hikashop_product', 'p'));

			$type = (string) ($arguments['type'] ?? (isset($arguments['parent_id']) ? 'variant' : 'main'));

			if ($type !== 'any') {
				$q->where('p.product_type = ' . $db->quote($type));
			}

			if (isset($arguments['parent_id'])) {
				$q->where('p.product_parent_id = ' . (int) $arguments['parent_id']);
			}

			if (!empty($arguments['search'])) {
				$like = $db->quote($this->hkLike((string) $arguments['search']));
				$q->where('(p.product_name LIKE ' . $like . ' OR p.product_code LIKE ' . $like . ')');
			}

			if (isset($arguments['published'])) {
				$q->where('p.product_published = ' . ($arguments['published'] ? 1 : 0));
			}

			if (isset($arguments['manufacturer_id'])) {
				$q->where('p.product_manufacturer_id = ' . (int) $arguments['manufacturer_id']);
			}

			if (isset($arguments['stock_below'])) {
				$q->where('p.product_quantity >= 0 AND p.product_quantity < ' . (int) $arguments['stock_below']);
			}

			if (!empty($arguments['category_id'])) {
				$cid  = (int) $arguments['category_id'];
				$cats = [$cid];

				if (($arguments['with_subcategories'] ?? true) !== false) {
					$lr = $db->setQuery('SELECT category_left, category_right FROM #__hikashop_category WHERE category_id = ' . $cid)->loadAssoc();

					if ($lr) {
						$cats = array_map('intval', $db->setQuery(
							'SELECT category_id FROM #__hikashop_category WHERE category_left >= ' . (int) $lr['category_left'] . ' AND category_right <= ' . (int) $lr['category_right']
						)->loadColumn() ?: [$cid]);
					}
				}

				$q->where('p.product_id IN (SELECT pc.product_id FROM #__hikashop_product_category pc WHERE pc.category_id IN (' . implode(',', $cats) . '))');
			}

			$total = (int) $db->setQuery((clone $q)->select('COUNT(*)'))->loadResult();

			$order = \in_array($arguments['order_by'] ?? '', self::ORDER, true) ? $arguments['order_by'] : 'product_id';
			$dir   = strtoupper((string) ($arguments['order_dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

			$q->select('p.product_id, p.product_code, p.product_name, p.product_type, p.product_parent_id, p.product_published, p.product_quantity,
				p.product_sort_price, p.product_sales, p.product_hit, p.product_manufacturer_id, p.product_alias, p.product_created, p.product_modified')
				->order('p.' . $order . ' ' . $dir);

			$rows = $db->setQuery($q, $this->hkOffset($arguments), $this->hkLimit($arguments))->loadAssocList() ?: [];

			foreach ($rows as &$r) {
				$r['product_created']  = $this->hkDate($r['product_created']);
				$r['product_modified'] = $this->hkDate($r['product_modified']);
			}

			unset($r);

			return ['total' => $total, 'count' => \count($rows), 'offset' => $this->hkOffset($arguments), 'products' => $rows];
		});
	}
}
