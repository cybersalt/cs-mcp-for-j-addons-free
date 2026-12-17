<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * The order screen's "Invoice" and "Shipping slip" buttons (controllers/order.php
 * invoice(): HikaShop's admin order view, layout "invoice", type full / shipping),
 * rendered by HikaShop's own view and template.
 */
final class GetOrderInvoiceTool extends AbstractTool
{
	use HikashopBootTrait;
	use OrdersTrait;

	public function getName(): string { return 'get_hikashop_order_invoice'; }

	public function getDescription(): string
	{
		return 'A HikaShop order\'s printable invoice (type "invoice") or shipping slip (type "shipping_slip"), as the order screen\'s '
			. 'buttons show it: HTML rendered by HikaShop\'s own template (store address, addresses, lines, taxes, totals; overrides in the '
			. 'administrator template apply). Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'           => ['type' => 'integer', 'description' => 'The order_id (or give order_number).'],
				'order_number' => ['type' => 'string'],
				'type'         => ['type' => 'string', 'enum' => ['invoice', 'shipping_slip'], 'description' => 'Default invoice.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'order', 'view', function () use ($arguments): array {
			$id   = $this->hkOrderId($arguments);
			$type = ($arguments['type'] ?? 'invoice') === 'shipping_slip' ? 'shipping' : 'full';

			$file = HIKASHOP_BACK . 'views' . DIRECTORY_SEPARATOR . 'order' . DIRECTORY_SEPARATOR . 'view.html.php';

			if (!is_file($file)) {
				return ['ok' => false, 'error' => 'HikaShop\'s order view is missing on this site.'];
			}

			require_once $file;

			$input = \hikaInput::get();
			$input->set('order_id', $id);
			$input->set('cid', [$id]);
			$input->set('type', $type);
			$input->set('layout', 'invoice');
			$input->set('tmpl', 'component');

			$view = new \OrderViewOrder([
				'name'          => 'order',
				'base_path'     => rtrim(HIKASHOP_BACK, '/\\'),
				'template_path' => HIKASHOP_BACK . 'views' . DIRECTORY_SEPARATOR . 'order' . DIRECTORY_SEPARATOR . 'tmpl',
				'layout'        => 'invoice',
			]);
			$view->setLayout('invoice');

			ob_start();

			try {
				$view->display();
			} finally {
				$html = (string) ob_get_clean();
			}

			if (trim($html) === '') {
				return ['ok' => false, 'error' => 'HikaShop rendered an empty invoice (see hikashop_messages).'];
			}

			return ['ok' => true, 'order_id' => $id, 'type' => $type === 'full' ? 'invoice' : 'shipping_slip', 'html' => $html];
		});
	}
}
