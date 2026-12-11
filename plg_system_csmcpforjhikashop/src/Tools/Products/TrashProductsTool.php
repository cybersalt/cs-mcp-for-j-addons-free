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

/** Move products to HikaShop's trash, or take them out again (class.product trash() / untrash()). */
final class TrashProductsTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'trash_hikashop_products'; }

	public function getDescription(): string
	{
		return 'Move HikaShop products to the trash (HikaShop\'s own trash: they leave the shop but keep everything), '
			. 'or with restore: true take trashed products back out. delete_hikashop_products removes trashed products for good.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'product_id values (at most 200).'],
				'restore' => ['type' => 'boolean', 'description' => 'true = take these out of the trash. Default false.'],
			],
			'required'             => ['ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$restore = !empty($arguments['restore']);

		return $this->hkExec($actor, 'product', $restore ? 'manage' : 'delete', function () use ($arguments, $restore): array {
			$ids   = $this->hkIds($arguments, 'ids');
			$class = $this->hkClass('product');
			$copy  = $ids;
			$n     = $restore ? $class->untrash($copy) : $class->trash($copy);

			$types = $this->db->setQuery('SELECT product_id, product_type FROM #__hikashop_product WHERE product_id IN (' . implode(',', $ids) . ')')->loadAssocList('product_id', 'product_type') ?: [];

			return [
				'ok'      => $n !== false,
				'action'  => $restore ? 'restored' : 'trashed',
				'count'   => (int) $n,
				'now'     => $types,
				'missing' => array_values(array_diff($ids, array_map('intval', array_keys($types)))),
			];
		});
	}
}
