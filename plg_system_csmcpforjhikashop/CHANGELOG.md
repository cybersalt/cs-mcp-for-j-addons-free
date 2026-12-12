# MCP for HikaShop — Changelog

`plg_system_csmcpforjhikashop`. Versions are independent of every other add-on
in this repo and of cs-mcp-for-j core — see the repo README for why.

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
