# MCP for Kunena — Changelog

## 📝 Unreleased (ships with this add-on's next release)

First release (1.0.0). 62 tools for the **Kunena** forum (`com_kunena`), studied against **Kunena 7.1.1** and **Kunena Discuss 6.0.5** on Joomla 5.4 and 6.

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
