# MCP for Gantry 5 — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.2 (December 4, 2026)

- 🔧 **Runs on PHP 8.1 too.** It no longer needs PHP 8.2, so it works on every PHP version Joomla 5 supports. No tool behaves differently.
- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.

## 🚀 Version 1.0.1 (November 12, 2026)

- 🔒 **Security hardening.** The Twig safeguard on `update_gantry5_particle_module` now takes the outline's
  particle defaults into account, as the other particle tools already did.
- 🐛 **Colour settings are checked before they're saved.** `update_gantry5_styles` (and any particle colour
  field) accepts only colours Gantry can compile: `#rrggbb`, `rgba(r, g, b, a)`, `transparent` or a colour
  name. A value Gantry can't compile used to stop every page on that outline until it was removed.
- ✅ **Tested with Gantry 5.6.7** and Helium 5.6.7 on Joomla 5.4 and 6.1.
- 📦 The package now includes `LICENSE.txt`.
- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.

## 🚀 Version 1.0.0 (October 29, 2026)

First release. 21 tools for the **Gantry 5** template framework (`pkg_gantry5`) by Tiger12. Studied against
**Gantry 5.6.4** with the **Helium 5.6.4** theme and driven end-to-end on Joomla 6.2.0 / PHP 8.3, including
particle, module position, style and particle-module changes showing up on a rendered page.

### ✨ New

- **Diagnostics** — `check_gantry5_health`, `clear_gantry5_cache`.
- **Themes and outlines** — `list_gantry5_themes`, `list_gantry5_outlines`, `get_gantry5_outline` (with the full
  inheritance chain), `list_gantry5_assignments` (which pages use which outline), `set_gantry5_outline_assignments`,
  `create_gantry5_outline` (duplicate an outline as a copy or inheriting from its source).
- **Layouts** — `get_gantry5_layout`, `list_gantry5_outline_modules` (module positions and module instances per
  outline, the Joomla modules each renders, and positions the layout never renders).
- **Particles** — `list_gantry5_particle_types`, `get_gantry5_particle`, `update_gantry5_particle`,
  `get_gantry5_particle_defaults`, `update_gantry5_particle_defaults`.
- **Styles** — `get_gantry5_styles`, `update_gantry5_styles`.
- **Gantry 5 Particle modules** — `list_gantry5_particle_modules`, `update_gantry5_particle_module`.
- **Backups** — `list_gantry5_backups`, `restore_gantry5_backup`.

### 🏗 Architecture

- **Every value says where it comes from**: this outline, an instance inherited from another outline, the Base
  Outline, the theme's shipped config, or the blueprint default, resolved in the same order Gantry uses.
- **Reads never write.** Gantry's own layout reader saves files when its index is out of date, so these tools read
  Gantry's YAML themselves instead of booting Gantry.
- **Writes change one file, key by key**, only under `templates/<theme>/custom/config/`, after a backup
  (`restore_gantry5_backup` undoes them). Keys and values are checked against the particle or style blueprint, the
  YAML is written the way Gantry writes it and read back before it replaces the original, and Gantry's cache is
  cleared the way its own Clear Cache button does it. A styles change also deletes the outline's compiled CSS so
  the next page view rebuilds it.
- **Inherited items are refused, not silently copied**: the error names the outline to edit instead, and every
  write lists the other outlines it also reaches.
- **Free**, because Gantry 5 is free.

### 📝 Gantry behaviour worth knowing

- **Joomla 6 needs Gantry 5.6.2 or later**; 5.6.0 and 5.6.1 are Joomla 5 only. Gantry 5.6.4 with Helium 5.6.4
  runs on Joomla 6.2 without the Backward Compatibility plugin. `check_gantry5_health` checks the combination.
- **Gantry's admin can overwrite an outline.** For a template style without a `configuration` param, Gantry's
  outline list copies the preset's folder over the outline's own; Gantry's installer creates every style that way.
  The write tools set the param first, and the health check warns about any style still missing it.
- **Deleting a template style that other outlines inherit from** makes them fall back to a preset, and Gantry
  creates a folder for the deleted outline on the next page view. The health check reports both.
- A Custom HTML particle with "Process Twig" on runs its content as server-side Twig; only a Super User can turn it
  on or change such content through these tools.
- Gantry's configuration YAML is readable over the web; keep secrets out of particle settings.

### 📦 Build

- Requires PHP 8.2+ and CS MCP for J. Installs disabled, with an explanation, when CS MCP for J is not present,
  and clears Joomla's caches after install.
