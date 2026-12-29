# MCP for HikaShop — Changelog

`plg_system_csmcpforjhikashop`. Versions are independent of every other add-on
in this repo and of cs-mcp-for-j core — see the repo README for why.

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.1.0 (December 16, 2026)

- 🚀 **Every HikaShop Starter feature, checked against HikaShop 6.8.5** (Starter and Business compared screen by screen). 29 new tools, 129 in all:
  - **Copy** products (with their variants, prices and files), discounts and coupons, orders, zones (with their sub-zones), payment and shipping methods and mass actions, with HikaShop's own "Copy" code: `copy_hikashop_records`.
  - **Products:** the order of products inside a category (`set_hikashop_product_ordering`), repair the category tree (`rebuild_hikashop_categories`), reset a download counter (`reset_hikashop_download_count`), and **CSV import** with HikaShop's own importer and options (`import_hikashop_csv`, Super Users only, because HikaShop's importer stores values unfiltered; remote images and files are downloaded only when you ask).
  - **Orders:** change the coupon / discount, the shipping and payment methods and their fees, with the total recalculated by HikaShop (`set_hikashop_order_charges`); e-mail the order to the customer, with a preview (`send_hikashop_order_email`); the printable invoice and shipping slip (`get_hikashop_order_invoice`); empty the payment data stored in an order's history (`clear_hikashop_order_history_data`).
  - **Mass actions:** create, change, delete, run (with a dry run that only counts what would change) and clear their history, including HikaShop 6.8's **"On MCP request"** trigger that makes a mass action a tool of HikaShop's own MCP server (Super Users; see below).
  - **HikaShop's AI features:** `get_hikashop_ai_status` shows in one read HikaShop's own admin MCP server (on or off, its address, whether an API key is set, the mass actions it offers), the UCP plugin for AI shopping agents, WebMCP on shop pages, the ChatGPT Shopping feed and AI Assist.
  - **HikaShop's plugins:** list them, read and change their settings with secrets masked (`list_hikashop_plugins`, `get_ / set_hikashop_plugin_settings`): the admin MCP server's switch, address and API key, the UCP plugin's API keys and MCP endpoint, and so on. Plugins that take several setups (shop opening hours, user points): `list_ / save_ / delete_hikashop_plugin_instance(s)`.
  - **Zones:** list and change a zone's sub-zones (`list_ / set_hikashop_sub_zones`). **Withdrawals:** put the returned products back in stock (`return_hikashop_withdrawal_stock`).
  - **Configuration:** HikaShop's CSS files (`get_ / save_hikashop_css`), the address format (`get_ / set_hikashop_address_format`; changing it needs a Super User, since HikaShop writes it as a PHP template), remove HikaShop's sample data (`delete_hikashop_sample_data`) and run its database check (`check_hikashop_database`).
