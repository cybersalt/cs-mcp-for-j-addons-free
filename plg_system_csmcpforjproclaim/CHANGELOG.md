# MCP for Proclaim — Changelog

## 🚀 Version 1.0.0 (November 30, 2026)

First release. 158 tools for **Proclaim** (`com_proclaim`) by the CWM Team (Christian Web Ministries), planned with Proclaim's maintainer in [Proclaim discussion #2420](https://github.com/Joomla-Bible-Study/Proclaim/discussions/2420). Studied against **Proclaim 10.7.9** and driven end to end on Joomla 6 with MCP for J 2.15.0, as a Super User, a Manager-level account and an account with only Access Web Services on Proclaim.

### ✨ New

- **Messages** — list, get, create, update, state, delete, copy and batch changes, with teachers, scriptures and topics as plain lists; **scripture search** ("sermons on Romans 8"); reset hits; topic suggestions; Proclaim's AI assist; sync from YouTube; the review queue.
- **Media files** — list, get, create, update, state, delete and batch changes; protected storage; plays/downloads reset; chapters; captions (read, upload, generate); pushing video descriptions to YouTube.
- **Teachers, series, topics, locations, message types** — list, get, create, update, state, delete, plus teacher ordering and merging locations.
- **Servers** — list, get, create, update, state, delete, the server types and their fields, connection tests, platform queries, platform statistics, legacy server migration, and the YouTube log, quota, disconnect and caption download.
- **Podcasts** — list, get, create, update, state, delete, building the feeds, feed validation, episode repairs, Podcast Index submission and the duplicate episode-number audit.
- **Templates and template code** — list, get, create, update, state, delete, copy, export and import.
- **Comments** and **playlists** — list, get, create, update, state, delete, plus YouTube playlist import and push.
- **Status and setup** — version and counts, the System Health report and quieting checks, Administration settings, AI models, permissions per section, the setup and location wizards, licence acceptance, the field list of every edit form, a read-only table viewer, check-in and ordering.
- **Analytics** — the dashboard, series, messages, media types, CSV export rows and player statistics, plus seeding from the legacy counters.
- **Maintenance** — statistics resets, media players, archiving, aliases, schema sync, assets, image tasks, backups with restore, CSV import, SermonSpeaker and PreachIt migration, upgrade steps, post-install steps and running Proclaim's scheduled tasks now.

### 🔒 How it behaves

- Every tool checks **Proclaim's own permissions**, the same ones its admin screens use, and saves through Proclaim's own models with the rules of Proclaim's REST API. Changes go into Joomla's User Actions Log under Proclaim's own entries.
- A plugin option chooses **who may read**: Access Administration Interface on Proclaim (the default), Access Web Services on Proclaim, or both.
- Stored credentials and keys are never shown, and visitor-written text is labelled as such.
- Tools that delete, restore, migrate or talk to outside services preview first and act only when confirmed.
- 🌍 In 17 languages.
