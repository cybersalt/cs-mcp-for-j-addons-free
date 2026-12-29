# MCP for Convert Forms — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.6 (December 3, 2026)

- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.
- 🔧 **This add-on's tool areas now start with `convertforms_`** (for example `convertforms_reports`), so MCP for J's Tool access and `?categories=` no longer mix them up with other add-ons' areas of the same name. A Tool access rule or `?categories=` filter that used an old name needs the new one.
- 🔒 **Submission edits can't change uploaded files.** `update_convertforms_submission` now refuses File Upload and Signature fields. Only Convert Forms' own upload may set them, as in its own submission editor.
- 🔒 **Submission edits go through each field's input filter,** as Convert Forms' own editor saves them: safe HTML unless the field says otherwise, and raw HTML only for a Super User.
- 🔒 **Email attachments: only uploaded files unless you're a Super User.** Through the task tools, an email task can attach a File Upload Smart Tag (such as `{field.upload}`) or a file in `media/com_convertforms/uploads`; only a Super User may attach other files from the server.
- 🔒 **Publishing a form needs Edit State.** Changing a form's state with `update_convertforms_form`, publishing a copy, or creating a form that's published now needs Convert Forms' "Edit State", as `set_convertforms_form_state` already did. Without it, a new form starts unpublished.
- 🔒 **More secrets hidden in task replies:** webhook header tokens (such as Authorization) and secret-looking parameters in a URL are shown masked. Sending the masked value back keeps the stored one.
- 🔧 **Won't install on PHP older than 8.2,** with Joomla's own message, instead of installing and then failing. MCP for J itself already needs PHP 8.2.
- 🐛 **A duplicated form starts unpublished,** as `duplicate_convertforms_form` says. Convert Forms' copy kept the original form's state, so copying a published form put the copy live straight away. Pass `publish: true` to publish it (needs Edit State).
- ✅ **Tested with Convert Forms Pro 5.2.7** on Joomla 5.4 and 6.1, with MCP for J 2.16.0.

## 🚀 Version 1.0.5 (November 17, 2026)

- 📝 **Uses the core extension's current name.** The core installs as "CS MCP for J" (its Joomla Extensions Directory listing name) and shows as "MCP for J" in the Components menu; it was "MCP for Joomla". The install and update messages, and the plugin description where it names the core, now say so. No tool behaves differently.
- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.
- 🐛 **Forms made with `create_convertforms_form` and `add_convertforms_form_field` now look the same as forms made in Convert Forms' own editor.** Each field starts from the editor's settings for its type, so labels show, the submit button has its size and colours, headings get their heading tag, and the text of an HTML field is kept. The form also gets the editor's design settings, so it no longer has a black border. (GitHub issue #14)
- 🐛 **New fields are optional unless you ask for required.** Before, a field sent without `required` looked optional but was checked as required when the form was submitted.
- ✨ **Easier field settings.** An HTML field takes its content as `text`, `html` or `value`; a submit button takes its words as `text` or `label`; a heading takes its tag as `heading_type` (h1 to h6) or `level`.
- 🔧 **`update_convertforms_form_field` repairs older fields.** It adds any of the editor's settings that a field is missing, so a field made by an earlier version renders properly once it is edited.
- ✨ **`list_convertforms_field_types` with `type` now shows the editor's settings for that type.**
- 🔒 **Tighter permission checks.** Each tool now also needs the matching permission in Convert Forms itself, as its own screens do.
- 🔒 **Only a Super User can add or change PHP code through these tools** (a form's PHP Scripts, and the PHP task in Convert Forms Pro). Removing code is still allowed.
- 🔒 **Task settings that look like passwords, tokens or keys are hidden** in task results, unless someone with Convert Forms' Options permission asks to see them.
- 🐛 **Deleting a disabled email task no longer asks for confirmation.** The warning about a form losing its last email notification now counts only tasks that are switched on.
- ✅ **Tested with Convert Forms 5.2.7**, Free and Pro, on Joomla 5.4 and 6.1.
- 📦 The package now includes `LICENSE.txt`.

## 🚀 Version 1.0.4 (October 20, 2026)

- 🏷️ **Renamed to "System - MCP for Convert Forms"** in Extensions → Plugins (was "System - MCP for Joomla: Convert Forms Free add-on"). The new name follows the Joomla Extensions Directory's naming rules. Only the displayed name changes: the plugin's element, folder and update channel are the same, so updates keep working.
- 📄 **Every PHP file now carries a GPL licence notice** (GNU General Public License version 2 or later).
- 🧹 **Removed the non-standard `<php_minimum>` element from the manifest.** Joomla never read it from there. The minimum PHP version is still published by the update server, which is where Joomla checks it.
- No tool behaves differently.

## 🚀 Version 1.0.3 (October 19, 2026)

- 🐛 **`list_convertforms_tasks` works on MariaDB and MySQL 8.** It selected the `trigger` column without quoting it, and `trigger` is a reserved word, so every call failed with an SQL syntax error. All column lists in the add-on are now quoted. (GitHub issue #4)
- 🐛 **`update_convertforms_task` no longer reports a change it did not make.** After saving, it re-reads the task from the database and checks every requested change against the stored row; if any did not land, the call fails and names it. The response now shows the stored values rather than echoing the request back.
- 🐛 **`update_convertforms_task` refuses argument names it does not know** instead of silently ignoring them. Passing `state` (the column name `get_convertforms_task` returns) used to be dropped without a word while the call reported success; `state` is now accepted as an alias for `enabled`.

## 🚀 Version 1.0.2 (October 9, 2026)

- 🔧 **Clears Joomla's caches after install** (the PSR-4 autoload map, opcache and Joomla's cache groups). A plugin installed after the autoload map was written is not in it, which could produce an HTTP 500 shortly after installing.
- 🛡️ **Never takes the site down when MCP for Joomla is missing.** Installed on a site without MCP for Joomla, the add-on no longer enables itself, and says plainly that nothing is broken and MCP for Joomla is needed. If it is enabled anyway, it stays inert instead of fataling every request, admin included.

## 🚀 Version 1.0.1 (September 3, 2026)

- 📦 Declares **PHP 8.2** as the minimum, since the add-on uses trait constants.

## 🚀 Version 1.0.0 (August 19, 2026)

- 🚀 Initial release.
