# MCP for EngageBox Changelog

`plg_system_csmcpforjengageboxfree`. Versions are independent of every other
add-on in this repo and of cs-mcp-for-j core, see the repo README.

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.0 (December 24, 2026)

21 tools for EngageBox, the popup extension by Tassos Marinos. Tested on EngageBox 7.1.5, free and Pro, on Joomla 5.4 and 6.2.

> **EngageBox** comes from Tassos Marinos (tassos.gr), in a free and a Pro edition. This add-on does nothing without it: every tool says so, and the installer does too.
>
> MCP for EngageBox is not an official Tassos product, and it is not affiliated with or endorsed by Tassos. For help with this add-on, please contact Cybersalt.

### ✨ New

- **Popups**: list and search, read with every setting, create, change, copy, publish, unpublish, archive, trash and delete. Content, look, position, close button, animations, page load or on demand, CSS and JavaScript, with other values for tablets and phones where EngageBox has them.
- **Display conditions**: on all pages, or by menu item and page address.
- **Buttons**: the HTML of a button or link that opens, closes or toggles a popup.
- **Export and import**: in EngageBox's own format, to move popups between sites. Everything in an import is checked before anything is saved.
- **Statistics**: opens and visitors per popup, per period and per day, and clearing them.
- **Template library**: list the ready-made popups, fetch the current list, create a popup from a template, mark favourites.
- **Options**: read and change the Options both editions have.
- **Health and orientation**: `get_engagebox_component_info` says what is installed, `check_engagebox_health` looks for what keeps popups from working, and for popups that visitors cannot close.
- **Free and Pro**: on the free edition, a setting that only EngageBox Pro acts on is refused with an explanation instead of being stored. What a ready-made template brings along of that kind is named in the answer.

### 🔒 Security

- Every tool needs what EngageBox's own administration needs: Access Administration Interface on EngageBox, plus Create, Edit, Edit State, Delete or Configure for changes. On top of that come MCP4J's own Use and Write permissions.
- Popup HTML follows the account's Joomla text filters. CSS and JavaScript need an account that may save raw HTML; without it, popup names are plain text that cannot end a quoted text in a script or attribute (a straight single quote is stored as ’), and tags in curly braces are for the text between elements, with a few harmless ones allowed in attributes and addresses. PHP code in popups can be read, imported and exported by Super Users only.
- Conditions and tags that bring in text from visitors or other content can be written by Super Users only.
- Deleting popups, clearing statistics, keeping statistics for a shorter time and switching on usage tracking need a confirmation that says what happens.
- A change, also one of the options, needs a confirmation when visitors could not, or not easily, close a popup or it would open again each time, when they would be sent away or reloaded as it opens, or when a popup that opens by itself would show on every page and was limited by display conditions. The question names every popup it is about, also those that take their conditions from the one that is changed.
- Publishing a popup, and taking a published one out of test mode, need Edit State.
- The download key is never shown, only whether it is set. Statistics are numbers only, nothing about who the visitors were.
- The template tools ask templates.tassos.gr, EngageBox's own server. No other tool makes an outside request.
