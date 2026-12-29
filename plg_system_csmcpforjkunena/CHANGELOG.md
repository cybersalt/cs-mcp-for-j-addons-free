# MCP for Kunena — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.3 (December 19, 2026)

New tools for our free **CS Kunena SEO** plugin, which fixes what Kunena tells search engines (full canonical addresses, Google-ready structured data for every topic, clean descriptions). They work when CS Kunena SEO is installed and say so when it isn't.

- ✨ **`get_kunena_seo_status`**: is the plugin installed and on, its version, the Kunena and Joomla versions, the settings changed from their defaults, and what affects its output (Joomla's page cache, 4SEO or sh404SEF).
- ✨ **`get_kunena_seo_settings`** / **`set_kunena_seo_settings`**: every setting, read with its label and allowed values, changed with checks against the plugin's own settings form and a dry run; the page cache is cleared after a change.
- ✨ **`check_kunena_seo_page`**: what a visitor who is not signed in (and a search engine) gets on a topic, an area or the forum index: canonical, descriptions, share tags, and the topic's structured data against Google's required fields.
- ✨ **`check_kunena_seo_topics`**: the same check over the newest topics, up to 25 at a time.
- Switching the plugin on or off stays with MCP for J's own `set_extension_enabled`.
- 🔒 Like the add-on's other tools they need Kunena administrator rights (core.manage on com_kunena); changing settings also needs the rights to edit plugins, and each change shows in Joomla's User Actions Log. The page checks fetch only this site, never return the address or subject of a page a guest can't open, read at most 3 MB, and need a Site address when the site's own name doesn't resolve to a public address. Found by an independent review of this release.

## 🚀 Version 1.0.2 (December 19, 2026)

Bug fixes, and one permission fix from an independent review.

- 🔒 **A category made by a category administrator keeps its parent's posting rights.** When a Kunena administrator of one category (not of the whole forum) made a sub-category, the new category's settings replaced the ones it takes from its parent, so who may start topics and reply fell back to Kunena's default (registered members). It now keeps the parent's, as in Kunena's own admin. This only happens on sites where Kunena's Joomla access integration is off. Found by an independent review of this release.
- 🔧 **New categories are marked with their address as the default.** Kunena keeps every alias a category has had in its aliases table, with a flag for the current one. Kunena's own save writes new rows with that flag off (in its admin too), while its sample data and forums built directly in the database have it on. `create_kunena_category` and `update_kunena_category` now set the flag on the category's current alias and off on its old ones, and say so in the result (`aliases`, `checks.alias_active`). `recount_kunena_statistics` sets it for every category whose current alias still has it off, so categories made with 1.0.1 are fixed by one recount. On a site whose forum URLs come from 4SEF, a new category also gets a note: clear the site cache and check its address answers 200.
- 🔧 **New categories get Kunena's index display settings.** Like a category saved in Kunena's admin, a new category now stores "show parent and children" for the forum index; values passed in `params` are kept.
- 🔧 **`check_kunena_health` finds Kunena 7.1's scheduled tasks.** It looked for task types starting with "kunena", but Kunena 7.1 names them `add.mailsqueue`, `purge.trash`, `remove.expiredbans`, `clean.pendingattachments` and `unsubscribe.inactiveusers`, so it said "No Kunena scheduled task exists" on sites that have them. It now lists them, and warns only when the mail-queue task is missing or disabled, or the "Task - Kunena" plugin is off.

## 🚀 Version 1.0.1 (December 8, 2026)

First public release (1.0.1; 1.0.0 was a test build that only ran on our own site). 62 tools for the **Kunena** forum (`com_kunena`), studied against **Kunena 7.1.1** and **Kunena Discuss 6.0.5 and 6.2.2** on Joomla 5.4 and 6.

### 🔐 Security (from an independent review of the 1.0.0 test build)

- **Kunena's own permissions now decide every forum action.** Kunena treats anyone in its administrator area as a global forum administrator, and these tools run Kunena there, so in 1.0.0 any account with an MCP write token could moderate, delete or ban like a forum administrator. Now each action is checked against the account's real Kunena rights (administrator, moderator of that category, or the post's author).
- Changing a poll needs the right to edit the topic's first post, as in Kunena's own form.
- Members can no longer give themselves a special rank, and their own signature follows Kunena's signature and new-member link rules.
- A category's icon, icon set and CSS class take only safe values (they are printed into the forum's pages); topic order and published state are checked.
- `set_kunena_config`: upload types that can run code (php, html, svg, js…) are always refused; upload rights, guest posting, the sender address and the offline / ban mail texts need a Super User; lists and numbers are type-checked. `upload_kunena_attachment` refuses those file types whatever Kunena's settings say, checks the size before decoding and writes nothing until the account may edit the post.
- The Kunena Discuss guard also covers topics an article names with `{kunena_discuss:N}` and topics that were moved or merged (it follows them to where they ended up); merging an article's topic into a hidden one is refused.
- Giving a post a past time is for moderators of the category only; Kunena's flood protection and topic-icon rule now apply; editing a post applies the same link and spam rules as posting.
- Members' email and IP addresses, in every tool, need Users: Manage (or are your own); private post parts need Kunena administrator rights (or are your own).
- Blocking a member now signs them out of the site as well; a ban's IP address must be a real IP address.
- `moderate_kunena_user_messages` "move" moves only the topics the members started (never other people's topics they replied in, never an article's topic), lists them in a dry run, and is capped per call; "trash" checks Kunena's delete right on each post.
- Subscribing other members needs edit rights and can't target a Super User unless you are one. Deleting an attachment's file only ever touches Kunena's attachments folder. Error text no longer passes raw server messages through. `query_kunena_table` reads only Kunena's and Kunena Discuss's own tables. `check_kunena_health` warns when Kunena's Joomla access integration is off.

### 🐛 Fixed before release

- **Kunena Discuss 6.2** — `start_kunena_discuss_thread` now works with Kunena Discuss 6.2 and later, which moved to Joomla's new plugin layout; before, it failed with a type error on those sites. Discuss 6.0 and 6.1 keep working as before. It also refuses articles the account can't view or that are outside their publishing dates.
- **A site where Kunena Discuss has not run yet** — `start_kunena_discuss_thread` and `set_kunena_discuss_link` ("link") create the plugin's table the way the plugin does on its first run, instead of failing with a database error.
- **Members who have never used the forum** — moderator rights, bans and karma can now be set for them (their Kunena profile is created, as Kunena's own user screen does); the MCP account's own profile is created on first use too.
- **Banning** no longer fails: Kunena 7.1.1's "recount banned users" query is broken on every database, and the ban itself already records everything it would.

### ✨ New

- **Posting as your own account** — `create_kunena_topic` and `create_kunena_reply` post through Kunena's own topic and post classes, with the same checks as its post form, an optional poll, private part, subscription, sticky / locked and a past posting time. A retry cannot post twice.
- **Kunena Discuss** — `start_kunena_discuss_thread` runs the Kunena Discuss plugin's own code to create an article's forum topic exactly as a visitor's first comment would, then posts the comment; `list_kunena_discuss_links` (with the articles that have no thread yet) and `set_kunena_discuss_link`.
- **Categories and sections** — list, read, create, update (alias, parent, access, who may start topics and reply, moderators), delete, reorder.
- **Moderation** — `move_kunena_topic` (move, merge, split, with or without a shadow), `set_kunena_topic_state` (sticky, lock, trash, restore, approve), `set_kunena_message_state` (the moderation queue), `update_kunena_message`, and permanent deletes with a dry run.
- **Polls, attachments, announcements, ranks, smilies, thank-yous, ratings, karma.**
- **Members** — list, read, profile fields, moderator rights, bans and blocks, and acting on all posts of a member.
- **Subscriptions, the notification mail queue, the activity log, private post parts.**
- **Maintenance** — `recount_kunena_statistics`, prune, synchronise users, clean up IP addresses, read and change any setting, read any Kunena table.

### 🏗 Architecture

- **Nothing emails anyone unless you ask.** Posting, approving and banning queue or send no mail by default; `notify: true` runs Kunena's own notification step. Every posting tool reports the notification queue before and after.
- **Kunena's own code does the work**, run as the MCP token's account inside an administrator application, so Kunena's permissions, counters, read marks, plugin events and activity integration behave as on the forum.
- **An article's Discuss topic is protected**: trashing, unapproving or deleting it (or its first post) is refused, because the article page fails when its topic is hidden.
- **A recount that works and checks itself.** Kunena 7.1.1's own Recount Statistics does not recount categories (it passes no category ids) and two of its helpers never run their last query; this one does the work and compares every category with a fresh count.
- Tools say when a change gives forum pages new addresses (4SEF builds Kunena's URLs on some sites).

### 📝 Kunena behaviour worth knowing

- Top-level categories are sections: they hold categories, not topics.
- Kunena 7.1 queues notification mail; its "Kunena" scheduled task sends the queue.
- Kunena 7.1.1 cannot change a poll vote correctly, so `vote_kunena_poll` only casts a first vote.
- Kunena's "delete banned users" tool deletes every blocked Joomla account on the site; it is not offered here.
