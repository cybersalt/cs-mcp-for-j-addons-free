<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Copies;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * The "Copy" button of HikaShop's lists, with the same code each list runs
 * (controllers product / discount / order / zone / plugins / massaction copy()).
 */
final class CopyRecordsTool extends AbstractTool
{
	use HikashopBootTrait;

	/** type => [HikaShop access-level area, core.admin screen, table, primary key] */
	private const TYPES = [
		'product'         => ['product', false, 'product', 'product_id'],
		'discount'        => ['discount', false, 'discount', 'discount_id'],
		'order'           => ['order', false, 'order', 'order_id'],
		'zone'            => ['zone', false, 'zone', 'zone_id'],
		'payment_method'  => ['plugins', true, 'payment', 'payment_id'],
		'shipping_method' => ['plugins', true, 'shipping', 'shipping_id'],
		'mass_action'     => ['massaction', true, 'massaction', 'massaction_id'],
	];

	public function getName(): string { return 'copy_hikashop_records'; }

	public function getDescription(): string
	{
		return 'Copy HikaShop records with the "Copy" button\'s own code: products (with their variants, prices, categories, images and files; '
			. 'code gets "_copy<number>", unpublished if HikaShop\'s "unpublish copies" option is on; variants themselves cannot be copied), '
			. 'discounts / coupons (code gets "_copy<number>"), orders (a new order with the same customer, lines and status; no e-mail), '
			. 'zones (with their sub-zones), payment and shipping methods (name gets "(copy)"; core.admin) and mass actions (Super Users '
			. 'only, like saving and running them). Returns the new ids.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'type' => ['type' => 'string', 'enum' => array_keys(self::TYPES), 'description' => 'What to copy.'],
				'ids'  => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'The ids to copy (at most 20).'],
			],
			'required'             => ['type', 'ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$type = (string) ($arguments['type'] ?? '');

		if (!isset(self::TYPES[$type])) {
			throw new \InvalidArgumentException('type must be one of ' . implode(', ', array_keys(self::TYPES)) . '.');
		}

		[$acl, $admin, $table, $pk] = self::TYPES[$type];
		$ids = $this->hkIds($arguments, 'ids', 20);

		return $this->hkExec($actor, $acl, 'manage', function () use ($type, $table, $pk, $ids, $actor): array {
			$copies  = [];
			$failed  = [];
			$missing = [];

			foreach ($ids as $id) {
				$exists = (int) $this->db->setQuery('SELECT COUNT(*) FROM ' . $this->db->quoteName('#__hikashop_' . $table) . ' WHERE ' . $this->db->quoteName($pk) . ' = ' . $id)->loadResult();

				if (!$exists) {
					$missing[] = $id;
					continue;
				}

				$new = $this->copyOne($type, $id, $actor);

				if (\is_string($new)) {
					$failed[] = ['id' => $id, 'error' => $new];
				} else {
					$copies[] = ['from' => $id, 'new_id' => $new];
				}
			}

			return ['ok' => $failed === [] && $copies !== [], 'type' => $type, 'copies' => $copies, 'failed' => $failed, 'missing' => $missing];
		}, $admin);
	}

	/** The new id, or an error text. Inside hkRun(). */
	private function copyOne(string $type, int $id, User $actor): int|string
	{
		switch ($type) {
			case 'product':
				$p = $this->hkClass('product')->get($id);

				if (!$p || $p->product_type === 'variant') {
					return 'Product ' . $id . ' is a variant; HikaShop copies a variant with its main product only.';
				}

				$import = hikashop_get('helper.import');

				if (!$import->copyProduct($id)) {
					return 'HikaShop refused to copy product ' . $id . ' (a plugin stopped it, or see hikashop_messages).';
				}

				$main = \is_array($import->products ?? null) ? reset($import->products) : null;

				return \is_object($main) && !empty($main->product_id) ? (int) $main->product_id : 'HikaShop did not report the new product id.';

			case 'order':
				$class = $this->hkClass('order');
				$new   = $class->copyOrder($id);

				return \is_numeric($new) && (int) $new > 0 ? (int) $new : 'HikaShop refused to copy order ' . $id . ' (see hikashop_messages).';

			case 'zone':
				$class  = $this->hkClass('zone');
				$data   = $class->get($id);
				$childs = $class->getChildren($data->zone_id);
				unset($data->zone_id, $data->zone_namekey);
				$new = $class->save($data);

				if (!$new) {
					return 'HikaShop refused to copy zone ' . $id . '.';
				}

				if (!empty($childs)) {
					$class->addChildren($data->zone_namekey, array_map(static fn ($c) => $c->zone_namekey, $childs));
				}

				return (int) $new;

			case 'discount':
				$class = $this->hkClass('discount');
				$data  = $class->get($id);
				unset($data->discount_id);
				$data->discount_code = $data->discount_code . '_copy' . random_int(1000, 2147483647);
				$new = $class->save($data);

				return $new ? (int) $new : 'HikaShop refused to copy discount ' . $id . '.';

			case 'payment_method':
			case 'shipping_method':
				$t     = $type === 'payment_method' ? 'payment' : 'shipping';
				$class = $this->hkClass($t);
				$data  = $class->get($id);
				$key   = $t . '_id';
				$name  = $t . '_name';
				unset($data->$key);
				$data->$name = $data->$name . ' (' . \Joomla\CMS\Language\Text::_('HIKA_COPY') . ')';
				$new = $class->save($data);

				return $new ? (int) $new : 'HikaShop refused to copy ' . $t . ' method ' . $id . '.';

			case 'mass_action':
				$class = $this->hkClass('massaction');
				$data  = $class->get($id);

				// A copy runs as freely as the original: Super Users only, as saving and running
				// (save_hikashop_mass_action explains why), and never an internal-table one.
				if (!$actor->authorise('core.admin')) {
					return 'Only a Super User may copy HikaShop mass actions (their actions can change any table and add users to any Joomla group).';
				}

				$t = hikashop_get('helper.massaction-relation')->table((string) $data->massaction_table);

				if ($t === null || !empty($t->internal)) {
					return 'Mass action ' . $id . ' works on an internal HikaShop table, which HikaShop\'s own form never offers.';
				}

				unset($data->massaction_id);
				$new = $class->save($data);

				return $new ? (int) $new : 'HikaShop refused to copy mass action ' . $id . '.';
		}

		return 'Unknown type.';
	}
}
