# MCP for Easy Custom Code: changelog

`plg_system_csmcpforjeasycustomcodefree`. Versions are independent of every other
add-on in this repo and of MCP4J itself; see the repo README.

## 🚀 Version 1.0.0 (December 29, 2026)

12 tools for every feature of the free edition of Easy Custom Code. They work
with the free and the Pro edition. Built from and tested on version 1.0.0 on
Joomla 6 and Joomla 5.

> **Easy Custom Code** comes from Web357 (web357.com), in a free and a Pro
> edition. This add-on does nothing without it: every tool then says so. The
> features that only the Pro edition has are in MCP for Easy Custom Code Pro.
>
> MCP for Easy Custom Code is not an official Web357 product, and it is not affiliated with or endorsed by Web357. For help with this add-on, please contact Cybersalt.

### ✨ New

- **See what is there**: list the codes with their place, their pages, whether the site runs them and which other servers their text names; read one code in full, also as visitors get it.
- **Write**: add and change CSS, LESS, JavaScript, HTML, external stylesheets and external scripts. The free edition holds one code, Pro any number.
- **Try first**: compile CSS or LESS without saving it, or make a preview link that shows a page of the site with a code that is not switched on yet. The link works for 10 minutes, also with Joomla's page cache on. The answer says when visitors would get a login page or the offline page instead.
- **Switch on and off**: switching off also works when a code has broken the pages of the site, or when the component is switched off in Joomla.
- **Order**: put the codes in the order in which the page loads them.
- **Files**: write CSS and JavaScript files again that are missing or hold something else than the stored code, or apply new minify options to codes that were saved before. Many codes go in parts.
- **Delete** codes with their files.
- **Orientation and health**: `get_easycustomcode_info` shows version, edition, plugins and limits; `check_easycustomcode_health` looks for plugins that are off, files that are missing or hold other text, codes that never run, page rules that never match, HTML that is not closed (comments, cut-off tags, and tags that hide the rest of the page, such as script and style), and Joomla's page cache.

### 🔒 Security

- Every tool is for Super Users only, like the screen of Easy Custom Code. JavaScript, HTML and external scripts also need text filters that allow raw HTML. Switching off does not.
- New codes are stored switched off.
- Every change of what the site runs asks first: a code that starts or stops, other code, another place, other pages, another order. The question says what runs where, for whom, and which other servers its text names. A script can also load from servers that cannot be seen in its text.
- Replacing or deleting a stored code asks first as well. The question and the answer give its size and hash, not the code.
- Lists and questions leave the code out, because it can hold keys. Only the tool that reads one code shows it.
- No tool runs a stored code. JavaScript is not tested, and the answers say so.
- After a change the answer says when Joomla's page cache still holds the old pages. The licence key is never shown.
