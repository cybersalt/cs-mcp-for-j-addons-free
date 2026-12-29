# MCP for J2Commerce — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 📝 Version 1.0.5 (December 15, 2026)

- 📝 **The plugin description now points to J2Commerce's own MCP extension for its paid apps.** Want AI for J2Commerce's paid apps (subscriptions and more)? J2Commerce sells [its own MCP extension](https://www.j2commerce.com/extensions/apps/mcp-server). This add-on stays free and covers the J2Commerce core. In all 17 languages.

## 🚀 Version 1.0.4 (December 4, 2026)

- 🔧 **`query_j2commerce_table` now counts as a read.** It shows up, and works, when MCP for J is in read-only mode.
- 🔧 **Runs on PHP 8.1 too.** It no longer needs PHP 8.2, so it works on every PHP version Joomla 5 supports.
- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.
- 🔧 **Number formatting is set when a tool runs, not when the tools are listed.** Prices and weights still come back without long float tails (like 0.40000000000000002), and the add-on no longer changes that PHP setting for MCP for J's other tools on a request that never uses this add-on.

## 🚀 Version 1.0.3 (November 12, 2026)

Checked against **J2Commerce 6.6.6** (security advisory 621), which changed how orders handle stock and gift vouchers.

- 🐛 **No more false "partial update" warning.** `get_j2commerce_component_info` counted this add-on as part of J2Commerce, so every site was told its package members were out of step and to reinstall J2Commerce. It now leaves this add-on out and compares only the members of the J2Commerce package, so a paid J2Commerce app with its own version number doesn't set it off either. Each member now says whether it belongs to the package.
- 🔒 **Order status changes follow J2Commerce 6.6.6's voucher and coupon rules.** From 6.6.6, cancelling an order gives back the voucher value it used, and reopening it takes it again. A move that would push an order past a coupon's use limit or a voucher's balance is now refused, as it is in J2Commerce's own admin. The dry run says what will happen to the order's vouchers before anything changes.
- 📦 **Stock predictions follow the installed J2Commerce.** 6.6.6 releases stock for statuses of type New, Failed and Cancelled; 6.6.5 used the fixed ids 3, 5 and 6. `list_j2commerce_order_statuses`, the order tools and the status-change dry run now ask J2Commerce which statuses hold stock, so they're right on either version.
- 🎁 **Order-linked voucher adjustments get J2Commerce's own checks on 6.6.6.** With an order number, `adjust_j2commerce_voucher_balance` now refuses an order that didn't use the voucher and caps a credit at what that order is still owed, so the same refund can't be credited twice. The credit is noted on the order.
- 🗂️ **Knows 6.6.6's new table.** `list_j2commerce_tables` no longer flags `#__j2commerce_email_optouts` (basket-reminder opt-outs) as an unknown table, and expects it on 6.6.6.
- 📧 **The email-link warning knows about Email Site URL.** 6.6.6 added an Email Site URL option for the links in store emails. The warning about an empty `live_site` now names that option and stays quiet when it's set.
- 📝 **Version wording updated.** Texts that said "in 6.6.5" now say which versions they were checked on. The action-log note is shown only before 6.6.6, which fixed that J2Commerce bug.
- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.

## 🚀 Version 1.0.2 (November 4, 2026)

- 🔒 **The table reader now follows J2Commerce's permissions.** `query_j2commerce_table` only asked for View Setup, so an account refused View Orders could still read orders and customer addresses through it. Each table now needs what its own screen needs: View Orders for orders, coupons and vouchers, View Orders and Export Orders for addresses, View Products for the catalogue, View Setup for store setup, and both View Orders and View Setup for anything else.
- 🔒 **Voucher codes stay masked in the table reader.** Order discount rows hold the code of the voucher that was used, and a voucher can have balance left. `get_j2commerce_order` already masked it; `query_j2commerce_table` returned it in full and could filter on it. It's now masked and can't be filtered or sorted on.
- 🔒 **Follows J2Commerce's current access rules.** J2Commerce now falls back to Access Administration Interface only while a new permission is waiting to be set up, so clearing a permission in Options takes it away. These tools kept the older fallback and let that account through. Changes also now need J2Commerce's Edit or Create permission and the matching view permission, as its REST API does, and turning an article into a product needs permission to edit that article.
- 🔒 **Reading settings needs Options access.** `get_j2commerce_config` only asked for View Setup. It now needs Configure Options Only or Configure ACL & Options, as J2Commerce's own Options screen and REST API do.
- 🔒 **No HTML in plain-text fields.** Order notes, status comments, coupon names, add-to-cart text, SKUs and voucher reasons are refused if they contain tags. J2Commerce strips tags from these itself, and an unfiltered write could put a script on the shop's pages.
- ⚠️ **Check this after updating if a non-Super User connects an AI app.** That account may need the permissions above, and gets a refusal naming the one that's missing until a Super User allows its group in J2Commerce's Options, on the Permissions tab.
- 📄 **The package now includes LICENSE.txt.**
- 📝 **Uses the core extension's current name.** The core installs as "CS MCP for J" (its Joomla Extensions Directory listing name) and shows as "MCP for J" in the Components menu; it was "MCP for Joomla". The install and update messages, and the plugin description where it names the core, now say so.

## 🚀 Version 1.0.1 (October 20, 2026)

- 🏷️ **Renamed to "System - MCP for J2Commerce"** in Extensions → Plugins (was "System - MCP for Joomla: J2Commerce add-on"). The new name follows the Joomla Extensions Directory's naming rules. Only the displayed name changes: the plugin's element, folder and update channel are the same, so updates keep working.
- 📄 **Every PHP file now carries a GPL licence notice** (GNU General Public License version 2 or later).
- 🧹 **Removed the non-standard `<php_minimum>` element from the manifest.** Joomla never read it from there. The minimum PHP version is still published by the update server, which is where Joomla checks it.
- No tool behaves differently.

## 🚀 Version 1.0.0 (October 16, 2026)

First release. 43 tools for **J2Commerce 6** (`com_j2commerce`) by J2Commerce, LLC. Studied
against **J2Commerce 6.6.5** and driven end-to-end on Joomla 6.2.0 / PHP 8.3, including a real
storefront checkout. This is J2Commerce *six*; J2Store 4 (`com_j2store`) is a different product
with a different database and is not covered.

### ✨ New

- **Diagnostics** — `get_j2commerce_component_info`, `check_j2commerce_health`,
  `check_j2commerce_tax_setup`, `get_j2commerce_config`, `set_j2commerce_config`,
  `list_j2commerce_tables`, `query_j2commerce_table`.
- **Products** — `list_j2commerce_products`, `get_j2commerce_product`,
  `create_j2commerce_product`, `update_j2commerce_product`, `update_j2commerce_variant`,
  `delete_j2commerce_product`.
- **Advanced prices** — `list_j2commerce_product_prices`, `set_j2commerce_product_price`,
  `delete_j2commerce_product_price`.
- **Stock** — `list_j2commerce_stock`, `set_j2commerce_stock`.
- **Orders** — `list_j2commerce_orders`, `get_j2commerce_order`,
  `list_j2commerce_order_statuses`, `set_j2commerce_order_status`, `add_j2commerce_order_note`,
  `set_j2commerce_order_tracking`.
- **Customers** — `list_j2commerce_customers`, `get_j2commerce_customer`.
- **Coupons** — `list_j2commerce_coupons`, `get_j2commerce_coupon`, `create_j2commerce_coupon`,
  `update_j2commerce_coupon`, `delete_j2commerce_coupon`.
- **Gift vouchers** — `list_j2commerce_vouchers`, `get_j2commerce_voucher`,
  `adjust_j2commerce_voucher_balance`.
- **Store** — `list_j2commerce_currencies`, `list_j2commerce_countries`,
  `list_j2commerce_geozones`, `list_j2commerce_manufacturers`, `list_j2commerce_options`,
  `list_j2commerce_shipping_methods`, `list_j2commerce_payment_methods`.
- **Reports** — `get_j2commerce_sales_summary`, `get_j2commerce_top_products`.

### 🏗 Architecture

- **Reads go to the tables; writes go where J2Commerce puts them.** Order status changes,
  notes and tracking use J2Commerce's own `OrderModel` methods — the same ones its REST API
  calls — so stock moves, history is written, downloads are granted and plugins hear about it.
  Stock goes through its atomic `InventoryHelper`, voucher balances through its locked
  `VoucherModel::adjustBalance()`, product deletion through its own `ProductService` cascade.
- **Everything else is a targeted update of the named fields.** J2Commerce's product save treats
  a save as a complete form and sets every field it was not given to zero — price, weight,
  dimensions, tax profile, manufacturer, even child-variant stock. No tool here ever hands it a
  partial product.
- **A product is an article.** `create_j2commerce_product` turns an existing article into a
  product exactly as J2Commerce's own "create from article" action does.
- **Tax and geozones are read and audited, never written.** J2Commerce saves those by deleting
  every rule and re-inserting, with no transaction; a partial save silently zeroes a shop's tax.
- **Free**, because J2Commerce 6 has no Pro edition gate: `isPro()` gates no capability.

### 🔒 Never returned

The guest order-view token, raw payment-gateway data, stored payment profiles, customer IP
addresses, the cron / payment-hash secret (`queue_key`) and the download ID. Voucher codes are
masked unless explicitly revealed. Payment and shipping plugin credentials are withheld by name
pattern, including on gateways this add-on has never seen. Secret columns are also refused as
filter and sort targets, so they cannot be recovered a character at a time.

### 📝 J2Commerce behaviour worth knowing

- Guest checkout saves **no address row**, so J2Commerce's own Customers screen never lists guest
  buyers. These tools build customers from orders as well.
- A status change with "notify" records the order as notified **even when no email template
  matches**; on a stock install Delivered has no template. `set_j2commerce_order_status` predicts
  which templates can fire and reports what was actually sent.
- Stock is released only by status ids 3, 5 and 6, so a custom "Refunded" status keeps stock held.
- The store-wide "Enable inventory" switch does not control stock in 6.6.5; each variant's
  "Manage stock" does.
- An advanced price is used only if it is **lower** than the base price, and a customer group of
  0 matches nobody.
- A coupon's "User Group" and "Limit to X items" fields are silently discarded: 6.6.5 has no
  columns for them.
- Deleting an order never restocks it.

### 📦 Build

- Requires PHP 8.2+ and MCP for Joomla. Installs disabled, with an explanation, when MCP for
  Joomla is not present, and clears Joomla's caches after install.
