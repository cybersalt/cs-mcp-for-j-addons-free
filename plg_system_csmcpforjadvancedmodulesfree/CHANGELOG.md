# MCP for RL AMM — Changelog

MCP for RL AMM is the MCP for J add-on for Regular Labs' Advanced Module Manager (RL AMM). Until 1.0.1 it was called MCP for Advanced Module Manager.

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.3 (December 4, 2026)

- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.

## 🚀 Version 1.0.2 (November 27, 2026)

- 🏷️ **New name: MCP for RL AMM.** RL AMM is short for Regular Labs' Advanced Module Manager. The Joomla Extensions Directory doesn't allow the word "module" in an extension's name, so the add-on was renamed for its listing there. It updates in place, keeps its settings, and every tool works as before.

## 🚀 Version 1.0.1 (November 19, 2026)

- 💬 **Clearer permission messages.** When an account lacks a permission, the message now names it in plain words and says where a Super User can grant it.
- 🔒 **Leaves alone what someone has open.** A Condition Set or module that another user has open in the Joomla administrator isn't changed, because their Save would overwrite the change. The message says how to check it in.
- 🧱 **Needs Advanced Module Manager 12.1.0 or newer to make changes.** On an older version the read tools still work, and every change is refused with a note to update first.
- 🔄 **All or nothing.** Converting Joomla's assignments, and putting several modules on a set, now either finish completely or change nothing.
- ✅ **Tested with Advanced Module Manager 12.1.0, Free and Pro, on Joomla 5.4 and 6.1.**

## 🚀 Version 1.0.0 (November 7, 2026)

First release. 22 tools for **Advanced Module Manager** by Regular Labs, studied against the 12.1.0 and 12.1.0PRO packages and driven on both editions on Joomla 6.1.4. Free, and works with both editions.

With Advanced Module Manager's plugin on, Joomla's own module access, menu assignment, language and publishing dates stop deciding where a module shows. These tools work with what does decide it.

- 🔍 **See what decides each module.** One module or a list, with its Condition Set in plain English, or a clear statement that it has none and shows everywhere, plus the Joomla settings being ignored.
- 🧩 **Condition Sets.** List, read, create, update, duplicate, publish, unpublish, trash and delete, with rules added, changed and removed one at a time, for every rule type the Free edition runs.
- 🤝 **Group modules on shared sets.** Put many modules on one set in a single call, make modules show wherever another one does, and find modules with identical rules so a later change is made once.
- 🔄 **Convert Joomla's own assignments.** Work out and create the sets that keep modules showing as their menu assignment, access level, language and publishing dates say, before or after the plugin goes on.
- 🩺 **Health check.** The plugin being off, versions older than the 12.1.0 security fix, modules whose Joomla settings are being ignored, modules on unpublished or empty sets, sets running PHP, rules the Free edition skips, rules pointing at deleted items, loops of nested sets, and unused sets.
- 🛡️ **Limits that look after your pages.** A set can hold up to 100 rules and 50 regular expressions, counting the sets it includes, nesting is capped, and a regular expression that would take too long to check is refused. Anything that would put modules on every page needs `confirm: true`.
- 🛡️ **Safe by design.** PHP rules are never written, and sets that run them, or that one depends on, are never attached, published, copied, nested or changed. Changing a shared set names every module it reaches. Anything that would put modules on every page needs confirm. Rule ids that have gone stale are refused rather than guessed at. URL regular expressions have to compile, and patterns that could tie up a visitor's request are refused. Advanced Module Manager's and Conditions' own permissions decide, with no fallback.
