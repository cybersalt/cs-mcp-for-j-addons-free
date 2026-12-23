# MCP for Cookies Policy Notification Bar — Changelog

## 🚀 Version 1.0.6 (December 22, 2026)

- 🔧 **Works with Cookies Policy Notification Bar 5.1.7, where an empty category list shows no categories.** Older versions show four sample categories instead, so `delete_cpnb_category` refused to delete the last one. On 5.1.7 and later it now does with `force: true`, and `list_cpnb_categories`, `check_cpnb_health` and `check_cpnb_frontend` say what your version shows.
- 🔧 **Clearer about cookie-blocking rules.** `delete_cpnb_category`, `update_cpnb_category` and `check_cpnb_health` now say what happens to a category's blocking rules when the category is deleted or switched off.
- 🔧 A category's rule count no longer includes the sample blocking rules that come with Cookies Policy Notification Bar, which do nothing until you save them.

## 🔒 Version 1.0.5 (December 22, 2026)

Security release. Updating is recommended.

- 🔒 **Security hardening of `check_cpnb_frontend`.** When the site has a Live Site URL it fetches from that address. When it has none, it always fetches from this server itself, on the standard port of the http or https connection the AI app's request really came in on, so the web server answers with the same site the AI app is connected to. Pages must be inside the site's own folder, server status pages are never fetched, redirects are followed only within the site (at most 3, and between http and https only with a Live Site URL), a redirect away from the site is reported without a private address, and one page check runs at a time with a 20-second limit (default 15). Found in our own security review.
  - ⚠️ Without a Live Site URL the page is fetched from this server directly, not through a CDN, load balancer or proxy. So the check now asks for the Live Site URL on a site behind a proxy on the same server (such as nginx in front of Apache), behind a load balancer or a CDN such as Cloudflare, on a non-standard port, or reached by IP address, and when the fetch fails with a certificate or connection error (common with a Cloudflare Origin CA certificate or Flexible SSL). Then the page is fetched through that address, as before. It also needs libcurl 7.49 or later and a writable temp folder.
- 📝 **Where to set the Live Site URL.** The messages said "Global Configuration", but Joomla 4 and later have no field for it there: it is `$live_site` in the site's `configuration.php`, e.g. `public $live_site = 'https://www.example.com';`.
- 🔧 **A path with spaces, backslashes or control characters is refused** with a clear message (percent-encode them), and a redirect to an address that is not valid UTF-8 no longer breaks the answer.

## 🚀 Version 1.0.4 (December 18, 2026)

Security release, from an independent review of every tool. Updating is recommended.

- 🔒 **Texts, categories and cookie declarations are checked before they are saved.** Before, they were stored as given, so an account allowed into Cookies Policy Notification Bar could put a script on every page. Now the message, the custom text and the descriptions of categories and declarations go through Joomla's Text Filters for the account the AI app uses, as in Joomla's own editors, after any encoded characters are decoded. Button labels, alert texts and the names of categories and declarations are plain text: no HTML and no double quotes. Cookies Policy Notification Bar decodes the message and the main button labels like a web address, so a % there must be part of a valid encoded character (as in a link to a page with a Cyrillic or Greek address); "50%" would make the bar disappear and is refused. The response says when a filter changed something.
- 🔒 **Links and formatted settings are checked.** The "More info" link must be an http(s), mailto: or tel: link or a path on this site, including after encoded characters are decoded. The consent cookie names, button class names, the bar height, the Cookies Manager icon path, its hash link and the shortcode tag must match their format, and switches and choices must be one of their real values.
- 🔒 **Custom JavaScript and CSS need a Super User.** They are output on every page, so they now need a Super User account as well as `allow_custom_code: true`. Turning on consent by scrolling, or turning off cookie blocking (PRO), also needs a Super User, because both let scripts run without the visitor clicking anything.
- 🔒 **`check_cpnb_frontend` only reads this site.** It uses the Live Site URL from Global Configuration when one is set (recommended). Otherwise it no longer simply trusts the address of the incoming request: the page must be on this server's own name, address and port, private and cloud-metadata addresses are refused, and the connection is held to the address that was checked. Redirects that leave the site are reported instead of followed, the timeout stays between 3 and 60 seconds, at most 2 MB of the page is read, and a failed fetch no longer shows the server's own error text.
- 🔒 **Deleting a category or cookie declaration needs Edit.** Cookies Policy Notification Bar's own "Delete" permission is for consent logs, so the delete tools no longer use it. Locking a category that has script blocking rules (so visitors can't refuse it) needs a Super User, because those scripts would then run without consent.
- 🔧 **Two saves through these tools at once can no longer lose a change.** The settings are locked while they are saved, and a list change made from a copy that has changed in the meantime is refused with nothing written.
- 🔧 **Settings that would not fit are refused.** Joomla keeps all of this extension's settings in one database field of 65,535 bytes; a save that would go over it is refused instead of risking a cut-off value that loses every setting, and past 60,000 bytes only saves that don't make it bigger go through. One text is limited to 20,000 characters.
- 🔧 **Stricter arguments.** `enabled: "false"` now means off, a list where text is expected is refused, a position must be a whole number, a declaration can't be renamed to nothing, a misspelt argument is refused instead of ignored, and `en-gb` is accepted as `en-GB`.
- 🔧 **A save that was written but could not be confirmed now says so,** so an AI app reads the settings again instead of repeating it.
- 🧹 **Installing no longer empties other extensions' caches**, only the class map and opcache a new plugin needs. Joomla and PHP versions in `get_cpnb_component_info` are shown to Super Users only.

