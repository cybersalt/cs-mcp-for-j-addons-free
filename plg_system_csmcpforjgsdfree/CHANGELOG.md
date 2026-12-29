# MCP for Google Structured Data: Changelog

`plg_system_csmcpforjgsdfree`. Versions are independent of every other
add-on in this repo and of cs-mcp-for-j core. See the repo README.

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.0 (December 24, 2026)

16 tools for Google Structured Data, the schema.org extension by Tassos Marinos. Tested on Google Structured Data 6.2.3, free and Pro, on Joomla 5.4 and 6.2.

> **Google Structured Data** comes from Tassos Marinos (tassos.gr), in a free and a Pro edition. This add-on does nothing without it: every tool says so, and the installer does too.
>
> MCP for Google Structured Data is not an official Tassos product, and it is not affiliated with or endorsed by Tassos or Google. For help with this add-on, please contact Cybersalt.

### ✨ New

- **Items**: list and search, read with every field and rule, create, change, copy, publish, unpublish, archive, trash and delete. Article, NewsArticle, BlogPosting and TechArticle markup for Joomla articles.
- **Fields**: each field takes its value from the article, its custom fields, its author or the site, from your own text, or from a fixed value.
- **Rules**: on all articles, or by article and category, with or without the categories below.
- **Content types and sources**: list what a content type takes and which sources there are, so an AI app does not have to guess names.
- **Checks**: `check_gsd_page` says which items the page of an article or menu item gets, those for its menu item too, and why others leave it out, `check_gsd_health` looks for what keeps markup from showing or prints it twice, `get_gsd_component_info` says what is installed.
- **Settings**: site name, description, logo, country and social profiles, breadcrumbs, and the general settings.
- **Joomla Content integration**: on or off, and its settings. The other integrations are listed with what they have.
- **Free and Pro**: on the free edition, what only Google Structured Data Pro prints is refused with an explanation instead of being stored.

### 🔒 Security

- Every tool needs what Google Structured Data's own administration needs: Access Administration Interface on it, plus Create, Edit, Edit State or Delete for changes. Switching an integration needs Edit State on Plugins, and reading or changing its settings needs Edit on Plugins. On top of that come MCP4J's own Use and Write permissions.
- HTML in texts follows the account's Joomla text filters. Custom code needs an account that may save raw HTML.
- Accounts below Super User can use the listed sources and a few other smart tags. Everything else with braces in it needs a Super User.
- Making contact details public, such as an author's email address, needs a confirmation that says which ones and on which pages.
- Deleting items needs a confirmation that says which ones go, and only works for items in the trash.
- No tool makes an outside request.
