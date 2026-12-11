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

/** Replace a product's related products, options or bundle items (HikaShop's updateRelated). */
final class SetProductRelatedTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'set_hikashop_product_related'; }

	public function getDescription(): string
	{
		return 'Set the WHOLE list of a HikaShop product\'s related products, product options (add-ons offered with it) or bundle items '
			. '(Essential / Business edition; quantity per item). The list replaces the current one, in the order given; an empty list clears it. '
			. 'With HikaShop\'s "associate both ways" setting on, related products are linked back too.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'    => ['type' => 'integer'],
				'type'  => ['type' => 'string', 'enum' => ['related', 'options', 'bundle']],
				'items' => [
					'type'  => 'array',
					'items' => ['type' => 'object', 'properties' => ['product_id' => ['type' => 'integer'], 'quantity' => ['type' => 'integer', 'description' => 'Bundle only.']], 'required' => ['product_id']],
				],
			],
			'required'             => ['id', 'type', 'items'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$id      = (int) ($arguments['id'] ?? 0);
			$type    = (string) ($arguments['type'] ?? '');
			$product = $this->hkRequireProduct($id, $type === 'bundle' ? ['main', 'variant'] : ['main']);

			if (!\in_array($type, ['related', 'options', 'bundle'], true)) {
				return ['ok' => false, 'error' => 'type must be related, options or bundle.'];
			}

			if ($type === 'bundle' && !$this->hkLevel(1)) {
				return ['ok' => false, 'error' => 'Bundles are a HikaShop Essential / Business feature; this site runs Starter, where HikaShop ignores them. Nothing was changed.'];
			}

			$list = [];
			$n    = 0;

			foreach ((array) ($arguments['items'] ?? []) as $i => $item) {
				$pid = (int) ($item['product_id'] ?? 0);

				if ($pid === $id || $pid <= 0 || $this->hkProductRow($pid) === null) {
					return ['ok' => false, 'error' => 'items[' . $i . ']: product ' . $pid . ' does not exist or is the product itself. Nothing was changed.'];
				}

				$list[] = (object) ['product_related_id' => $pid, 'product_related_ordering' => $n++, 'product_related_quantity' => max(1, (int) ($item['quantity'] ?? 1))];
			}

			$obj          = (object) ['product_id' => $id, 'product_type' => $product['product_type']];
			$obj->{$type} = $list;
			$this->hkClass('product')->updateRelated($obj, $id, $type);

			$after = $this->db->setQuery(
				'SELECT product_related_id AS product_id, product_related_ordering AS ordering, product_related_quantity AS quantity FROM #__hikashop_product_related
				 WHERE product_id = ' . $id . ' AND product_related_type = ' . $this->db->quote($type) . ' ORDER BY product_related_ordering'
			)->loadAssocList() ?: [];

			return ['ok' => true, 'product_id' => $id, 'type' => $type, 'items' => $after];
		});
	}
}
