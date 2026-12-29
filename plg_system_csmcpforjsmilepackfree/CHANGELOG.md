# MCP for Smile Pack Changelog

`plg_system_csmcpforjsmilepackfree`. Versions are independent of every other
add-on in this repo and of cs-mcp-for-j core, see the repo README.

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.0 (December 24, 2026)

19 tools for Smile Pack, the gallery, accordion, map, PayPal button and video modules by Tassos Marinos. Tested on Smile Pack 2.1.7, free and Pro, on Joomla 5.4 and 6.2.

> **Smile Pack** comes from Tassos Marinos (tassos.gr), in a free and a Pro edition. This add-on does nothing without it: every tool says so, and the installer does too.
>
> MCP for Smile Pack is not an official Tassos product, and it is not affiliated with or endorsed by Tassos. For help with this add-on, please contact Cybersalt.

### ✨ New

- **Module types**: the five types with every setting both editions have, what each takes and its default.
- **Modules**: list and search, read with all settings, create, change and copy, with other sizes for tablets and phones where Smile Pack has them. Pages, dates, access and deleting stay with MCP4J's own module tools.
- **Galleries**: add pictures that are on the site already, and change their description, also per language. On Smile Pack Pro their caption too.
- **Accordions**: add panels anywhere in the list and change them one at a time.
- **Maps**: put the marker on the map and move it. On Smile Pack Pro also the texts for its info window.
- **PayPal buttons**: a new button starts in test mode, so nobody pays with it until you say so.
- **All of them**: remove and reorder pictures, panels and markers.
- **Options**: which keys for maps and PayPal are set, and setting them.
- **Smart tags**: the tags the free edition fills in, with what each gives.
- **Health and orientation**: `get_smilepack_component_info` says what is installed, `check_smilepack_health` looks for what keeps modules from working: missing keys, pictures that are gone, module types that are off, empty modules.
- **Free and Pro**: on the free edition, whatever only Smile Pack Pro shows or acts on (its settings, picture captions, texts for the info window of a map) is refused with an explanation instead of being stored.

### 🔒 Security

- Module tools need what Joomla's module manager needs, on the module itself too: Access Administration Interface, plus Create, Edit or Edit State for changes. The Options need Configure ACL & Options on Smile Pack, or Configure Options Only when that is given in the Global Configuration. On top of that come MCP4J's own Use and Write permissions.
- Panels, thank-you messages and marker descriptions follow the account's Joomla text filters. The smart tags for date, time, site and user id are open to every account; with text filters they can stand in the text itself, not inside links or other HTML tags. The texts of a PayPal button can also use the amount and the currency. All other tags in curly braces can be written by Super Users only.
- Picture and video files can only come from the images, media and files folders of the site, and a picture must really be one.
- Keys are never shown, only whether they are set. Replacing or removing one needs a confirmation, and so does every change of the live PayPal client ID.
- Removing pictures, panels or markers, and a PayPal button without test mode, need a confirmation that says what happens.
- No tool makes an outside request.
