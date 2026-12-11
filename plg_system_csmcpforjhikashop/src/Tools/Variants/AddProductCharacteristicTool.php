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

/** Attach a characteristic to a product (class.product addCharacteristic()). */
final class AddProductCharacteristicTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	public function getName(): string { return 'add_hikashop_product_characteristic'; }

	public function getDescription(): string
	{
		return 'Attach a characteristic (e.g. Size) to a HikaShop main product, with the value its existing variants get '
			. '(HikaShop\'s own addCharacteristic(), what the Variants tab does). Then create_hikashop_variants makes the combinations.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'product_id'        => ['type' => 'integer'],
				'characteristic_id' => ['type' => 'integer', 'description' => 'A characteristic (characteristic_parent_id 0).'],
				'default_value_id'  => ['type' => 'integer', 'description' => 'One of its values; existing variants get this value.'],
			],
			'required' => ['product_id', 'characteristic_id', 'default_value_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$pid = (int) $arguments['product_id'];
			$cid = (int) $arguments['characteristic_id'];
			$vid = (int) $arguments['default_value_id'];
			$this->hkRequireProduct($pid, ['main']);

			$n = $this->hkClass('product')->addCharacteristic($pid, $cid, $vid);

			if ($n === false) {
				return ['ok' => false, 'error' => 'HikaShop refused: the product already has this characteristic, or the value is not one of its values. Nothing was changed.'];
			}

			return ['ok' => true, 'product_id' => $pid, 'characteristics_now' => $n] + ($this->hkProductFull($pid) ?? []);
		});
	}
}
