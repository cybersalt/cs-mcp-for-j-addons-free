<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Read-only health check of a HikaShop store. Fixes nothing. */
final class CheckHealthTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'check_hikashop_health'; }

	public function getDescription(): string
	{
		return 'Read-only health check of the HikaShop store: install finished, main currency, currencies without a rate, '
			. 'published products with no price or no stock, orders stuck in "created", tax rules pointing at missing rates '
			. 'or zones, no published payment or shipping method, HikaShop plugins that are off. Each finding says what to do. '
			. 'Fixes nothing.';
	}

	public function getInputSchema(): array { return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false]; }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->hkRefuseArguments($arguments);

		return $this->hkExec($actor, 'dashboard', 'view', function (): array {
			$db  = $this->db;
			$ed  = $this->hkEdition();
			$out = [];
			$add = static function (string $level, string $what, string $fix, $detail = null) use (&$out): void {
				$out[] = ['level' => $level, 'finding' => $what, 'what_to_do' => $fix] + ($detail !== null ? ['detail' => $detail] : []);
			};

			if (!$ed['install_complete']) {
				$add('error', 'HikaShop\'s install wizard has not finished (config installcomplete is empty).', 'Open Components → HikaShop once in the administrator; it finishes the install.');
			}

			$main = (int) ($ed['main_currency_id'] ?? 0);
			$mainRow = $main ? $db->setQuery('SELECT currency_code, currency_published FROM #__hikashop_currency WHERE currency_id = ' . $main)->loadAssoc() : null;

			if (!$mainRow) {
				$add('error', 'The main currency (config main_currency) does not exist.', 'Set a main currency in HikaShop → Configuration → Main → Main currency.');
			} elseif (!(int) $mainRow['currency_published']) {
				$add('warning', 'The main currency ' . $mainRow['currency_code'] . ' is not published.', 'Publish it with save_hikashop_currency (currency_published 1).');
			}

			$noRate = $db->setQuery('SELECT currency_code FROM #__hikashop_currency WHERE currency_published = 1 AND (currency_rate IS NULL OR currency_rate <= 0) AND currency_id <> ' . $main)->loadColumn();

			if ($noRate) {
				$add('warning', \count($noRate) . ' published currencies have no exchange rate.', 'Set currency_rate with save_hikashop_currency, or turn on a rates plugin.', $noRate);
			}

			$noPrice = $db->setQuery(
				"SELECT p.product_id, p.product_code FROM #__hikashop_product p
				 WHERE p.product_type = 'main' AND p.product_published = 1
				   AND NOT EXISTS (SELECT 1 FROM #__hikashop_price pr WHERE pr.price_product_id = p.product_id)
				   AND NOT EXISTS (SELECT 1 FROM #__hikashop_product v WHERE v.product_parent_id = p.product_id AND v.product_type = 'variant')",
				0,
				50
			)->loadAssocList();

			if ($noPrice) {
				$add('warning', \count($noPrice) . (\count($noPrice) === 50 ? '+' : '') . ' published products have no price and no variants (they show as free).', 'Give them a price with set_hikashop_product_prices, or unpublish them.', $noPrice);
			}

			$noStock = (int) $db->setQuery("SELECT COUNT(*) FROM #__hikashop_product WHERE product_type IN ('main','variant') AND product_published = 1 AND product_quantity = 0")->loadResult();

			if ($noStock > 0) {
				$add('info', $noStock . ' published products or variants have 0 stock (product_quantity 0; -1 means unlimited).', 'Restock with update_hikashop_product (product_quantity), or leave them if out of stock is right.');
			}

			$stuck = (int) $db->setQuery("SELECT COUNT(*) FROM #__hikashop_order WHERE order_type = 'sale' AND order_status = 'created' AND order_created < " . (time() - 7 * 86400))->loadResult();

			if ($stuck > 0) {
				$add('info', $stuck . ' orders have been in status "created" for over 7 days (usually abandoned payments).', 'Review them with list_hikashop_orders (filters status created); HikaShop\'s order auto-cancel plugin can tidy them.');
			}

			// zone_namekey can hold several zones ("a,b", as HikaShop's tax rule form saves it), so each is checked.
			$rules = $db->setQuery(
				'SELECT t.taxation_id, t.tax_namekey, t.zone_namekey, r.tax_namekey AS rate FROM #__hikashop_taxation t
				 LEFT JOIN #__hikashop_tax r ON r.tax_namekey = t.tax_namekey
				 WHERE t.taxation_published = 1'
			)->loadAssocList();
			$zones = array_flip($db->setQuery('SELECT zone_namekey FROM #__hikashop_zone')->loadColumn());
			$badRules = [];

			foreach ($rules as $r) {
				$missing = array_filter(explode(',', (string) $r['zone_namekey']), static fn ($z) => trim($z) !== '' && !isset($zones[trim($z)]));

				if (($r['rate'] === null || $missing) && \count($badRules) < 50) {
					unset($r['rate']);
					$badRules[] = $r;
				}
			}

			if ($badRules) {
				$add('error', \count($badRules) . ' published tax rules point at a tax rate or zone that does not exist, so no tax is added for them.', 'Fix tax_namekey / zone_namekey with save_hikashop_tax_rule.', $badRules);
			}

			foreach (['payment', 'shipping'] as $t) {
				$n = (int) $db->setQuery("SELECT COUNT(*) FROM #__hikashop_{$t} WHERE {$t}_published = 1")->loadResult();

				if ($n === 0) {
					$add($t === 'payment' ? 'error' : 'warning', 'No published ' . $t . ' method.', 'Customers ' . ($t === 'payment' ? 'cannot pay' : 'get no shipping choice') . '. Add one with save_hikashop_' . $t . '_method.');
				}
			}

			$plugins = $db->setQuery(
				"SELECT folder, element, enabled FROM #__extensions WHERE type = 'plugin'
				 AND (folder IN ('hikashop','hikashoppayment','hikashopshipping') OR (folder = 'system' AND element LIKE 'hikashop%'))
				 ORDER BY folder, element"
			)->loadAssocList();
			$off = array_values(array_map(static fn ($p) => $p['folder'] . '/' . $p['element'], array_filter($plugins ?: [], static fn ($p) => !(int) $p['enabled'])));

			return [
				'hikashop' => $ed,
				'ok'       => !\in_array('error', array_column($out, 'level'), true),
				'findings' => $out,
				'plugins'  => ['total' => \count($plugins ?: []), 'disabled' => $off],
				'note'     => 'Disabled HikaShop plugins are often on purpose (unused payment or shipping providers); listed for reference.',
			];
		});
	}
}
