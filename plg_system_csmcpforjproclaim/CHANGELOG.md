# MCP for Proclaim — Changelog

## 🔒 Version 1.0.1 (December 1, 2026)

### 🔒 Security

- A media file's file name is checked more strictly. A URL must be a plain http:// or https:// address on the public internet; a URL on the site's own address gets the same rules as a local path; encoded dots and slashes are refused; and deleting files from the server only ever touches a plain local path.
- Unprotecting a media file checks where it moves the file back to, and that location can no longer be changed through the tools.
- An account without Edit State can no longer set a publish-up or publish-down date or Featured, and a record it saves waits for review without a scheduled date, so Proclaim's publishing task can't publish it unreviewed.
- Names and titles (messages, topics, teachers, series and the rest) are saved as plain text, and a record's options (`params`) take only the options its Proclaim edit form has.
- Settings shown as "[set, hidden]" keep their stored value when sent back, instead of being saved as that text.
- The Setup Wizard tool is for Super Users only, as it also adds menu items and scheduled tasks.
- Deleting a message needs Delete on each of its media files too, since Proclaim deletes them with it.
- With the "Access Web Services" read rule, a server's settings, unpublished media files and the titles of unpublished messages are left out, as in Proclaim's REST API.
- AI text generation no longer counts as a read-only tool (it uses the site's AI quota), and the health report no longer runs server connection tests (use the connection test tool).
- Creating a backup warns when the web server may not keep the backup folder private.

### 🐛 Fixed

- Changing a YouTube playlist that was saved without default settings no longer fails with "default_settings must be an object".
- Changing a record whose publish dates were never set no longer fails with "Invalid field: Start Publishing".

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
