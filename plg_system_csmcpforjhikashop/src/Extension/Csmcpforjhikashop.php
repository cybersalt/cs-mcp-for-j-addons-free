<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * HikaShop MCP add-on. Built against HikaShop Business 6.8.4 (7 Dec 2026) on
 * Joomla 6.2, written for Starter, Essential and Business; 1.1.0 covers every
 * administrator task of HikaShop Starter 6.8.5 (compared controller by
 * controller with Business 6.8.5, 16 Dec 2026).
 *
 * WHY THIS ADD-ON IS FREE. HikaShop Starter is free, so MCP access to what
 * Starter does is free. The paid editions' extras (carts and wish lists,
 * waiting lists, entries, purchase limits, product filters, affiliates and
 * banners, reports, HikaShop's access levels, e-mail editing, translations,
 * cron, currency rates, product feeds) are in MCP for HikaShop Pro, which
 * refuses on Starter like HikaShop does.
 *
 * Every tool checks HikaShop's own permissions (core.manage on com_hikashop,
 * core.admin for its administrator-only screens, and on Business its access
 * levels acl_<area>_<view|manage|delete>): see HikashopBootTrait.
 *
 * ---------------------------------------------------------------------------
 * HIKASHOP FEATURE → TOOL
 * ---------------------------------------------------------------------------
 *
 *   Version, edition, counts, this account's rights   get_hikashop_component_info
 *   Store health; finish an install never opened      check_hikashop_health, complete_hikashop_install
 *     in the administrator
 *   Any HikaShop table, read-only                     list_hikashop_tables, query_hikashop_table
 *   Configuration                                     get_hikashop_config, set_hikashop_config
 *   Products: list, read                              list_hikashop_products, get_hikashop_product
 *   Products: new, edit (every column, custom fields) create_hikashop_product, update_hikashop_product
 *   Prices (currency, volume; Business: group,        set_hikashop_product_prices
 *     user, zone, dates)
 *   Product categories / related / options / bundles  set_hikashop_product_categories, set_hikashop_product_related
 *   Trash, restore, delete                            trash_hikashop_products, delete_hikashop_products
 *   Images and downloadable files                     add_ / update_hikashop_product_file, delete_hikashop_product_files
 *   Variants: characteristics, generate, default,     add_ / remove_hikashop_product_characteristic, create_hikashop_variants,
 *     delete (edit a variant like a product)          set_hikashop_default_variant, delete_hikashop_variants
 *   Characteristics and their values                  list_ / save_ / delete_hikashop_characteristic(s)
 *   Categories, manufacturers, tax categories         list_ / get_ / save_ / delete_hikashop_categor(y|ies)
 *   Orders: list, read                                list_hikashop_orders, get_hikashop_order
 *   Order status (history, mails, plugins)            set_hikashop_order_status
 *   Order addresses, customer, custom fields          update_hikashop_order
 *   New order (Orders → New), order lines             create_hikashop_order, set_hikashop_order_products
 *   Order history note, delete                        add_hikashop_order_note, delete_hikashop_orders
 *   Order statuses                                    list_ / save_ / delete_hikashop_order_status(es)
 *   Customers and addresses                           list_ / get_ / create_ / update_ / delete_hikashop_customer(s),
 *                                                     list_ / get_ / save_ / delete_hikashop_address(es)
 *   Discounts and coupons                             list_ / get_ / save_ / delete_hikashop_discount(s)
 *   Zones, currencies                                 list_ / get_ / save_ / delete_hikashop_zone(s), _currenc(y|ies)
 *   Tax rates and tax rules                           list_ / save_ / delete_hikashop_tax_rate(s), list_ / get_ / save_ /
 *                                                     delete_hikashop_tax_rule(s)
 *   Payment and shipping methods (settings masked)    list_ / get_ / save_ / delete_hikashop_payment_method(s), _shipping_method(s)
 *   Warehouses, badges                                list_ / save_ / delete_hikashop_warehouse(s), list_ / get_ / save_ / delete_hikashop_badge(s)
 *   Reviews and votes (moderation)                    list_ / save_ / delete_hikashop_review(s)
 *   Custom fields                                     list_ / get_ / save_ / delete_hikashop_field(s)
 *   Withdrawal requests                               list_ / get_ / save_hikashop_withdrawal(s)
 *   Sales figures (dashboard)                         get_hikashop_sales_report
 *   Log                                               list_hikashop_logs, clear_hikashop_logs
 *   Copy (products, discounts, orders, zones,         copy_hikashop_records
 *     payment / shipping methods, mass actions)
 *   Product order inside a category; rebuild the      set_hikashop_product_ordering, rebuild_hikashop_categories
 *     category tree
 *   CSV import (Super Users)                          import_hikashop_csv
 *   Order: coupon / discount, shipping + payment      set_hikashop_order_charges, send_hikashop_order_email,
 *     methods and fees; e-mail it; invoice / slip;    get_hikashop_order_invoice, clear_hikashop_order_history_data,
 *     clear history data; reset download counter      reset_hikashop_download_count
 *   Mass actions (incl. 6.8's "On MCP request")       list_ / get_ / save_ / delete_hikashop_mass_action(s),
 *                                                     run_hikashop_mass_action, clear_hikashop_mass_action_history
 *   HikaShop's Joomla plugins (admin MCP server, UCP, list_hikashop_plugins, get_ / set_hikashop_plugin_settings,
 *     WebMCP…) and multi-setup plugins               list_ / save_ / delete_hikashop_plugin_instance(s)
 *   HikaShop's AI features in one read                get_hikashop_ai_status
 *   Sub-zones                                         list_ / set_hikashop_sub_zones
 *   Withdrawal: return the stock                      return_hikashop_withdrawal_stock
 *   CSS files, address format, sample data,           get_ / save_hikashop_css, get_ / set_hikashop_address_format,
 *     database check                                  delete_hikashop_sample_data, check_hikashop_database
 *
 * ---------------------------------------------------------------------------
 * WHAT WE DELIBERATELY DO NOT BUILD
 * ---------------------------------------------------------------------------
 *
 *   - Display → Views (HikaShop's template override editor), menus and modules:
 *     PHP template files, Joomla menu items and modules. Core MCP for J's
 *     template, menu and module tools cover them.
 *   - "Import from VirtueMart / Mijoshop…" (a timed browser migration wizard)
 *     and the CSV / XLS export buttons (browser file downloads): the list,
 *     get and query tools return the same rows.
 *   - Plugin "trigger" buttons: they send a file and stop the request; the
 *     product feeds are in MCP for HikaShop Pro (get_hikashop_product_feed).
 *   - AI Assist (ai.generate): WordPress-only in HikaShop 6.8.5.
 *   - Checking for / installing HikaShop updates: core MCP for J's extension
 *     update tools.
 *   - The paid-edition screens listed above: MCP for HikaShop Pro.
 */
final class Csmcpforjhikashop extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		// Diagnostics.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics\CheckDatabaseTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics\CompleteInstallTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics\GetAiStatusTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics\GetComponentInfoTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics\ListTablesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics\QueryTableTool::class,

		// Config.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Config\DeleteSampleDataTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Config\GetAddressFormatTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Config\GetConfigTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Config\GetCssTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Config\SaveCssTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Config\SetAddressFormatTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Config\SetConfigTool::class,

		// Copies.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Copies\CopyRecordsTool::class,

		// Plugins (HikaShop's own Joomla plugins, incl. its AI switches).
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Plugins\DeletePluginInstancesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Plugins\GetPluginSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Plugins\ListPluginInstancesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Plugins\ListPluginsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Plugins\SavePluginInstanceTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Plugins\SetPluginSettingsTool::class,

		// Products.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\AddProductFileTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\CreateProductTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\DeleteProductFilesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\DeleteProductsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\GetProductTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\ListProductsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\SetProductCategoriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\SetProductPricesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\SetProductRelatedTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\TrashProductsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\UpdateProductFileTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\UpdateProductTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\ImportCsvTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\ResetDownloadCountTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products\SetProductOrderingTool::class,

		// Variants.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Variants\AddProductCharacteristicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Variants\CreateVariantsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Variants\DeleteVariantsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Variants\RemoveProductCharacteristicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Variants\SetDefaultVariantTool::class,

		// Categories.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Categories\DeleteCategoriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Categories\GetCategoryTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Categories\ListCategoriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Categories\SaveCategoryTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Categories\RebuildCategoriesTool::class,

		// Orders.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\AddOrderNoteTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\CreateOrderTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\DeleteOrdersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\GetOrderTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\ListOrdersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\SetOrderProductsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\SetOrderStatusTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\UpdateOrderTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\ClearOrderHistoryDataTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\GetOrderInvoiceTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\SendOrderEmailTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders\SetOrderChargesTool::class,

		// Customers.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Customers\CreateCustomerTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Customers\DeleteCustomersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Customers\GetCustomerTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Customers\ListCustomersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Customers\UpdateCustomerTool::class,

		// Addresses.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Addresses\DeleteAddressesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Addresses\GetAddressTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Addresses\ListAddressesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Addresses\SaveAddressTool::class,

		// Badges.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Badges\DeleteBadgesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Badges\GetBadgeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Badges\ListBadgesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Badges\SaveBadgeTool::class,

		// Characteristics.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Characteristics\DeleteCharacteristicsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Characteristics\ListCharacteristicsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Characteristics\SaveCharacteristicTool::class,

		// Currencies.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Currencies\DeleteCurrenciesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Currencies\GetCurrencyTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Currencies\ListCurrenciesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Currencies\SaveCurrencyTool::class,

		// Discounts.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Discounts\DeleteDiscountsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Discounts\GetDiscountTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Discounts\ListDiscountsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Discounts\SaveDiscountTool::class,

		// Fields.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Fields\DeleteFieldsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Fields\GetFieldTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Fields\ListFieldsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Fields\SaveFieldTool::class,

		// Logs.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Logs\ClearLogsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Logs\ListLogsTool::class,

		// MassActions.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\MassActions\GetMassActionTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\MassActions\ListMassActionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\MassActions\ClearMassActionHistoryTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\MassActions\DeleteMassActionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\MassActions\RunMassActionTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\MassActions\SaveMassActionTool::class,

		// OrderStatuses.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\OrderStatuses\DeleteOrderStatusesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\OrderStatuses\ListOrderStatusesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\OrderStatuses\SaveOrderStatusTool::class,

		// PaymentMethods.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\PaymentMethods\DeletePaymentMethodsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\PaymentMethods\GetPaymentMethodTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\PaymentMethods\ListPaymentMethodsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\PaymentMethods\SavePaymentMethodTool::class,

		// Reports.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Reports\GetSalesReportTool::class,

		// Reviews.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Reviews\DeleteReviewsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Reviews\ListReviewsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Reviews\SaveReviewTool::class,

		// ShippingMethods.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\ShippingMethods\DeleteShippingMethodsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\ShippingMethods\GetShippingMethodTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\ShippingMethods\ListShippingMethodsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\ShippingMethods\SaveShippingMethodTool::class,

		// Taxes.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Taxes\DeleteTaxRatesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Taxes\DeleteTaxRulesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Taxes\GetTaxRuleTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Taxes\ListTaxRatesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Taxes\ListTaxRulesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Taxes\SaveTaxRateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Taxes\SaveTaxRuleTool::class,

		// Warehouses.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Warehouses\DeleteWarehousesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Warehouses\ListWarehousesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Warehouses\SaveWarehouseTool::class,

		// Withdrawals.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Withdrawals\GetWithdrawalTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Withdrawals\ListWithdrawalsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Withdrawals\SaveWithdrawalTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Withdrawals\ReturnWithdrawalStockTool::class,

		// Zones.
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Zones\DeleteZonesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Zones\GetZoneTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Zones\ListZonesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Zones\SaveZoneTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Zones\ListSubZonesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Zones\SetSubZonesTool::class,
	];

	public static function getSubscribedEvents(): array
	{
		/*
		 * Runs on EVERY request. RegisterToolsEvent lives in com_csmcpforj; a bare
		 * ::EVENT_NAME access would autoload it and fatal the whole site (front end
		 * and administrator) when MCP for J is not installed. class_exists()
		 * returns false instead. Do not "simplify" this.
		 */
		if (!class_exists(RegisterToolsEvent::class)) {
			return [];
		}

		return [RegisterToolsEvent::EVENT_NAME => 'onRegisterTools'];
	}

	public function onRegisterTools(RegisterToolsEvent $event): void
	{
		$registry = $event->getRegistry();
		$db       = $this->getDatabase();

		foreach (self::TOOLS as $toolClass) {
			$registry->register(new $toolClass($db));
		}
	}

	public static function getToolClasses(): array
	{
		return self::TOOLS;
	}
}
