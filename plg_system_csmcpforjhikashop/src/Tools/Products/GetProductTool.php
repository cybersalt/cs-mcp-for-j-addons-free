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

/** Everything about one HikaShop product. */
final class GetProductTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'get_hikashop_product'; }

	public function getDescription(): string
	{
		return 'Everything about one HikaShop product, by product_id or product_code: every column (custom fields included), '
			. 'prices (per currency, quantity, group), categories, related products and options, images and downloadable files, '
			. 'characteristics, and its variants with their values, stock and price.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'   => ['type' => 'integer', 'description' => 'product_id.'],
				'code' => ['type' => 'string', 'description' => 'product_code (instead of id).'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'view', function () use ($arguments): array {
			$id = (int) ($arguments['id'] ?? 0);

			if ($id <= 0 && !empty($arguments['code'])) {
				$id = (int) $this->db->setQuery('SELECT product_id FROM #__hikashop_product WHERE product_code = ' . $this->db->quote((string) $arguments['code']))->loadResult();
			}

			if ($id <= 0) {
				return ['ok' => false, 'error' => 'Give id or code of an existing product.'];
			}

			$full = $this->hkProductFull($id);

			return $full ?? ['ok' => false, 'error' => 'No HikaShop product with product_id ' . $id . '.'];
		});
	}
}
