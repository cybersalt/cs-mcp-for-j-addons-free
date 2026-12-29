# MCP for StageIt — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Backups kept outside the website are listed and can be restored** ([#26](https://github.com/cybersalt/cs-mcp-for-j-addons-free/issues/26)). StageIt 6.7.0 and later keep their backups outside the website when they can, or in the Backup Folder set in StageIt's Configuration. `list_stageit_backups` only looked in the website's `stgbackups` folder, so it left those out, and on such a site `restore_stageit_backup` could restore neither the new backups nor the older ones. Both now use the same list as StageIt's own Backups screen, with the new and the older folder together. `get_stageit_status` and the report at the end of a push now name the folder the backup is really in.
- 🐛 **A push no longer ends with an error when StageIt's Keep Backups option is set.** With StageIt 6.7.0 and later, `sync_stageit` finished the push but reported it as failed, and the older backups weren't removed. It now runs StageIt's last step too.
- ✨ **`list_stageit_backups` says more about each backup:** when it was made, whether it is complete and whether it can be restored, plus the folder new backups go to. If the Backup Folder set in StageIt can't be used, the list and `get_stageit_status` say so to accounts that can change that setting.
- 🔧 **Only finished backups can be restored.** A backup that stopped part-way would leave the site incomplete, so `restore_stageit_backup` now refuses it, as StageIt's own Backups screen does.
- 🐛 **A push without a backup no longer names an older one.** If you push with StageIt's backups off, the report at the end gave the newest older backup as if this push had made it. `backup` is now empty then.
- 🐛 **The tools work when the Backup Folder set in StageIt can't be used.** If that folder was gone or StageIt couldn't write to it, `get_stageit_status` and every build, push, restore and remove stopped with an internal error. They now go on with StageIt's usual backup folder, as StageIt's own screens do.
- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🐛 Version 1.1.4 (December 15, 2026)

