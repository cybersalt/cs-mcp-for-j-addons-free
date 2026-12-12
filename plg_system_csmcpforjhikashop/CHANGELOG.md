# MCP for HikaShop — Changelog

`plg_system_csmcpforjhikashop`. Versions are independent of every other add-on
in this repo and of cs-mcp-for-j core — see the repo README for why.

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
