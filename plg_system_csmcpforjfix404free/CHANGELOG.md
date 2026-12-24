# MCP for Fix 404 Error Links: changelog

`plg_system_csmcpforjfix404free`. Versions are independent of every other
add-on in this repo and of MCP4J itself; see the repo README.

## 🚀 Version 1.0.0 (December 24, 2026)

20 tools for every feature of the free edition of Fix 404 Error Links. They
work with the free and the Pro edition. Built from and tested on version 3.0.9
on Joomla 6 and Joomla 5.

> **Fix 404 Error Links** comes from Web357 (web357.com), in a free and a Pro
> edition. This add-on does nothing without it: every tool then says so. The
> features that only the Pro edition has are in MCP for Fix 404 Error Links Pro.
>
> MCP for Fix 404 Error Links is not an official Web357 product, and it is not affiliated with or endorsed by Web357. For help with this add-on, please contact Cybersalt.

### ✨ New

- **Missing pages**: list and search the 404 log, by hits, date or code; delete chosen entries or empty the log.
- **Redirects**: list, search, read, add, change, publish, unpublish, order and delete them. A redirect can be made straight from a log entry, and can take that entry off the log.
- **Checks before saving**: a pattern that does not work, a duplicate, a redirect found to go round in circles, and one found to make more than 20 redirects in a row are refused. When a change takes the home page or a page in a menu, those pages are named and it needs a confirmation. That also goes for switching off, moving or deleting a redirect that kept another one away. A dry run shows the result without saving. On a site with several languages this covers the pages of each language. It looks at up to 5,000 menu items; when something was left out on a very large site, the answer says what.
- **Try an address**: see which redirect takes an address, where it leads step by step, and what happens when the page is missing.
- **CSV**: export the redirects, and import them after a preview. All rows are saved, or none. Every row found to take a live page is named by its line, however long the list is. Rows that say what is stored already are left alone, so an export of the site can always come back.
- **Joomla's own redirects**: copy them into Fix 404 Error Links after a preview. Entries that cannot be used are listed with the reason. When one replaces a redirect that is there already, its notes stay.
- **Dashboard and options**: totals, the most requested missing pages and the most used redirects; the logging and email notice options, as the site applies them.
- **Orientation and health**: `get_fix404_component_info` shows version, edition, plugins and permissions; `check_fix404_health` looks for plugins that are off, other extensions that get in the way, loops, duplicates, redirects to a menu item that is gone, and a page for all missing pages that is itself missing, as far as that can be seen without opening it.

### 🔒 Security

- Every tool needs access to Fix 404 Error Links in the administrator, and the Create, Edit, Edit State or Delete permission of that component for changes. On top of that come MCP4J's own Use and Write permissions.
- Publishing and unpublishing need the Edit State permission everywhere, also while adding or importing. Without it new redirects come in as unpublished.
- Deleting and emptying need a confirmation that names what goes.
- Where a redirect or an option leads to a menu item the account has no access to, the answers do not show the address of that page.
- The licence key is never shown, only whether one is set.
- Addresses in the log were typed by visitors; every answer marks them as data.
