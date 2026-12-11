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

/** Replace a product's (or variant's) whole price list with HikaShop's updatePrices(). */
final class SetProductPricesTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'set_hikashop_product_prices'; }

	public function getDescription(): string
	{
		return 'Set the WHOLE price list of a HikaShop product or variant (HikaShop replaces it: any price not listed is removed). '
			. 'Each price: value, currency (code or id, default main), min_quantity for volume prices; on the Business edition also '
			. 'access (group ids), users, zone and start / end dates. The sort price HikaShop lists by is recalculated. '
			. 'An empty list removes every price, and needs confirm_remove_all: true.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'                 => ['type' => 'integer', 'description' => 'product_id (main or variant).'],
				'prices'             => $this->hkPriceSchema(),
				'confirm_remove_all' => ['type' => 'boolean'],
			],
			'required'             => ['id', 'prices'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$id      = (int) ($arguments['id'] ?? 0);
			$product = $this->hkRequireProduct($id, ['main', 'variant']);
			$prices  = $this->hkPriceObjects((array) ($arguments['prices'] ?? []));

			if ($prices === [] && empty($arguments['confirm_remove_all'])) {
				return ['ok' => false, 'error' => 'An empty prices list removes every price of the product. Pass confirm_remove_all: true if that is what you want. Nothing was changed.'];
			}

			$before = $this->db->setQuery('SELECT price_value, price_currency_id, price_min_quantity, price_access FROM #__hikashop_price WHERE price_product_id = ' . $id)->loadAssocList() ?: [];

			$class = $this->hkClass('product');
			$obj   = (object) [
				'product_id'        => $id,
				'product_type'      => $product['product_type'],
				'product_parent_id' => (int) $product['product_parent_id'],
				'prices'            => $prices,
			];

			// save() recalculates product_sort_price from the list (and the parent's, for its main variant).
			if (!$class->save($obj)) {
				return ['ok' => false, 'error' => 'HikaShop refused to save the product. See hikashop_messages. Prices were not changed.'];
			}

			$class->updatePrices($obj, $id);

			$after = $this->hkProductFull($id, false);

			return [
				'ok'            => true,
				'product_id'    => $id,
				'prices_before' => $before,
				'prices'        => $after['prices'] ?? [],
				'sort_price'    => $after['product']['product_sort_price'] ?? null,
				'edition_note'  => $this->hkLevel(2) ? null : 'Not the Business edition: HikaShop stored value, currency and quantity only (access, users, zone and dates are Business features).',
			];
		});
	}
}
