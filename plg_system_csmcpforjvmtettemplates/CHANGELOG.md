# MCP for VMT + ET Templates — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.1.0 (December 15, 2026)

- ✨ **New: `export_vmtet_template_settings`.** Your AI app can now save a template style's design as the same settings file the template's **Export settings** button makes: colours, layout choices, sizes and on/off switches. Keep it as a backup, or use it to copy a design to another style or another site with the same template. Text, links, IDs, pictures and code (custom CSS, head and footer code) are never in the file.
- ✨ **New: `import_vmtet_template_settings`.** Puts a settings file into a style, with the same checks as the template's **Import settings** box: the file must be for the same template, and only choices the setting offers, switches, colours and plain numbers are taken. Anything else is listed as not imported, with the reason. It shows what will change (Now → After) and saves nothing until you ask it to; then it saves only the settings that change and leaves every other setting as it was. It needs Edit permission on Templates, like the style edit screen, and each save shows in Joomla's User Actions Log.
- 🔧 **Works on every VMT and ET template,** including ones whose installed copy doesn't have the Export / Import Settings tab yet: the rules come from each template's own settings list.
- 🔧 **Changes made with `set_vmtet_template_params` now show on the site straight away when Joomla's caching is on.** It now clears Joomla's template caches after saving, as Joomla's own Save does, and each save shows in Joomla's User Actions Log.

## 🚀 Version 1.0.5 (December 4, 2026)

- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.

## 🚀 Version 1.0.4 (November 27, 2026)

- 🆓 **Free, and now says so everywhere.** This add-on is a free download for anyone running a VMT or ET template: buying the template is what pays for it. A note in the plugin's source still called it a paid add-on that needed a Cybersalt Pro membership. That note is corrected.
- 📦 **Its source now lives in the public [cs-mcp-for-j-addons-free](https://github.com/cybersalt/cs-mcp-for-j-addons-free) repository** with the other free add-ons, so the GPL source is there for anyone to read.
- No tool behaves differently. The plugin's element, folder and update channel are the same, so updates keep working.

## 🚀 Version 1.0.3 (November 24, 2026)

- 📝 **Uses the core extension's current name.** The core installs as "CS MCP for J" (its Joomla Extensions Directory listing name) and shows as "MCP for J" in the Components menu; it was "MCP for Joomla". The install and update messages, and the plugin description where it names the core, now say so. The "could not enable itself" warning now names the plugin "System - MCP for VMT + ET Templates". No tool behaves differently.
- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.
- 🔒 **Tighter permission checks.** Each tool now also needs the matching permission in Joomla's template manager, as its own screens do. Browsing, reading and writing template files and overrides is for Super Users only, as it is in Joomla. Changing style options needs Edit permission on Templates. For other accounts, `check_vmtet_health` skips the override check and says so.
- 🔒 **Tighter file safety.** The file and override tools stay inside the template folder and write template files only.
- 🔧 **`diff_vmtet_override` is now marked read-only,** so it stays available when MCP for J runs in read-only mode.
- 🔒 **Style options follow Joomla's own field filters.** This applies to accounts that aren't Super Users.

## 🚀 Version 1.0.2 (October 20, 2026)

- 🏷️ **Renamed to "System - MCP for VMT + ET Templates"** in Extensions → Plugins (was "System - MCP for Joomla: VMT and ET templates add-on"). The new name follows the Joomla Extensions Directory's naming rules. Only the displayed name changes: the plugin's element, folder and update channel are the same, so updates keep working.
- 📄 **Every PHP file now carries a GPL licence notice** (GNU General Public License version 2 or later).
- 🧹 **Removed the non-standard `<php_minimum>` element from the manifest.** Joomla never read it from there. The minimum PHP version is still published by the update server, which is where Joomla checks it.
- 🧹 `write_vmtet_template_file`'s PHP syntax check no longer switches `error_reporting` off and on around the tokeniser. The `@` on the call already silences its warnings, and a parse error is still caught and reported exactly as before.
- No tool behaves differently.

## 🚀 Version 1.0.1 (October 9, 2026)

- 🔧 **Clears Joomla's caches after install** (the PSR-4 autoload map, opcache and Joomla's cache groups). A plugin installed after the autoload map was written is not in it, which could produce an HTTP 500 shortly after installing.
- 🛡️ **Never takes the site down when MCP for Joomla is missing.** Installed on a site without MCP for Joomla, the add-on no longer enables itself, and says plainly that nothing is broken and MCP for Joomla is needed. If it is enabled anyway, it stays inert instead of fataling every request, admin included.

## 🚀 Version 1.0.0 (September 3, 2026)

- 🚀 Initial release.
