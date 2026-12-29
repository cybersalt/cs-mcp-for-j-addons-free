# MCP for Community Builder — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.4 (December 4, 2026)

- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.
- 🐛 **Works on PHP 8.1.** The add-on no longer fails to load on PHP 8.1.
- 🐛 **`query_cb_table` stays available in read-only mode.** It only reads, and is now marked that way.
- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.

## 🚀 Version 1.0.3 (November 5, 2026)

- 🔒 **Community Builder's HTML filter now applies to member field values.** `update_cb_user_fields` stored values exactly as sent, skipping the filter CB runs when a member saves the form. Text, text area, name, web address and tag fields are now refused if they contain tags, HTML editor fields are cleaned the way CB cleans them, and the response says which fields changed.

## 🚀 Version 1.0.2 (November 4, 2026)

- 📄 **The package now includes LICENSE.txt.**
- 📝 **Uses the core extension's current name.** The core installs as "CS MCP for J" (its Joomla Extensions Directory listing name) and shows as "MCP for J" in the Components menu; it was "MCP for Joomla". The install and update messages, and the plugin description where it names the core, now say so. No tool behaves differently.

## 🚀 Version 1.0.1 (October 20, 2026)

- 🏷️ **Renamed to "System - MCP for Community Builder"** in Extensions → Plugins (was "System - MCP for Joomla: Community Builder add-on"). The new name follows the Joomla Extensions Directory's naming rules. Only the displayed name changes: the plugin's element, folder and update channel are the same, so updates keep working.
- 📄 **Every PHP file now carries a GPL licence notice** (GNU General Public License version 2 or later).
- 🧹 **Removed the non-standard `<php_minimum>` element from the manifest.** Joomla never read it from there. The minimum PHP version is still published by the update server, which is where Joomla checks it.
- No tool behaves differently.

## 🚀 Version 1.0.0 (October 19, 2026)

First release. 32 tools for **Community Builder** (`com_comprofiler`) by Joomlapolis. Studied
against **Community Builder 2.12.0** (2026-08-28) and driven end-to-end on Joomla 6.2.0 / PHP 8.3.
Free, because Community Builder is free; CB's paid add-ons (CB Paid Subscriptions, GroupJive,
CB Gallery and the rest) are not covered.

### ✨ New

- **Diagnostics** — `get_cb_component_info`, `check_cb_health`, `list_cb_tables`, `query_cb_table`.
- **Configuration** — `get_cb_registration_config` (the sign-up audit), `get_cb_config`,
  `set_cb_config`.
- **Members** — `list_cb_users`, `get_cb_user`, `update_cb_user_fields`,
  `list_cb_pending_registrations`.
- **Moderation** — `approve_cb_user` (approve or reject), `confirm_cb_user`, `set_cb_user_ban`,
  `set_cb_user_block`, `list_cb_user_reports`.
- **Fields** — `list_cb_fields`, `get_cb_field`, `list_cb_field_types`, `create_cb_field`,
  `update_cb_field`, `delete_cb_field`, `set_cb_field_values`.
- **Tabs** — `list_cb_tabs`, `get_cb_tab`, `create_cb_tab`, `update_cb_tab`, `delete_cb_tab`.
- **Community** — `list_cb_connections`, `list_cb_lists`, `list_cb_plugins`, `set_cb_plugin_state`.

### 🏗 Architecture

- **CB code runs inside a temporary AdministratorApplication.** Every CB email builds the
  `[CONFIRM]` link through `viewUrl()` → `CBframework::itemid()` → `getMenu()`, which throws under
  Joomla's API application (there is no `ApiMenu`). Left alone, approving a member would store the
  approval and unblock them, then die before the welcome email. Booting CB as its own back end
  (`getUi() == 2`) is also the context its moderation code is written for.
- **Every CB email is held back unless `send_email: true`.** A listener on CB's own
  `onBeforeSendMail` event (registered under CB Core, which cannot be unpublished) vetoes the send
  through the `$error` argument CB checks, and every attempted email is returned in the response
  as CB built it. Under the API application CB's `live_site` ends in `/api`, so `[SITEURL]` and the
  confirmation link would point into the REST API; the listener rewrites them to the site URL. A
  second listener on `onAfterSendEmailMSG` reports what the mailer actually returned.
- **Writes go through CB's table classes** (`UserTable`, `FieldTable`, `FieldValueTable`,
  `TabTable`, `PluginTable`) so CB's events fire and `#__users` / `#__comprofiler` stay in step;
  every write re-reads the rows and diffs them. Profile values are written with CB's narrow
  `UserTable::storeDatabaseValues()`, never the form save, which treats absent checkboxes as unchecked.
- **Configuration writes merge**: CB's Configuration save replaces the whole JSON blob, so
  `set_cb_config` re-reads it, validates each key against CB's own configuration form XML, merges,
  and stores through `PluginTable` so the name-style side effect still happens.

### 🐛 Vendor behaviour found and handled (CB 2.12.0, verified live)

- **Approving or confirming resets the password** when "Generate Registration Passwords" is on; only
  the welcome email carries the new one. The tools refuse unless `send_email` is true.
- **`[CONFIRM]` renders empty** whenever email confirmation is off (`cbNotification::_replaceVariables()`).
  `get_cb_registration_config` flags a Pending email that relies on it.
- **Deleting a field drops its column and every member's answer**, despite a comment in
  `FieldTable::delete()` saying the data is preserved. `delete_cb_field` demands `confirm_data_loss`.
- **The first CB save of a user created outside CB writes a stray activation code into Joomla's
  `#__users.activation`** (CB sees `confirmed` as NULL). `update_cb_user_fields` first creates the
  profile row the way CB's Synchronize Users does, so no code is minted.
- **A CB ban hides the profile but does not stop login**; `can_log_in` reflects CB's real login rules.
- Option lists are a replace-set and members store option *text*, so `set_cb_field_values` refuses
  to orphan members' answers unless told to.

### 🔒 Secrets

Never returned: `#__users` password / OTP / activation, `#__comprofiler.cbactivation` (masked in
returned email text too), registration IPs, CB password-field columns, CB plugin params, the
Joomlapolis install-from-web key and token, and cleartext passwords CB generates.
`#__comprofiler_sessions` and the private-message tables are refused outright.