- 🐛 **A staging copy built through MCP now opens its inner pages** ([#22](https://github.com/cybersalt/cs-mcp-for-j-addons-free/issues/22)). When the live site's `.htaccess` sets `RewriteBase /`, the copy needs `RewriteBase /stageit/`, or every page except the home page gives 404. StageIt's Build dialog asks about this with its "Let StageIt adjust RewriteBase" box, but `deploy_stageit` never gave that answer, so the copy kept live's value. Now it does: by default the copy's RewriteBase is adjusted, unless StageIt's Options say never (pass the new `fix_rewritebase: true` to adjust it anyway, or `false` to leave it, unless the Options say always). The finished build reports the live and copy values, and, when URL rewriting is on, opens an inner page of the copy and of live, from this server only, to check it loads.
- 🐛 **Messages from StageIt are words, not language keys** ([#20](https://github.com/cybersalt/cs-mcp-for-j-addons-free/issues/20)). A finished push said `COM_STAGEIT_SYNC_COMPLETE`, because StageIt's language file wasn't loaded for MCP calls. It is now, for every tool.

## 🚀 Version 1.1.3 (December 4, 2026)

- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.
- 🔧 **This add-on's tool areas now start with `stageit_`** (for example `stageit_status`), so MCP for J's Tool access and `?categories=` no longer mix them up with other add-ons' areas of the same name. A Tool access rule or `?categories=` filter that used an old name needs the new one.

## 🚀 Version 1.1.2 (November 24, 2026)

- 🔒 **Tidier error messages.** When a build, push, restore or remove stops with an error, the message no longer shows the server's folder path, and database error details are shown only to Super Users. StageIt's own log still has the full text.
- 🔒 **Tidier saved results.** The saved result of a failed run holds a short, general message.
- 🔒 **Folders shown from the site root.** Results and messages name folders as `[site root]/…`.

## 🚀 Version 1.1.1 (November 12, 2026)

- 🔒 **Security hardening.** `restore_stageit_backup` now checks the backup name itself, by the same rule StageIt uses, and refuses anything else before a single step runs.
- 📝 **`get_stageit_prechecks` says what it touches.** Like StageIt's own dashboard, its file-permission check copies `LICENSE.txt` into the staging folder; the tool's description now says so.
- ✅ **Tested with StageIt 6.6.4 on Joomla 6.1 and StageIt 5.9.4 on Joomla 5.4**: build, push, restore and remove, including a restore on a site whose database has linked tables, and the permission checks with Super User, Administrator and Manager accounts.
- 📦 The package now includes `LICENSE.txt`.
- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.

## 🚀 Version 1.1.0 (November 5, 2026)

Brings the add-on up to date with **StageIt 6.4.0 and later on Joomla 6** (and 5.8.0+ on Joomla 5), using
the same in-process way of running StageIt that StageIt's own command line uses. Tested on Joomla 6.1.4
with StageIt 6.6.2: build, push, restore and remove, ending in the same state as StageIt's own buttons. If you
use StageIt with this add-on, update.

- 🔒 **Security: the tools now check StageIt's own permissions.** Before this, any account allowed to use
  MCP for J's write tools could build, push, restore or remove, even with no access to StageIt at all. A
  restore or push replaces the whole site, including its user accounts. Now every tool needs StageIt's
  "Access Administration Interface" permission, and build, push, restore and remove also need "Configure
  ACL & Options", which Super Users have.
- 🐛 **Building a staging copy works again.** 1.0.2 ran StageIt from the wrong folder, so a build made a
  stray `administrator/components/stageit/` folder and then went round in circles without ever building a
  staging copy. If someone tried a build through MCP before, that folder can be deleted.
- 🐛 **Pushes and removes run the way StageIt runs them.** Each operation now runs from the folder and with
  the settings StageIt's own admin uses (a push from inside the staging copy, with the staging copy's
  StageIt options). Errors StageIt reports are now passed on instead of being lost, and StageIt's
  progress tracking during a push is no longer skipped.
- 🐛 **Restoring a backup can work at all.** StageIt only restores from inside the staging copy, and 1.0.2
  never ran it from there.
- 🛡️ **The same safety checks as StageIt's command line.** A push is refused when the staging copy is
  incomplete, has the wrong database prefix or has no data, when the site isn't writable, when an earlier
  StageIt run didn't finish, or when backups are switched off. A remove is refused while the staging copy
  hasn't been pushed to live since it was built, because that would throw its work away. New `force` and
  `no_backup` options override these, as `--force` and `--no-backup` do on the command line.
- 🛡️ **No rebuilding over unpushed work.** `deploy_stageit` refuses to build over a staging copy that hasn't
  been pushed since it was built, unless `force` is given.
- 🛡️ **One operation at a time.** A new build, push, remove or restore is refused while another one
  started through MCP is unfinished.
- ⏱️ **The last part of a push or restore runs in one call.** While StageIt swaps live's files and
  database, the site's own API (which MCP uses) is briefly unreachable. The add-on no longer pauses there,
  so a push can't be left half-done; that last call can take a while.
- 📊 **`get_stageit_status` reports what `php cli/joomla.php stageit:status --json` reports:** whether a
  staging copy exists and when it was built, its database prefix and tables, the last backup and push,
  leftovers of an unfinished run, and whether a push or remove would be allowed right now and why not.
  `list_stageit_backups` also says whether each backup includes the database, and when the last push was.
- 📝 Every build, push, remove and restore started through MCP is written to StageIt's audit log, with
  the user who started it.
- Needs StageIt 6.4.0+ (Joomla 6) or 5.8.0+ (Joomla 5) for building, pushing, removing and restoring.
  With an older StageIt those tools say so; status, pre-checks and the backup list still work.
- 📝 **Uses the core extension's current name.** The core installs as "CS MCP for J" (its Joomla Extensions Directory listing name) and shows as "MCP for J" in the Components menu; it was "MCP for Joomla". The install and update messages, and the plugin description where it names the core, now say so. No tool behaves differently.

## 🚀 Version 1.0.2 (October 20, 2026)

- 🏷️ **Renamed to "System - MCP for StageIt"** in Extensions → Plugins (was "System - MCP for Joomla: StageIt add-on"). The new name follows the Joomla Extensions Directory's naming rules. Only the displayed name changes: the plugin's element, folder and update channel are the same, so updates keep working.
- 📄 **Every PHP file now carries a GPL licence notice** (GNU General Public License version 2 or later).
- No tool behaves differently.

## 🚀 Version 1.0.1 (October 9, 2026)

- 🔧 **Clears Joomla's caches after install** (the PSR-4 autoload map, opcache and Joomla's cache groups). A plugin installed after the autoload map was written is not in it, which could produce an HTTP 500 shortly after installing.
- 🛡️ **Never takes the site down when MCP for Joomla is missing.** Installed on a site without MCP for Joomla, the add-on no longer enables itself, and says plainly that nothing is broken and MCP for Joomla is needed. If it is enabled anyway, it stays inert instead of fataling every request, admin included.

## 🚀 Version 1.0.0 (July 7, 2026)

- 🚀 Initial release.
