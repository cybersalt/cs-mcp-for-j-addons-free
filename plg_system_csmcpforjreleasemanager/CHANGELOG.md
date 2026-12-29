# MCP for Cybersalt Release Manager — Changelog

## 🚀 Unreleased

- 📝 **`signup_url` says where it lives now.** `create_release_manager_package` and `update_release_manager_package` have set a package's sign-up URL since 1.12.0, and `get_release_manager_package` returns it. Its description no longer says the field is missing from Release Manager's package screen (it's there since Release Manager 1.15.0), and says that an empty value means Release Manager's Default Sign-Up URL from its Options. No tool behaves differently.

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.15.0 (December 1, 2026)

- ✨ **Covers the rest of Release Manager's admin: 11 new tools (28 in all).**
  - **Blacklist:** `list_release_manager_blacklist`, `get_release_manager_blacklist_entry`, `create_release_manager_blacklist_entry`, `update_release_manager_blacklist_entry` and `delete_release_manager_blacklist_entry` add, change, switch off and remove the domains and IP addresses Release Manager refuses. A domain must be a plain domain name (it also blocks its subdomains) and an IP a real address, so an entry that could never match isn't saved.
  - **Email templates:** `list_release_manager_email_templates`, `get_release_manager_email_template` and `update_release_manager_email_template` read and edit the notices Release Manager sends. The body is cleaned like its editor cleans it, the reply lists the `{placeholders}` a change removed, and, as in Release Manager, templates can't be added or deleted.
  - **Dashboard:** `get_release_manager_dashboard` returns the Dashboard's counts, the recent activity and whether your Release Manager is linked to its Cybersalt account. `set_release_manager_account_link` links, re-checks or unlinks that account, as the Dashboard's "Link your account" panel does.
  - **Client kit:** `build_release_manager_client_kit` builds a package's client kit (the files a developer adds to an extension so customers can link it to your store), returned as text instead of a zip. Nothing is saved.
  - **Safeguards:** the blacklist refuses top-level domains, public suffixes such as `co.uk` and private or reserved IP addresses (behind a proxy every customer can look like one of those), and asks for `confirm:true` before an entry blocks more than one existing site. Switching an email notice off and unlinking the account also need `confirm:true`, and a blank email body is refused.
  - They check Release Manager's own permissions like the rest: Create, Edit, Edit State and Delete for the blacklist and the templates, and "Configure ACL & Options" for the account link and the client kit, as on their screens. Release Manager's Options and Permissions are covered by MCP for J's own `get_component_params`, `set_component_params` and `set_component_permission`.
- 🏷️ **Renamed to "System - MCP for Release Manager"** in Extensions → Plugins (was "System - MCP for Cybersalt Release Manager"), the name on its product page and the Joomla Extensions Directory's length limit. The plugin's element and update channel are the same, so updates keep working.
- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.
- 🔧 **This add-on's tool areas now start with `releasemanager_`** (for example `releasemanager_packages`), so MCP for J's Tool access and `?categories=` no longer mix them up with other add-ons' areas of the same name. A Tool access rule or `?categories=` filter that used an old name needs the new one.

## 🚀 Version 1.14.0 (November 19, 2026)

- ✨ **The version tools can read and set a version's security level.** `create_release_manager_package_version` and `update_release_manager_package_version` take `security`, with the same choices as Release Manager's "Security release" list: 0 for none, 1 Low, 2 Medium, 3 High or 4 Critical. Anything else is refused. Left out of an update, the stored level is kept, and 0 clears it. `get_release_manager_package_version` and `list_release_manager_package_versions` return it with its name. Release Manager sends the level in the update XML, so Joomla shows a security badge on its Update screen. Needs Release Manager 1.17.0 or later.
- 🔒 **Tighter input checks.** The package and version tools now clean and check text, messages, links, file names and element names the way Release Manager's own edit screens do, and refuse values those screens would not accept. Nothing is saved when a value is refused.
- 🔒 **Package aliases are cleaned the way Joomla cleans every alias**, and the create tools return the element and file name as saved.

## 🚀 Version 1.13.0 (November 13, 2026)

- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.
- ✨ **Two new tools for Release Manager's rate limit bypasses.** `set_release_manager_rate_limit_bypass` lifts the hourly site-linking limits for one account (by email or Joomla user) for a number of hours or until a date, or ends a bypass now with `clear`. `list_release_manager_rate_limit_bypasses` shows the bypasses in force and the normal limits. Use them when an agency is adding an extension to many client sites at once. Changing a bypass that already exists needs Release Manager's Edit permission, and naming the account by `user_id` needs access to Users. They need Release Manager 1.18.0 or later, and say so on an older one.

## 🚀 Version 1.12.0 (November 5, 2026)

- 🔒 **Security: the tools now check Release Manager's own permissions.** Before this, any account allowed to use MCP for J's tools could read customer emails and installations, and any account with its write permission could change or delete packages, versions and installations, even with no access to Release Manager at all. Now every tool needs Release Manager's "Access Administration Interface" permission, the same rule as its own screens, and creating needs "Create", changing needs "Edit", changing a published state needs "Edit State", and deleting needs "Delete". If you use this add-on with an account that isn't a Super User, check it has these permissions.
- ✨ **The package tools can set every package field Release Manager has.** `create_release_manager_package` and `update_release_manager_package` now take the 13 fields added in Release Manager 1.9 to 1.13: the account link location (`relink_hint`), feed key, successor package, renewable groups and their message, site limits by group, licence family, the over-the-limit message, the update XML, download and sign-up URLs, the catalog slug and the catalog metadata. Before, `get_release_manager_package` showed them but the write tools ignored them and still answered "ok". They're checked the way Release Manager's own edit screen checks them: a feed key must be unique, a successor must be another existing package, user groups must exist, URLs must be http(s), the catalog metadata must be a JSON object, and the messages are cleaned the same way. On a site whose Release Manager is older than a field, the field is skipped and listed instead of failing the call.
- 🐛 **Changing only `install_limit` no longer deletes the per-group site limits.** Release Manager's save treats a form without the site-limits table as "every row removed", so an update that only set `install_limit` emptied the limits for every group. The stored limits are now sent back with it.
- 🔍 **Every field a package tool sets is read back from the database**, and anything stored differently from what was sent is reported. Clearing the catalog slug works too: Release Manager's own save leaves the old slug in place when it's emptied, so the tool clears it.
- 📝 **Uses the core extension's current name.** The core installs as "CS MCP for J" (its Joomla Extensions Directory listing name) and shows as "MCP for J" in the Components menu; it was "MCP for Joomla". The install and update messages, and the plugin description where it names the core, now say so. No tool behaves differently.

## 🚀 Version 1.11.3 (October 20, 2026)

- 🏷️ **Renamed to "System - MCP for Cybersalt Release Manager"** in Extensions → Plugins (was "System - MCP for Joomla - Cybersalt Release Manager add-on"). The new name follows the Joomla Extensions Directory's naming rules. Only the displayed name changes: the plugin's element, folder and update channel are the same, so updates keep working.
- 📄 **Every PHP file now carries a GPL licence notice** (GNU General Public License version 2 or later).
- No tool behaves differently.

## 🚀 Version 1.11.2 (October 19, 2026)

- 🐛 **`create_release_manager_package_version` now really computes `sha256` when you leave it out**, as its description always said. It used to store an empty checksum, because Release Manager only hashes files on its own upload screen, so the update feed served that version without a `<sha256>`. The tool now hashes the zip in the package's downloads folder, and refuses (creating nothing) if the file is not there yet.
- 🐛 **`update_release_manager_package_version` re-computes `sha256` when you change `filename`** without supplying a new checksum, instead of leaving the old file's checksum in place, which would make Joomla reject the download.
- 🛡️ Both tools reject a malformed `sha256` or a `filename` with folders in it, and re-read the stored checksum after saving.

## 🚀 Version 1.11.1 (October 9, 2026)

- 🔧 **Clears Joomla's caches after install** (the PSR-4 autoload map, opcache and Joomla's cache groups). A plugin installed after the autoload map was written is not in it, which could produce an HTTP 500 shortly after installing.
- 🛡️ **Never takes the site down when MCP for Joomla is missing.** Installed on a site without MCP for Joomla, the add-on no longer enables itself, and says plainly that nothing is broken and MCP for Joomla is needed. If it is enabled anyway, it stays inert instead of fataling every request, admin included.

## 🚀 Version 1.11.0 (September 13, 2026)

- 📝 Version number realigned with the version already published (1.1.0 had been released as 1.11.0). No code change.

## 🚀 Version 1.1.0 (September 13, 2026)

- Installation get/update/delete tools.

## 🚀 Version 1.0.1 (June 18, 2026)

- Post-install confirmation message.

## 🚀 Version 1.0.0 (June 18, 2026)

- 🚀 Initial release (split out of MCP for Joomla).
