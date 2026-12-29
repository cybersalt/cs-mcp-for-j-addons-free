# MCP for FlexBanners — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.3 (December 4, 2026)

- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.
- 🔧 **Number formatting is set when a tool runs, not when the tools are listed.** Click-through rates still come back without long float tails, and the add-on no longer changes that PHP setting for MCP for J's other tools on a request that never uses this add-on.

## 🚀 Version 1.0.2 (November 24, 2026)

- 📝 **Uses the core extension's current name.** The core installs as "CS MCP for J" (its Joomla Extensions Directory listing name) and shows as "MCP for J" in the Components menu; it was "MCP for Joomla". The install and update messages, and the plugin description where it names the core, now say so. No tool behaves differently.
- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.
- 🔒 **Tighter permission checks.** `update_flexbanners_module` now also follows the permissions set on the module itself, as Joomla's Modules screen does.
- 🔧 **`query_flexbanners_table` now counts as a read.** It shows up, and works, when MCP for J is in read-only mode.
- 🔒 **Publishing needs Edit State.** Without it, a new banner or location module starts unpublished, and publishing or unpublishing a client or size is refused. Module header and footer text goes through Joomla's text filters.

## 🚀 Version 1.0.1 (October 20, 2026)

- 🏷️ **Renamed to "System - MCP for FlexBanners"** in Extensions → Plugins (was "System - MCP for Joomla: FlexBanners add-on"). The new name follows the Joomla Extensions Directory's naming rules. Only the displayed name changes: the plugin's element, folder and update channel are the same, so updates keep working.
- 📄 **Every PHP file now carries a GPL licence notice** (GNU General Public License version 2 or later).
- 🧹 **Removed the non-standard `<php_minimum>` element from the manifest.** Joomla never read it from there. The minimum PHP version is still published by the update server, which is where Joomla checks it.
- No tool behaves differently.

## 🚀 Version 1.0.0 (October 19, 2026)

First release. 26 tools for **FlexBanners** (`com_flexbanners` + `mod_flexbanners`) by Inch Hosting.
Studied against **FlexBanners 5.1.10** and checked against **6.0.05** (same schema, different module
behaviour). Driven end-to-end on Joomla 6.2.0 / PHP 8.3, including banners rendering, rotating and
counting clicks on the front end.

### ✨ New

- **Diagnostics** — `check_flexbanners_health`, `query_flexbanners_table`.
- **Locations (ad groups)** — `list_flexbanners_locations`, `create_flexbanners_location`,
  `update_flexbanners_location`, `delete_flexbanners_location`.
- **Modules** — `create_flexbanners_location_module` (a new location and a cloned `mod_flexbanners`
  module in ONE call: "add another row of ads"), `list_flexbanners_modules`, `update_flexbanners_module`.
- **Banners** — `list_flexbanners`, `get_flexbanner`, `create_flexbanner`, `update_flexbanner`,
  `set_flexbanner_state`, `reset_flexbanner_counters`, `delete_flexbanner`.
- **Click-through links** — `list_flexbanners_links`, `create_flexbanners_link`, `update_flexbanners_link`.
- **Clients** — `list_flexbanners_clients`, `create_flexbanners_client`, `update_flexbanners_client`.
- **Size presets** — `list_flexbanners_sizes`, `create_flexbanners_size`, `update_flexbanners_size`.
- **Reports** — `get_flexbanners_stats` (impressions, clicks and CTR per banner, location and client).

### 🏗 Architecture

- **Every banner tool explains whether the banner will actually show**, using the same rules as
  `mod_flexbanners`: published and not finished, an existing size and category (both INNER JOINed),
  a category visitors can see, language `*` or the site default, and a published, positioned module
  showing its location. When it will not show, it says exactly why.
- **Writes are targeted SQL of the named columns.** FlexBanners' own banner `save()` cannot be driven
  from outside its admin form: it reads the request, mis-keys category/article restrictions, always
  clears "finished", and turns a category id it does not recognise into a new category.
- **Module rows go through Joomla's own module model** (asset, menu assignment, cache), and module
  settings are changed by rewriting only the named params, so position and menu assignment are never
  touched.
- **Free**, because FlexBanners is free.

### 📝 FlexBanners behaviour worth knowing

- **On Joomla 6, FlexBanners (5.1.10 and 6.0.05) needs the "Behaviour - Backward Compatibility 6"
  plugin.** Without it the component dies silently on load and the module fails with
  `Class "JRoute" not found`; any page showing a banner breaks. `check_flexbanners_health` detects
  both. These MCP tools are unaffected because they never boot the component.
- One module shows one location, so several rows of ads means several locations and several modules.
- 5.1.x never enforces end dates or impression/click limits. 6.x enforces them on every page view, and
  also re-publishes any unfinished banner whose start date has passed.
- The language test uses the site's default language, not the language of the page.
- Clicks are counted for every request, bots included; only impressions are bot-filtered.
- There is no per-day statistics table: the counters are lifetime totals.
- A size preset's "max file size" is stored but never enforced.
- Article restrictions saved in the FlexBanners admin are stored as article id 0 and never work;
  `update_flexbanner` writes them correctly.

### 📦 Build

- Requires PHP 8.2+ and MCP for Joomla. Installs disabled, with an explanation, when MCP for Joomla
  is not present, and clears Joomla's caches after install.
