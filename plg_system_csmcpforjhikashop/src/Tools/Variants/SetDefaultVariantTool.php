<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Variants;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\ProductsTrait;
use Joomla\CMS\User\User;

/** Choose the variant shown first (class.product setDefaultVariant()). */
final class SetDefaultVariantTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'set_hikashop_default_variant'; }

	public function getDescription(): string
	{
		return 'Make one variant the default of its HikaShop product (the one selected when the product page opens; HikaShop\'s own setDefaultVariant()).';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => ['product_id' => ['type' => 'integer'], 'variant_id' => ['type' => 'integer']],
			'required' => ['product_id', 'variant_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$pid = (int) $arguments['product_id'];
			$vid = (int) $arguments['variant_id'];
			$this->hkRequireProduct($pid, ['main']);
			$variant = $this->hkRequireProduct($vid, ['variant']);

			if ((int) $variant['product_parent_id'] !== $pid) {
				return ['ok' => false, 'error' => 'Variant ' . $vid . ' belongs to product ' . $variant['product_parent_id'] . ', not ' . $pid . '. Nothing was changed.'];
			}

			$ok = $this->hkClass('product')->setDefaultVariant($pid, $vid);

			return ['ok' => (bool) $ok, 'product_id' => $pid, 'default_variant_id' => $vid] + ($this->hkProductFull($pid) ?? []);
		});
	}
}
