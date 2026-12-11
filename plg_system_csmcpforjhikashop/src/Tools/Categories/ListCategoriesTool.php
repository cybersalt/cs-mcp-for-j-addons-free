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

/** HikaShop's category tree (product categories, manufacturers / brands, tax categories). */
final class ListCategoriesTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'list_hikashop_categories'; }

	public function getDescription(): string
	{
		return 'List HikaShop categories in tree order: product categories (type product), manufacturers / brands (manufacturer), '
			. 'tax categories (tax, used by products\' product_tax_id and tax rules). Filter by type, parent (direct children or the '
			. 'whole branch), published, text. Each row has depth and a product count.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'type'      => ['type' => 'string', 'enum' => ['product', 'manufacturer', 'tax', 'status', 'any'], 'description' => 'Default product.'],
				'parent_id' => ['type' => 'integer', 'description' => 'Only under this category.'],
				'branch'    => ['type' => 'boolean', 'description' => 'With parent_id: the whole branch, not only direct children. Default false.'],
				'published' => ['type' => 'boolean'],
				'search'    => ['type' => 'string'],
			] + $this->hkPagingSchema(),
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'category', 'view', function () use ($arguments): array {
			$db = $this->db;
			$q  = $db->getQuery(true)->from($db->quoteName('#__hikashop_category', 'c'));
			$type = (string) ($arguments['type'] ?? 'product');

			if ($type !== 'any') {
				$q->where('c.category_type = ' . $db->quote($type));
			}

			if (!empty($arguments['parent_id'])) {
				$pid = (int) $arguments['parent_id'];

				if (!empty($arguments['branch'])) {
					$lr = $db->setQuery('SELECT category_left, category_right FROM #__hikashop_category WHERE category_id = ' . $pid)->loadAssoc();

					if (!$lr) {
						return ['ok' => false, 'error' => 'No category ' . $pid . '.'];
					}

					$q->where('c.category_left > ' . (int) $lr['category_left'] . ' AND c.category_right < ' . (int) $lr['category_right']);
				} else {
					$q->where('c.category_parent_id = ' . $pid);
				}
			}

			if (isset($arguments['published'])) {
				$q->where('c.category_published = ' . ($arguments['published'] ? 1 : 0));
			}

			if (!empty($arguments['search'])) {
				$like = $db->quote($this->hkLike((string) $arguments['search']));
				$q->where('(c.category_name LIKE ' . $like . ' OR c.category_alias LIKE ' . $like . ' OR c.category_namekey LIKE ' . $like . ')');
			}

			$total = (int) $db->setQuery((clone $q)->select('COUNT(*)'))->loadResult();
			$q->select('c.category_id, c.category_parent_id, c.category_type, c.category_name, c.category_alias, c.category_namekey, c.category_published,
				c.category_depth, c.category_ordering, c.category_access,
				(SELECT COUNT(*) FROM #__hikashop_product_category pc WHERE pc.category_id = c.category_id) AS product_count')
				->order('c.category_left');

			$rows = $db->setQuery($q, $this->hkOffset($arguments), $this->hkLimit($arguments, 100, 500))->loadAssocList() ?: [];

			return ['total' => $total, 'count' => \count($rows), 'offset' => $this->hkOffset($arguments), 'categories' => $rows];
		});
	}
}