- 🚀 `list_ / get_hikashop_mass_action(s)` return a mass action's triggers, filters and actions decoded, with secret-looking settings masked (`reveal: true` shows them, with core.admin on HikaShop).
- 🔒 **Safety rules for the new tools, from an independent security review before release:**
  - Creating, changing, running (dry runs too) and copying mass actions is for Super Users only: besides PHP, SQL and HTTP actions, HikaShop's "change group" action can add users to any Joomla group and its "update values" action can put SQL into a query. HikaShop's internal mass action tables (Joomla's users, link tables) are refused for everyone, as in HikaShop's own form.
  - Reading and changing HikaShop's plugin settings needs access to Joomla's Plugins screen, as Joomla does. Settings that name a file, folder or address (feed paths, import URLs) need a Super User, and a feed file must be .xml, .json, .csv, .txt or .log. More secrets are masked (an "App ID" that is an API key, password peppers), and Joomla's own plugin-save events (User Actions Log) run.
  - `set_hikashop_config` no longer changes HikaShop's list of sample-data records, which `delete_hikashop_sample_data` deletes.
  - `clear_hikashop_order_history_data` asks for `confirm: true`; `send_hikashop_order_email` notes in the order's history who was e-mailed.
  - `import_hikashop_csv` checks image and file names the way a CSV reader sees them, whatever the separator.
  - A zone's namekey can't be only digits (HikaShop would read it as a zone id), and HikaShop's "default" CSS files are protected whatever the case of the name.
- 🐛 `save_hikashop_zone`'s description no longer asks for `zone_namekey` on a new zone (HikaShop makes it).
- Tested on HikaShop Starter 6.8.5 and Business 6.8.5 (Joomla 6.2), as a Super User, an Administrator and a Manager.

## 🐛 Version 1.0.3 (December 15, 2026)

- 🐛 **Lists are saved the way HikaShop's own forms save them.** Until now these were stored as JSON, which HikaShop doesn't read, so the setting had no effect:
  - a payment method's currencies (`payment_currency` → `,1,2,`), its shipping methods (`payment_shipping_methods`, one per line, each `<type>_<id>`) and its images (image names only), and a shipping method's currencies and images;
  - a tax rule's zones (`zone_namekey` → `a,b`) and customer types (`taxation_type` → `,a,b,`); each zone name is checked as before, so `a<b` is refused instead of being cut to `a`;
  - multi-value custom fields (checkboxes, multiple dropdowns) → `red,blue`, each value cleaned as before.
- 🐛 An empty list (`[]`) now clears a discount's or coupon's product, category, user, zone and exclusion lists. Before, only `""` did.
- 🐛 A review's e-mail can be set to `0`, the value HikaShop itself stores when the reviewer gave none.
- 🐛 A shipping method (`<type>_<id>`, e.g. `manual_1`), an image name or a customer type that isn't exactly in HikaShop's format is refused with a message, instead of being trimmed into a different value. A list sent as one comma-separated string gets the same checks, and id lists take whole numbers only.
- 🐛 `check_hikashop_health` no longer reports a tax rule with several zones as pointing at a zone that doesn't exist.
- 🐛 A link that starts with `//` is no longer accepted as a page of your site.

## 🔒 Version 1.0.2 (December 14, 2026)

- 🔒 **Security release from a second independent review.**
- 🔒 **Every value is cleaned the way HikaShop's own forms clean it**, record by record (codes, names, units, keys, e-mail addresses and links included), for every account, Super Users too. Before, only text-like columns went through Joomla's text filters. Descriptions keep their HTML through Joomla's text filters, and the product description is also cleaned when HikaShop's "safe product description" option is on.
- 🔒 **`save_hikashop_field` checks a new field the way HikaShop's form does**: the table and field type from HikaShop's own lists, a column name of a-z, 0-9 and _ (starting with a letter, at most 50, not a reserved word, not a column that already exists), and the name and table can't change afterwards.
- 🔒 **`query_hikashop_table` never shows a cart's session id**, and carts and wish lists follow HikaShop's cart and wish list access levels.
- 🔒 **The Joomla group a buyer joins after buying a product** (`product_group_after_purchase`) can only be set by a Super User.
- 🔒 **Links** (product, badge, category canonical) take an http(s) address or a path on the site only.
- 🐛 **A currency's locale and a custom field's options are saved the way HikaShop saves them** (they were unreadable to HikaShop), and only the settings you give change.
- 🐛 **Creating a zone with `zone_namekey` is refused with an explanation**: HikaShop's save would change the existing zone with that name instead of creating one. HikaShop makes the name; change it afterwards if needed.
- 🐛 **Creating a tax rate with a name that already exists is refused** instead of silently overwriting that rate.

## 🔒 Version 1.0.1 (December 12, 2026)

- 🔒 **Security hardening from an independent review** (no High findings):
  - `query_hikashop_table` no longer lets an account without Configure ACL & Options compare or sort on columns that are masked in its output (settings, keys, tokens), masks HikaShop's log and order-history data as `list_hikashop_logs` does, and hides reviewers' e-mail and IP from accounts that can't manage users, like the review tools.
  - The list tools no longer sort on secret or settings columns unless `reveal` is allowed.
  - Creating, changing or deleting **payment and shipping methods** now needs Configure ACL & Options on HikaShop (reading them still needs Access Administration Interface), because a changed method decides where the shop's money goes.
  - `set_hikashop_config`: settings about uploads, file folders and Joomla user groups can be changed by a Super User only, and a key that differs from an existing one only in upper / lower case is refused (the protected keys are checked without case too).
  - `add_hikashop_product_file` refuses PHP and other server scripts, HTML pages and server settings files (and SVG downloads) itself, whatever HikaShop's allowed-extension settings say, on every part of the file name; names with control characters or a trailing space or dot are refused too.
  - Names, titles, descriptions, review texts and answers, withdrawal reasons, order notes, status comments and HikaShop custom fields (products, categories, orders, customers, addresses) now go through Joomla's text filters for the account the AI acts for, like Joomla's own editors.
  - More payment-plugin secret names are masked (`sha_in` / `sha_out`, `md5`, `shared`, `hmac`), so is any payment or shipping setting the plugin itself labels as a password, key or secret, and short secrets no longer show their last 4 characters.
  - Deleting orders or customers also needs Joomla's Delete permission on HikaShop, and clearing the log by date or completely (it holds the payment notifications) needs Configure ACL & Options; HikaShop's own retention purge doesn't.
  - `list_hikashop_tables` shows only the names of the administrator-only tables (configuration, custom fields, mass actions, payment tokens) to accounts without Configure ACL & Options, and `get_hikashop_component_info` counts only what the account may see.
  - Image columns (such as a badge's image) take a file name only, never a path.
- 🐛 `save_hikashop_review` now says plainly that it changes and moderates existing reviews only: HikaShop 6.8.4's administrator can't create a review (its save refuses one without an id, and with id 0 fails after the insert), so asking for a new one is refused with that explanation instead of HikaShop's unclear error.
- 🐛 `save_hikashop_review` changes to the comment, rating or the shop's answer are saved again. HikaShop kept only the published flag unless the review's product was sent too, as its own edit form does; the add-on now sends it.

## 🚀 Version 1.0.0 (December 11, 2026)

- 🚀 **New free add-on: 100 tools for HikaShop** (built against HikaShop Business 6.8.4, for Starter, Essential and Business):
  - **Products:** list, read everything, create, change any column (custom fields too), prices per currency and quantity (Business: per group, user, zone and dates), categories, related products, options and bundles, images and downloadable files, trash, restore and delete.
  - **Variants:** attach or detach characteristics, generate the combinations, choose the default variant, delete variants; each variant is edited like a product.
  - **Orders:** list with filters, read everything (lines, addresses, customer, history), create an order for a customer (Orders → New), add, change or remove order lines, change the status the way the order screen does (history, stock, invoice number, optional customer mail), change addresses, customer or custom fields, add a history note, delete.
  - **Customers (also new ones for a Joomla user or a guest e-mail) and addresses**, **coupons and discounts**, **categories, manufacturers and tax categories**, **zones, currencies, tax rates and tax rules**, **payment and shipping methods** (their secret settings masked), **warehouses, badges, characteristics, order statuses, reviews, custom fields, withdrawal requests**.
  - **Sales report** by day, week, month, year, status, product, customer, payment, shipping, coupon or country, always per currency; **store health check**; **HikaShop's log**; **settings**; read-only **table queries**.
- 🔒 **HikaShop's own permissions in every tool:** Access Administration Interface on HikaShop for everything, Configure ACL & Options for its administrator-only screens (configuration, custom fields, mass actions), and on the Business edition HikaShop's access levels (view / manage / delete per area). Keys, passwords and tokens are masked; secret values can't be written back masked.
- 🔧 Writes go through HikaShop's own classes, so HikaShop's plugins see every change.
- 🐛 Deleting a customer's last default address (or the customer) no longer leaves an empty address row behind. HikaShop 6.8.4's own address delete inserts one when no other address can become the default; the add-on now clears that flag first, and only when no other address would take it over.
- 🐛 The tools that take no arguments (`get_hikashop_component_info`, `check_hikashop_health`, `complete_hikashop_install`) also work with MCP for J before 2.17.0.
- 🌍 **17 languages:** English plus Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish (AI-translated).
