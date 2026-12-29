# MCP for Advanced Custom Fields Changelog

`plg_system_csmcpforjacffree`. Versions are independent of every other
add-on in this repo and of cs-mcp-for-j core, see the repo README.

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.0 (December 24, 2026)

15 tools for Advanced Custom Fields, the extra field types for Joomla's custom fields by Tassos Marinos. Tested on Advanced Custom Fields 3.1.9, free and Pro, on Joomla 5.4 and 6.2.

> **Advanced Custom Fields** comes from Tassos Marinos (tassos.gr), in a free and a Pro edition. This add-on does nothing without it: every tool says so, and the installer does too.
>
> MCP for Advanced Custom Fields is not an official Tassos product, and it is not affiliated with or endorsed by Tassos. For help with this add-on, please contact Cybersalt.

### ✨ New

- **Field types**: list the types with every option each one takes, its choices and defaults, how a value looks and what needs the Pro edition. Switch a type on or off.
- **Fields**: list and read them, create a field with every option checked, change options, default value, custom CSS and layout override. Change title, label, group, categories, access and state too, also of other custom fields that have publishing rules: the dates in the rules stay as they are.
- **Values**: read them in readable form, and fill in maps, videos, links, phone numbers, countries, articles, progress bars and all other types of the free edition on articles, contacts, users and categories, stored in the format each type needs.
- **Repeatable fields**: add, change and remove rows of subform fields that have such fields inside.
- **Preview**: the HTML a field makes on one item.
- **Choices**: the articles, forms, files, countries or currencies a field offers.
- **Options**: map, OpenAI and download keys, video previews and the screen widths for tablet and mobile.
- **Health and orientation**: `get_acf_info` says what is installed and how many fields there are, `check_acf_health` looks for what keeps fields from showing.
- **Free and Pro**: on the free edition, an option that only Pro acts on is refused with an explanation instead of being stored.

### 🔒 Security

- Fields need Access Administration Interface on the component, plus Create for a new one, Edit or Edit Own for changes and Edit State for the state. Values need Edit or Edit Own on the item, Edit Custom Field Value on the field, and its access level. Field types need Access Administration Interface and Edit State on Plugins, options Access Administration Interface and Edit. On top of that come MCP4J's own Use and Write permissions.
- HTML follows the account's Joomla text filters. CSS needs an account that may save raw HTML. Tags that bring in text from visitors or other content can be written by Super Users only.
- Files are taken from the images, files and media folders only, and folders of a field cannot lead anywhere else.
- Keys are never shown, only whether they are set. Email addresses, phone numbers and addresses of users and contacts are hidden when values are read, until you ask for them. After filling one in, the answer shows what was saved. The values of a user need an account that may edit that user. PHP code is shown to Super Users only.
- Switching a type that has fields on or off, taking entries out of a list or replacing them, removing a row, replacing a key, and showing a filled-in field to more people need a confirmation that says what changes.
- No tool makes an outside request.
