# MCP for JCE — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.1.0 (December 2, 2026)

- ✨ **Change any JCE setting, not just read it.** New `set_jce_config` changes JCE's Options (help links, news feed, guest access, the profile group whitelist, and on Pro "replace media manager") and JCE's Global Configuration (HTML cleanup, doctype, entity encoding, editor CSS, compression, custom editor settings, and on Pro the fallback editor). Every value is checked against JCE's own form first. A dry run shows the change report without saving, and the caches are cleared after a save.
- ✨ **Security settings explain what they change.** Turning on editor profiles for visitors who aren't logged in lists the profiles they would get and whether those allow uploads. A new group whitelist lists every profile whose groups would stop matching.
- ✨ **Set the site's JCE download key.** `set_jce_config` puts the key on the JCE update site, where JCE 3 reads it. It's never shown back, only whether it's set.
- ✨ **JCE's permissions.** `get_jce_permissions` shows JCE's Permissions tab for every group, and `set_jce_permission` changes one permission for one group.
- ✨ **JCE MediaBox settings.** `get_jce_mediabox_config` and `set_jce_mediabox_config` cover JCE's Mediabox screen when the JCE MediaBox plugin is installed.
- ✨ **Guided setup.** `plan_jce_setup` asks who writes content, what they upload and where they edit, then proposes the profiles and settings and the exact steps to apply them, ending with a check of the result. It changes nothing itself, and only offers the steps the connected account is allowed to do.
- 🔒 **Each new tool follows JCE's own permissions** for the account the AI app acts for: Editor Global Configuration for the settings, plus Configure ACL & Options (or Options Only) for JCE's Options and the download key, Configure ACL & Options for permissions, and Mediabox for MediaBox.

- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.

## 🚀 Version 1.0.5 (November 24, 2026)

- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.
- 🔒 **Saving a hidden key back is refused.** set_jce_profile_params will not save the "[redacted]" placeholder the read tools show for an API key or password, so a read-then-write can no longer replace the real key with the placeholder.
- 🐛 **The Link plugin's "accesskey" option shows its real value.** It is the HTML accesskey attribute, not a credential, so the read tools no longer hide it.
- 🐛 **audit_jce_profiles and resolve_jce_profile_for stay available in read-only mode.** They only read, but were listed as write tools, so MCP for J's read-only mode hid them.
- 🔒 **Safer error messages.** get_jce_component_info no longer shows database details or server paths when the profiles table cannot be read.

## 🚀 Version 1.0.4 (November 5, 2026)

- 🔒 **No HTML in profile names, descriptions or component lists.** These were stored exactly as sent, and JCE's profile list prints a profile's name without escaping it, so a tag saved as a name would run in the browser of whoever opened that list. JCE's own save strips tags from these fields. `create_jce_profile`, `update_jce_profile`, `duplicate_jce_profile` and `set_jce_profile_assignment` now refuse them.
- 🔒 **Settings are encoded the way JCE encodes them.** `set_jce_profile_params` stored values as sent. It now encodes special characters as JCE's own save does, and the response lists the settings it changed.

## 🚀 Version 1.0.3 (November 4, 2026)

- 🔒 **Every tool now applies JCE's own permissions.** The AI can no longer do more than the Joomla account it acts for could do in JCE itself. Each tool needs JCE's Access Component permission, plus Editor Profiles for profile work or Editor Global Configuration for the settings read. Super Users pass as before. Before this, any account with MCP access could use every tool, including ones that change what an editor profile can upload.
- 🔒 **API keys in profile settings are masked.** `get_jce_profile`, `get_jce_profile_params` and the change report from `set_jce_profile_params` now show credential settings, such as the AI Assistant plugin's `apikey`, as `[redacted]`. They're still stored as set.
- 🐛 **Works with JCE 3.** JCE 3 moved its plugin list and manifests, so on JCE 3.0 `list_jce_plugins` came back empty, `get_jce_plugin` found nothing, and toolbar names were reported or refused as unknown. The tools now read both JCE 3's and JCE 2's locations.
- ⚠️ **Check this after updating if a non-Super User connects an AI app.** That account now needs those permissions in JCE's Options, on the Permissions tab, and gets a clear refusal until a Super User allows its group.
- 📄 **The package now includes LICENSE.txt.** 
- 📝 **Uses the core extension's current name.** The core installs as "CS MCP for J" (its Joomla Extensions Directory listing name) and shows as "MCP for J" in the Components menu; it was "MCP for Joomla". The install and update messages, and the plugin description where it names the core, now say so. No tool behaves differently.

## 🚀 Version 1.0.2 (October 20, 2026)

- 🏷️ **Renamed to "System - MCP for JCE"** in Extensions → Plugins (was "System - MCP for Joomla - JCE"). The new name follows the Joomla Extensions Directory's naming rules. Only the displayed name changes: the plugin's element, folder and update channel are the same, so updates keep working.
- 📄 **Every PHP file now carries a GPL licence notice** (GNU General Public License version 2 or later).
- 🧹 **Removed the non-standard `<php_minimum>` element from the manifest.** Joomla never read it from there. The minimum PHP version is still published by the update server, which is where Joomla checks it.
- No tool behaves differently.

## 🚀 Version 1.0.1 (October 9, 2026)

- 🔧 **Clears Joomla's caches after install** (the PSR-4 autoload map, opcache and Joomla's cache groups). A plugin installed after the autoload map was written is not in it, which could produce an HTTP 500 shortly after installing.
- 🛡️ **Never takes the site down when MCP for Joomla is missing.** Installed on a site without MCP for Joomla, the add-on no longer enables itself, and says plainly that nothing is broken and MCP for Joomla is needed. If it is enabled anyway, it stays inert instead of fataling every request, admin included.

## 🚀 Version 1.0.0 (September 3, 2026)

- 🚀 Initial release.
