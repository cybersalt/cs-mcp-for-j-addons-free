# MCP for JComments — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🚀 Version 1.0.3 (December 4, 2026)

- 🔧 **Runs on PHP 8.1 too.** It no longer needs PHP 8.2, so it works on every PHP version Joomla 5 supports. No tool behaves differently.
- 🔧 **`query_jcomments_table` now counts as a read.** It shows up, and works, when MCP for J is in read-only mode.
- 🔧 **Ready for MCP for J's file check.** The zip now lists every file it installs, with its size and checksum (`integrity.json`), so MCP for J can tell you when an update leaves one of this add-on's files missing or empty.
- 📝 **Clearer install messages.** They can now be translated, no longer quote a tool count that goes out of date, and end with links to MCP for J and its Support screen.
- 🌍 **Translations for 16 more languages:** Chinese (Simplified), Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish and Turkish.
- 🔧 **Every tool now says whether it only reads, deletes or can be safely repeated,** instead of leaving AI apps and MCP for J to guess from its name. Read-only mode keeps the same tools as before.

## 🚀 Version 1.0.2 (November 12, 2026)

- 🔒 **Security hardening.** Blacklist reasons and notes written by `mark_jcomments_spam` follow the same
  plain-text rule as JComments' own blacklist form.
- 🔧 **`set_jcomments_comment_state` with `notify: true` takes up to 20 comments per call**, since each
  one can email every subscriber of its article. Without `notify` the limit stays at 200.
- 🔧 **Joomla's Changelog button now works for this add-on.** On System → Manage → Extensions it shows this add-on's release notes.

## 🚀 Version 1.0.1 (November 5, 2026)

- 🐛 **`get_jcomments_comment` now says correctly whether the author is subscribed to the article.** It
  read a field on the comment that JComments' own form never fills in, so it always said "not
  subscribed", even for authors who ticked "Notify me of follow-up comments". It now checks JComments'
  subscription list for the author (by account, or by email for a guest).

## 🚀 Version 1.0.0 (October 29, 2026)

First release. 15 tools for **JComments** (`com_jcomments`, the exstreme/Jcomments-4 line for Joomla 4, 5
and 6). Studied against **JComments 5.0.6** and diffed against **5.0.5**. Driven end-to-end on Joomla
6.2.0 / PHP 8.3 with comments posted through JComments' own front-end form by guests and a registered
user, including nested replies and spam.

### ✨ New

- **Diagnostics** — `check_jcomments_health`, `get_jcomments_settings`, `query_jcomments_table`.
- **Reading comments** — `list_jcomments_comments` (newest first; filter by state, article, author, IP,
  date range, text, or the replies to one comment; optional spam score) and `get_jcomments_comment`
  (one comment with its whole thread, reports, author history and spam assessment).
- **Replying** — `create_jcomments_reply` posts a reply as the MCP token's own account, threaded exactly
  as JComments threads replies.
- **Moderation** — `set_jcomments_comment_state` (approve or unpublish, one or many) and
  `delete_jcomments_comments` (JComments' own delete, with a dry run).
- **Spam** — `check_jcomments_spam` (scores comments and names every rule that fired) and
  `mark_jcomments_spam` (unpublish or delete, and optionally ban the IP on JComments' blacklist).
- **Read-only lists** — `list_jcomments_objects` (commented articles with pending counts),
  `list_jcomments_reports`, `list_jcomments_subscriptions`, `list_jcomments_blacklist`,
  `list_jcomments_mail_queue`.

### 🏗 Architecture

- **Nothing emails anyone unless you ask.** JComments' own admin Publish button emails every subscriber
  of the article. Here, approving, replying, unpublishing, deleting and banning send nothing and fire no
  JComments plugin event by default. `notify: true` runs JComments' own notification code for that
  action, exactly as its admin or front end would.
- **Replies go through JComments' own comment table**, which computes the parent, thread, path and level
  columns from the comment being answered. A reply is refused rather than truncated when the thread is
  deeper than those columns hold, and an identical reply to the same comment is refused, so a retry
  cannot post twice.
- **Deletes go through JComments' own table too** and follow its delete mode: "delete" removes the
  comment and every reply beneath it with their votes and reports; "mark" leaves a "comment deleted"
  placeholder and keeps the replies.
- **Every spam flag explains itself**: links and their domains, known spam phrases, the site's own
  JComments censor list, a link in the author name, disposable email, repeated or shouted text, the same
  text posted elsewhere, a burst from one IP, blacklist hits, new authors, reader reports and poor votes.
  No rule looks at the language or script of the text.
- Unsubscribe hashes and mail bodies (which carry moderation links) are never shown.
- **Free**, because JComments is free.

### 📝 JComments behaviour worth knowing

- A fresh install enables comments in **no** category, so comments appear only on articles containing
  `{jcomments on}` until categories are chosen in JComments' settings. The health check says so.
- A fresh install uses the flat "list" view: no Reply button for visitors, replies shown in date order.
- Several permissions work the opposite way to their names: allowing "comment.captcha", "comment.flood",
  "comment.length_check" or "comment.terms_of_use" EXEMPTS a group from that check.
- Subscriber mail does not depend on the "enable notification" option, which only covers moderator mail.
- An IP ban never stops a logged-in visitor: JComments checks them by user id only. Bans have an expiry
  date field that nothing reads.
- On Joomla 6 without the "Behaviour - Backward Compatibility 6" plugin, saving an entry in JComments'
  admin Blacklist form stops with a blank page. The health check detects it; banning through
  `mark_jcomments_spam` is unaffected.

### 📦 Build

- Requires PHP 8.2+ and CS MCP for J. Installs disabled, with an explanation, when CS MCP for J is not
  present, and clears Joomla's caches after install.