## 🚀 Version 1.0.3 (December 4, 2026)

- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.

## 🚀 Version 1.0.2 (November 24, 2026)

- 📝 **Uses the core extension's current name.** The core installs as "CS MCP for J" (its Joomla Extensions Directory listing name) and shows as "MCP for J" in the Components menu; it was "MCP for Joomla". The install and update messages, and the plugin description where it names the core, now say so. No tool behaves differently.
- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.
- 🔒 **Tighter permission checks.** Changes now also need the matching Joomla permission on Cookies Policy Notification Bar: Create, Edit or Delete for categories, cookie declarations and texts, and Configure ACL & Options for the settings. Reading still needs Access Administration Interface. A Super User is not affected.

## 🚀 Version 1.0.1 (October 20, 2026)

- 🏷️ **Renamed to "System - MCP for Cookies Policy Notification Bar"** in Extensions → Plugins (was "System - MCP for Joomla: Cookies Policy Notification Bar add-on"). The new name follows the Joomla Extensions Directory's naming rules. Only the displayed name changes: the plugin's element, folder and update channel are the same, so updates keep working.
- 📄 **Every PHP file now carries a GPL licence notice** (GNU General Public License version 2 or later).
- 🧹 **Removed the non-standard `<php_minimum>` element from the manifest.** Joomla never read it from there. The minimum PHP version is still published by the update server, which is where Joomla checks it.
- No tool behaves differently.

## 🚀 Version 1.0.0 (October 19, 2026)

First release. 14 tools for **Cookies Policy Notification Bar 5.x** (CPNB) by Web357, studied against
the 5.1.2 package and driven end-to-end on Joomla 6.2.0 / PHP 8.3. Free, and works with both the free
and PRO editions of CPNB.

### ✨ New

- **Diagnostics** — `get_cpnb_component_info`, `check_cpnb_health`, `check_cpnb_frontend`.
- **Configuration** — `get_cpnb_config`, `set_cpnb_config` (position, timers, overlay, colours,
  button order, consent-cookie names and lifetimes, Cookies Manager, menu visibility).
- **Cookie categories** — `list_cpnb_categories`, `create_cpnb_category`, `update_cpnb_category`,
  `delete_cpnb_category`.
- **Cookie declarations** — `list_cpnb_cookie_declarations`, `set_cpnb_cookie_declaration`,
  `delete_cpnb_cookie_declaration`.
- **Texts** (site default language) — `get_cpnb_texts`, `set_cpnb_texts`.

### 🏗 Architecture

- **Writes go through CPNB's own settings model**, so its validation rules and its cache purge
  (Joomla page cache, every cache group, JCH Optimize) apply, and every write is re-read from the
  database before it is reported.
- **The model is never allowed to read its own starting params.** It reads them through
  `PluginHelper::getPlugin()`, which returns nothing for a disabled plugin — so with the bar switched
  off, CPNB's own save of one key wipes every other setting. The tools inject the stored params
  themselves.
- **Unknown keys are refused**, because CPNB's model silently drops keys it has no rule for and reports
  success.
- **Lists are edited one row at a time.** CPNB replaces a subform (categories, declarations, button
  order) whole, so the tools read the full list, change one row, and write the full list back.
- **Pro capabilities are not unlocked here.** On the free build of CPNB, settings behind cookie
  blocking, consent logs and GeoIP targeting are refused, and texts can only be written for the site's
  default language. Dedicated tools for CPNB PRO capabilities ship in the Cybersalt Pro add-on.

### 📝 CPNB behaviour worth knowing

- Deleting every cookie category does not remove them from the site: CPNB falls back to four
  hard-coded sample categories. `delete_cpnb_category` refuses to remove the last one.
- Texts are stored per language tag (`header_message_en_GB`); the bar shows the visitor's language and
  falls back to the language-file default, not to another language's text.
- Only the first non-empty GeoIP list is evaluated, and none of them apply unless GeoIP is switched on.
- Uninstalling CPNB drops its consent-log table.
