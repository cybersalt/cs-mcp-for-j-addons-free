# MCP for jDownloads — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.3 (December 4, 2026)

- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.

## 🚀 Version 1.0.2 (November 24, 2026)

- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.
- 🔒 **No server paths in replies.** The upload folder and category folders are shown as `[site root]/…`, in results and in error messages.
- 💬 **Clearer permission messages** when editing a category or changing a download's state without the right permission.
- 🔧 **`query_jdownloads_table` is now marked read-only,** so it stays available when MCP for J runs in read-only mode.
- 🔒 **Publish dates need Edit State.** `update_jdownloads_download` asks for it when the publish or unpublish date changes.

## 🚀 Version 1.0.1 (November 4, 2026)

- 🔒 **Joomla's text filters now apply.** Descriptions and changelogs were stored exactly as sent, so an account whose text filters forbid scripts could put one on a public download page. jDownloads' own form filters these fields. The tools now do the same for download descriptions, long descriptions and changelogs and for category descriptions, and the response says which fields changed.
- 🔒 **No HTML in plain-text fields.** Titles, versions, authors, notes and the meta fields are refused if they contain tags, because jDownloads' form strips tags from them too.
- 🔒 **Reading the permission matrix needs Configure ACL & Options.** `list_jdownloads_permissions` was open to anyone with Access Administration Interface. jDownloads shows those tabs only to accounts with Configure ACL & Options.
- 📝 **Refusals name the permission that's missing,** and where a Super User can grant it.
- 📄 **The package now includes LICENSE.txt.**

## 🚀 Version 1.0.0 (October 29, 2026)

First release. 17 tools for **jDownloads** (`com_jdownloads`) by Arno Betz. Studied against
**jDownloads 4.1.7 Stable**, the current release for Joomla 4, 5 and 6. Driven end-to-end on Joomla 6.2.0 /
PHP 8.3, including files downloaded from the front end and the download counter checked afterwards.

### ✨ New

- **Diagnostics** — `check_jdownloads_health` (database against disk), `query_jdownloads_table`.
- **Categories** — `list_jdownloads_categories`, `get_jdownloads_category`, `create_jdownloads_category`,
  `update_jdownloads_category` (rename and move included, folder and all).
- **Downloads** — `list_jdownloads_downloads`, `get_jdownloads_download`, `create_jdownloads_download`,
  `update_jdownloads_download`, `set_jdownloads_download_state`, `delete_jdownloads_download`.
- **Files** — `attach_jdownloads_file`, `list_jdownloads_unassigned_files`.
- **Read-only lookups** — `list_jdownloads_licenses`, `list_jdownloads_groups` (user-group download and upload
  limits), `list_jdownloads_permissions` (effective permissions per user group).

### 🏗 Architecture

- **Every category is also a folder on disk.** Creating, renaming and moving a category checks the disk before
  anything is written and verifies the database against the disk afterwards. A move is one rename of the folder,
  so everything below it moves intact.
- **New categories go through jDownloads' own category model.** Edits use its category table for the nested set
  and permissions, because its save routine works out the old folder from hidden form fields.
- **Downloads are written through jDownloads' own table, field by field.** Its admin save cannot be used from
  outside its form: there it blanks the author and URL fields, deletes the screenshots and resets permissions.
- **Partial updates keep everything you did not send:** tags, custom field values, permission rules, the
  download counter, checksums and screenshots. Tags, custom field values, permission rules and the counter were
  checked in the database after live edits.
- **Files are attached only from inside the jDownloads upload folder.** No other path, no `..`, no symbolic links,
  no file type jDownloads' upload settings block, and never a server-executable type.
- **Nothing sends email.** jDownloads' own notifications fire on front-end downloads and uploads, never on these
  tools.
- **Free**, because jDownloads is free.

### 📝 jDownloads behaviour worth knowing

- **jDownloads has no trash.** Its delete is final and removes the file too. `delete_jdownloads_download` wants the
  download unpublished first and keeps the file unless you ask.
- **Publishing or unpublishing a category applies to the whole branch below it**, and jDownloads will not publish a
  category whose folder is missing or whose parent is unpublished.
- **A new subcategory always gets its parent's access level**, and a new download with Public access gets its
  category's access level, as in the jDownloads admin.
- **The default upload folder is inside the web root with no protection.** Anyone can fetch a file by its URL,
  past access levels and the counter, until "anti-leech" is switched on. `check_jdownloads_health` warns about it.
- **The counter goes up even when the file is missing.** The visitor is sent back to the home page and the
  download is still counted.
- From reading jDownloads' code: its admin "move category to another parent" does not copy folders two levels down
  before deleting the old folder, and then unpublishes the moved category. These tools do not use that routine.

### 📦 Build

- Requires PHP 8.2+ and MCP for J. Installs disabled, with an explanation, when MCP for J is not present, and
  clears Joomla's caches after install.
