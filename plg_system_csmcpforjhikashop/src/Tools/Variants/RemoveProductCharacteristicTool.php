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

/** Detach a characteristic from a product (class.product removeCharacteristic()). */
final class RemoveProductCharacteristicTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'remove_hikashop_product_characteristic'; }

	public function getDescription(): string
	{
		return 'Detach a characteristic from a HikaShop main product (HikaShop\'s own removeCharacteristic()). HikaShop removes that '
			. 'characteristic\'s value from every variant, so variants that only differed by it become duplicates: check them afterwards.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => ['product_id' => ['type' => 'integer'], 'characteristic_id' => ['type' => 'integer']],
			'required' => ['product_id', 'characteristic_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$pid = (int) $arguments['product_id'];
			$this->hkRequireProduct($pid, ['main']);

			$n = $this->hkClass('product')->removeCharacteristic($pid, (int) $arguments['characteristic_id']);

			if ($n === false) {
				return ['ok' => false, 'error' => 'The product does not have that characteristic. Nothing was changed.'];
			}

			return ['ok' => true, 'product_id' => $pid, 'characteristics_left' => $n] + ($this->hkProductFull($pid) ?? []);
		});
	}
}
