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

/** Change columns of a HikaShop product or variant; only those columns change. */
final class UpdateProductTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'update_hikashop_product'; }

	public function getDescription(): string
	{
		return 'Change a HikaShop product or variant through HikaShop\'s own save: only the #__hikashop_product columns in data change '
			. '(name, description, code, published, stock product_quantity (-1 = unlimited), weight, dimensions, tax category, '
			. 'manufacturer, SEO fields, sale dates, custom-field columns…). Prices, categories and related products are NOT touched '
			. 'here: use set_hikashop_product_prices / _categories / _related.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'   => ['type' => 'integer', 'description' => 'product_id (a main product or a variant).'],
				'data' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Columns to change.'],
			],
			'required'             => ['id', 'data'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$id     = (int) ($arguments['id'] ?? 0);
			$before = $this->hkRequireProduct($id, ['main', 'variant']);
			$data   = (array) ($arguments['data'] ?? []);

			if ($data === []) {
				return ['ok' => false, 'error' => 'data is empty. Nothing was saved.'];
			}

			[$obj, $err] = $this->hkProductData($data, false);

			if ($err !== null) {
				return ['ok' => false, 'error' => $err . ' Nothing was saved.'];
			}

			if (isset($obj->product_code) && $obj->product_code !== $before['product_code']) {
				$dupe = (int) $this->db->setQuery('SELECT product_id FROM #__hikashop_product WHERE product_code = ' . $this->db->quote((string) $obj->product_code) . ' AND product_id <> ' . $id)->loadResult();

				if ($dupe) {
					return ['ok' => false, 'error' => 'product_code "' . $obj->product_code . '" is already used by product ' . $dupe . '. Nothing was saved.'];
				}
			}

			$obj->product_id = $id;

			if (!$this->hkClass('product')->save($obj)) {
				return ['ok' => false, 'error' => 'HikaShop refused to save the product. See hikashop_messages.'];
			}

			$after   = $this->hkProductRow($id) ?? [];
			$changed = [];

			foreach (array_keys($data) as $col) {
				$changed[$col] = ['before' => $before[$col] ?? null, 'after' => $after[$col] ?? null];
			}

			return ['ok' => true, 'product_id' => $id, 'changed' => $changed];
		});
	}
}
