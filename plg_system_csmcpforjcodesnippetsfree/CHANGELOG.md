# MCP for Code Snippets Changelog

`plg_system_csmcpforjcodesnippetsfree`. Versions are independent of every other
add-on in this repo and of cs-mcp-for-j core, see the repo README.

## 🚀 Version 1.0.0 (December 29, 2026)

22 tools for Code Snippets, the extension by Tassos Marinos that puts HTML, text, CSS, JavaScript and PHP on a Joomla site. Tested with Code Snippets 1.0.2, free and Pro, on Joomla 5.4 and 6.2.

> **Code Snippets** comes from Tassos Marinos (tassos.gr), in a free and a Pro edition. This add-on does nothing without it: every tool says so, and the installer does too.
>
> MCP for Code Snippets is not an official Tassos product, and it is not affiliated with or endorsed by Tassos. For help with this add-on, please contact Cybersalt.

### ✨ New

- **Snippets**: list and search, read one with its code, create, change, copy, publish, unpublish, archive, trash and delete. All seven types: HTML, text, CSS, JavaScript, CSS files, JavaScript files and PHP.
- **Where and for whom**: the places of the free edition or a shortcode, access level, language, and display conditions by menu item, page address, home page, date and time.
- **Order and batch**: the order snippets run in (in the head of a page Joomla sorts by type first), and access level, language, category and tags for many snippets at once. A snippet is only moved to a category where its alias is free, so that its shortcode keeps working.
- **Shortcodes and smart tags**: the shortcode of a snippet with the articles, categories, modules, contacts, custom fields, snippets and other texts that use it, and the smart tags that work in snippets.
- **Export and import**: in the format of Code Snippets itself, to move snippets between sites. Everything in an import is checked before anything is saved.
- **Error logs**: list, read and clear what Code Snippets writes when it switches a snippet off after an error.
- **Options and safe mode**: read and change the Options, and switch safe mode, which stops every snippet at once.
- **Health and orientation**: `get_code_snippets_info` says what is installed, `check_code_snippets_health` looks for what keeps snippets from working, without running any code.
- **When a snippet breaks the site**: the tools go on working, because Code Snippets runs nothing in the part of Joomla that MCP4J uses. `set_code_snippet_state` switches the snippet off.

### 🔒 Security

- Every tool needs what Code Snippets' own administration needs: Access Administration Interface on Code Snippets, plus Create, Edit, Edit State, Delete, or for the Options "Configure Options Only", for changes. On top of that come MCP4J's own Use and Write permissions.
- PHP snippets, and display conditions with PHP, can be written, changed, published, copied, exported, imported and read by Super Users only. The syntax of PHP is checked before it is saved. No tool runs stored code.
- JavaScript, CSS and files need an account that may save raw HTML. HTML and text follow the account's Joomla text filters and are refused, not trimmed. Without raw HTML, scripts, styles, frames, forms, drawings (SVG), event attributes and script or data addresses are refused too, and there are no {…} tags inside HTML elements, so that nothing filled in later can change an address.
- Smart tags below Super User: dates, a random id, the name and email address of the site, the visitor's user id, and `{tcs snippet.alias}` for snippets without PHP, in exactly this form and without options.
- New, copied and imported snippets are always unpublished.
- Whatever changes what runs on the site needs a confirmation: publishing, and new code, place, conditions, access level, language or order of a published snippet. The question says where and for whom the code would run, with the value before and after, and names the other snippets that change with it, show instead or stop showing. Switching a snippet off works right away, unless another snippet changes with it or shows in its place: then it asks too. An account below Super User is refused when that would put a PHP snippet in its place, change the conditions of a snippet it may not write, or change what another tag calls.
- The code of a snippet is shown only when one snippet is asked for or exported, never in lists. What a PHP snippet defines or calls, and how long it is, is for Super Users too. Error logs are shown without the visitor's IP address, cookies, server settings and full server paths.
- Switching off the error log or the mail about errors needs a confirmation.
- Safe mode is a line in configuration.php, so that tool works only when "Change Global Configuration" is allowed in the Restricted tools of MCP4J's Options, and it needs a Super User.
- No tool makes an outside request.
