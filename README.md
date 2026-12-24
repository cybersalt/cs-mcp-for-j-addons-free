# cs-mcp-for-j-addons-free

Free MCP add-on plugins for [cs-mcp-for-j](https://github.com/cybersalt/cs-mcp-for-j) — the Joomla extension that turns a Joomla site into its own MCP server. The core installs as **CS MCP for J** (its Joomla Extensions Directory listing name) and shows as **MCP for J** in the Components menu; it was called "MCP for Joomla" before core 2.9.3.

Each plugin in this repo is a standalone Joomla system plugin that subscribes to cs-mcp-for-j's `onCsMcpRegisterTools` event and registers a set of MCP tools wrapping a specific third-party Joomla extension.

## What ships here

| Folder | Extension wrapped | Tools |
|---|---|---|
| `plg_system_csmcpforjakeebabackup` | [Akeeba Backup Core](https://www.akeeba.com/products/akeeba-backup-core.html) | Backup orchestration: list profiles, list / start / step / inspect / delete backups, manage archives. |
| `plg_system_csmcpforjreleasemanager` | [Cybersalt Release Manager](https://www.cybersalt.com/extensions/cs-release-manager) | Manage your own extension releases: list / get / create / update / delete Packages and PackageVersions, plus read-only views of installations and the activity log. |
| `plg_system_csmcpforjstageit` | [StageIt](https://www.php-web-design.com/products/stageit) | Staging environment orchestration: get status / prechecks / list backups, plus chunked start+continue tools for deploy / sync / remove / restore-backup. Each long-runner returns a resume_token so operations bigger than the PHP execution budget can be driven to completion across multiple MCP calls. |
| `plg_system_csmcpforjdpcalendar` | [DPCalendar Core](https://joomla.digital-peak.com/products/dpcalendar) by Digital Peak | ~43 tools covering the full DPCalendar Core surface: calendars, events (with recurrence), bookings, tickets (with check-in/out), locations, coupons, external calendar feeds (Google/iCal/CalDAV), tax rates, country lookup, plus dashboard + per-event booking + revenue reports. Writes go through DPCalendar's own AdminModels so notifications, capacity bookkeeping, fields, and tags fire correctly. |
| `plg_system_csmcpforjconvertformsfree` | [Convert Forms](https://www.tassos.gr/joomla-extensions/convert-forms) by Tassos Marinos | 30 tools: forms (list/get/create/update/duplicate/publish/delete), individual form fields (add/update/delete/reorder, with the field-type registry discovered from the install), submissions (list/get/correct/set state/delete, with answers resolved to their field labels), Tasks — the on-submission engine behind email notifications and app integrations — plus connections, task history and reporting. Works with **both the free and Pro editions**, and detects which one it is: Pro-only field types and apps light up automatically where present and are reported as locked where they are not. Pro-specific tooling ships separately in the Pro add-on repo. |
| `plg_system_csmcpforjpagebuilderckfree` | [Page Builder CK](https://www.joomlack.fr/en/joomla-extensions/page-builder-ck) by Cédric Keiflin | 30 tools across 7 categories over the five `#__pagebuilderck_*` tables: pages (CRUD, state, duplicate), the block tree parsed out of the `htmlcode` column (outline, per-block read, whole-content write, and surgical add / update / move / delete), rows and columns, styles and the page-to-style link, categories, saved elements, fonts (read-only), the `.pbck` backup history with restore, and a site-wide health audit. Works with **both the Light and Pro editions** and reports which it found. Pro-only tooling ships separately in the Pro add-on repo — and additionally refuses unless the vendor's own Pro build is installed. See below. |
| `plg_system_csmcpforjatsfree` | [Akeeba Ticket System](https://www.akeeba.com/products/ats.html) by Akeeba Ltd | 30 tools over the Core (free) edition's surface: tickets (list/get/create/update, status, public/private, assignment, delete), posts — the replies, including each ticket's opening message — invited collaborators, ticket managers and assignees, categories with their ATS-specific params, statuses, triage reporting (summary, stale tickets, per-agent workload), config and health diagnostics, plus a scoped table reader. Writes go through ATS' own `AdminModel`s so the status matrix, permission checks and notification emails all fire. Works with **both the Core and Professional editions**, detecting which via the vendor's own `ATS_PRO` constant. Pro-only tooling ships separately in the Pro add-on repo. See below. |
| `plg_system_csmcpforjacymailingfree` | [AcyMailing](https://www.acymailing.com/) by Acyba | 34 tools covering everything Starter can do, on every edition: lists, subscribers and subscriptions (people who unsubscribed are not re-added unless you say so), campaign drafts, a read-only send preview, confirm-gated test sends and queueing (a dry run by default, with an expected-recipient check; on MCP for J 2.17.0+ queueing is a restricted "Send mass mail" tool), queue pause and cancel, stats, list-overlap / duplicate / Events Booking sync reports, guarded config and a redacted table reader. Nothing mails anyone by default. Essential and Enterprise tools ship in the Pro repo. See below. |
| `plg_system_csmcpforjcommunitybuilder` | [Community Builder](https://www.joomlapolis.com) by Joomlapolis | 32 tools: members (Joomla account and CB profile), registration moderation (approve, reject, confirm, ban, block, with **every CB email held back unless `send_email: true`**), pending registrations, custom fields and their option lists (created and deleted through CB's own `FieldTable`, so the `#__comprofiler` column follows), profile tabs, connections, user reports, lists, CB plugins, validated config writes, a **registration-email audit** that catches an empty `[CONFIRM]` link, and a redacted table reader. CB core only. See below. |
| `plg_system_csmcpforjcpnbfree` | [Cookies Policy Notification Bar](https://www.web357.com/cookies-policy-notification-bar-joomla-plugin) by Web357 | 14 tools: the bar's position, behaviour, colours and button order, consent-cookie settings, the Cookies Manager, menu visibility, cookie categories and declarations, default-language texts, and diagnostics including a rendered-page check. Works with both editions and refuses to write Pro settings on the free build. Pro tools ship in the Pro repo. See below. |
| `plg_system_csmcpforjfailedloginsfree` | [Failed Login Attempts](https://www.web357.com/failed-login-attempts-joomla-plugin) by Web357 | 20 tools: the log of sign-in attempts with totals, why somebody can't get in, blocked IP addresses, locked accounts, the options, the block page, the order of the sign-in plugins and a health check. Works with the free and the Pro edition. |
| `plg_system_csmcpforjgsdfree` | [Google Structured Data](https://www.tassos.gr/joomla-extensions/google-structured-data) by Tassos | 16 tools: schema.org items for Joomla articles (create, change, copy, publish, delete) with fields and rules, content types and sources, a page check and a health check, site settings, and the integration for Joomla articles. Works with the free and the Pro edition. |
| `plg_system_csmcpforjacffree` | [Advanced Custom Fields](https://www.tassos.gr/joomla-extensions/advanced-custom-fields) by Tassos | 15 tools: field types with all their options, fields (list, read, create, change), values on articles, contacts, users and categories in the format each type needs, rows of repeatable fields, a preview, options and a health check. Works with the free and the Pro edition. |
| `plg_system_csmcpforjjlogsfree` | [JLogs](https://www.web357.com/jlogs-extension-for-joomla) by Web357 | 8 tools: list the log files, read them from the end by level, date or text, search all logs at once, count errors and warnings, the list's columns and order, and a health check. Secrets it recognises are hidden. Works with the free and the Pro edition. |
| `plg_system_csmcpforjfix404free` | [Fix 404 Error Links](https://www.web357.com/fix-404-error-links-joomla-component) by Web357 | 20 tools: the 404 log, redirects (list, create, update, publish, order, delete), an address tester, CSV import and export, import from Joomla's own redirects, dashboard, options and a health check. Works with the free and the Pro edition. |
| `plg_system_csmcpforjflexbanners` | [FlexBanners](https://extensions.joomla.org/extension/flexbanner/) by Inch Hosting | 26 tools: banners (list, get, create, update, state, reset counters, delete), locations (ad groups), `mod_flexbanners` modules including **`create_flexbanners_location_module`, which makes a new location plus a cloned module in one call (the "add another row of ads" job)**, click-through links, clients, size presets, impression and click statistics, and a health check that names every banner that is not showing and why. Built against 5.1.10, checked against 6.0.05. See below. |
| `plg_system_csmcpforjmaximenuckfree` | [Maximenu CK](https://www.joomlack.fr/en/joomla-extensions/maximenu-ck) by Cédric Keiflin | 11 tools: modules, styles and their custom CSS (written to the style row the menu actually renders, with the editor's second copy kept in step), the compiled-CSS cache, each menu's mega-menu column layout worked out the way the renderer does, and a panel-overflow check. Works with **Light and Pro**. Writing per-item mega-menu settings is Pro-only and ships in the Pro repo. See below. |
| `plg_system_csmcpforjj2commerce` | [J2Commerce 6](https://www.j2commerce.com) by J2Commerce, LLC | 43 tools across 10 categories: products (the article-backed product row and its variants: list, assembled get, create-from-article, targeted product and variant updates, delete through the vendor's own cascade), tier/group/date prices, stock through J2Commerce's atomic stock writers, orders (list, full get, statuses, status change through the vendor's own `updateOrderStatus` with a side-effect dry run, private or customer-visible notes, tracking), customers assembled from addresses **and** orders, coupons with derived usage, gift vouchers with vendor-derived balances and masked codes, store lookups (currencies, countries/zones, geozones, manufacturers, options, shipping, payment methods with credentials withheld), sales and best-seller reports, and diagnostics including a tax-chain audit for silent zero tax. J2Commerce 6 only, not J2Store 4. See below. |
| `plg_system_csmcpforjjdownloads` | [jDownloads](https://www.jdownloads.com) by Arno Betz | 17 tools: categories (list, get, create, update, with rename and move carrying each category's folder on disk), downloads (list, get, create, update, publish/unpublish, delete) with their file metadata and download counts, attaching a file from the jDownloads upload folder, read-only licences, user-group limits and effective permissions, a health check that compares the database with the disk, and a redacted table reader. Built against 4.1.7 (J4/J5/J6). See below. |
| `plg_system_csmcpforjgantry5` | [Gantry 5](https://github.com/gantry/gantry5) by Tiger12 | 21 tools: themes, outlines (list, full inheritance chain, duplicate as a copy or inheriting), which pages use which outline and assigning them, layouts with inheritance resolved, particle settings per outline (single instances and particle-type defaults), module positions and module instances per outline with the Joomla modules each renders, Styles, Gantry 5 Particle modules, backups with restore, cache clearing and a health check including Joomla 6 support. Every value says whether it comes from the outline, the Base Outline, the theme or the blueprint; every change is checked against the blueprint and backed up first. See below. |
| `plg_system_csmcpforjjcomments` | [JComments](https://github.com/exstreme/Jcomments-4) (exstreme) | 15 tools: list comments newest first (by state, article, author, IP, date, text or parent), one comment with its whole thread, reports, author history and a spam assessment, **approve or unpublish in bulk, reply as your own account with JComments' own threading**, delete the way JComments does (whole sub-thread, or "mark deleted", with a dry run), a spam scan that **explains every flag**, unpublish/delete/IP-ban spam in one call, a health check, settings with the real permission matrix, and read-only subscriptions, blacklist, reports, mail queue and a redacted table reader. **Nothing emails anyone unless `notify: true`.** See below. |
| `plg_system_csmcpforjpageprotector` | [Cybersalt Page Protector](https://www.cybersalt.com/extensions/page-protector) | 15 tools: the dashboard's health checks (including whether the captcha can actually run), every option with menu items, modules and user groups resolved to titles, validated settings changes saved through Joomla's own Options save, protected pages and modules added or removed one at a time, a CIDR-aware IP allow-list, resetting every visitor's pass, and the event log with 24-hour stats, most-challenged IPs, filters and deletes. Needs Page Protector 0.2.0+. See below. |
| `plg_system_csmcpforjcslearningloop` | [CS Learning Loop](https://www.cybersalt.com/extensions/learning-loop) | 40 tools over the whole extension: topics, which articles are in them and in what order; article and topic quizzes with every question type (the Pro ones when CS Learning Loop Pro is installed) and each quiz's own settings; adding many questions at once from plain text; a guided quiz builder that writes questions from the article itself; a preview of what visitors get and marking of test answers, with nothing saved; learners' results, progress and statistics; marking written answers (Pro); Options, setup and a health check. Correct answers go only to people allowed to see them. Needs CS Learning Loop 4.1 or later. |
| `plg_system_csmcpforjoverridechecker` | [Cybersalt Override Checker](https://github.com/cybersalt/cs-override-checker) | 12 tools for reviewing the template overrides Joomla flags after an update, from any MCP client, browser chats included: the flagged overrides with both file paths, the override and core files read whole, **fixes applied through Override Checker, which backs the file up first**, one-row dismissals, backups with restore, and review sessions saved where the site owner can read them. A fix is refused unless it names the sha256 of the file it was built from, and a `.php` fix that does not parse is refused. Needs Override Checker 2.6.1+. See below. |
| `plg_system_csmcpforjcslearning` | **Cybersalt's own** [CS Continuous Learning](https://www.cybersalt.com) | 40 tools covering every screen of CS Continuous Learning 3.0 and CS Continuous Learning Pro (including Pro's Written Answers queue and Link your account), plus a **quiz builder**: ask your AI app to make a quiz for an article and it interviews you like a teacher's assistant (how many questions, which types, how hard, who it's for), writes the questions from the article, shows them to you and adds them once you agree, starting from the defaults in CS Learning's Options → Quiz Builder (also offered as the prompt "Create a quiz for an article" with MCP for J 2.17.0+). The rest: topics with every field of the topic form, articles in topics and their order, each article's quiz questions (all four types, Multiple Choice with several right answers, the "Paste All Questions" format, fixed question ids), topic quizzes with picked questions, a **preview of exactly what a guest or a given user gets, with no answers in it**, marking without saving, saved attempts, each learner's dashboard, pass rates and the hardest questions, Options, the setup wizard and the Support form. Uses CS Learning's own permissions, and Joomla's "Edit Custom Field Value" for quiz changes, as the article editor does; **correct answers only reach people who may edit that article or have Write**. Needs CS Continuous Learning 3.0.0+. Free, because CS Continuous Learning is free. |
| `plg_system_csmcpforjadvancedmodulesfree` | [Advanced Module Manager](https://regularlabs.com/advancedmodulemanager) by Regular Labs | 22 tools: what actually decides where each module shows, Condition Sets with their rules for every type the Free edition runs, **attaching one set to many modules in one call and finding modules with identical rules**, converting Joomla's own assignments to sets, and a health check. Works with **Free and Pro**. Extra fields, HTML around modules and the Pro rule types are in the Pro repo. See below. |
| `plg_system_csmcpforjproclaim` | [Proclaim](https://github.com/Joomla-Bible-Study/Proclaim) by the CWM Team (Christian Web Ministries) | 162 tools covering every Proclaim feature: messages with their teachers, scriptures and topics (including **"sermons on Romans 8"** scripture search), media files with chapters, captions and protected storage, series with episode renumbering, teachers, topics, locations, message types, servers (credentials never shown), podcasts with feed building, validation and Podcast Index, templates and template code, comments, YouTube playlists, analytics, the System Health report, settings, permissions, setup wizards (AI Assist included), backups, migrations and Proclaim's maintenance tools. Every tool checks Proclaim's own permissions and saves through Proclaim's own models with its REST API's rules. Tested with Proclaim 10.7.16; needs MCP for J 2.15.0+. See below. |
| `plg_system_csmcpforjvmtettemplates` | **Cybersalt's own** [VMT](https://virtuemarttemplates.net/) and [ET](https://energizethemes.com/) Joomla templates | 15 tools across 5 categories. The flagship is **override drift detection**: a VMT template ships frozen copies of VirtueMart core view files under `templates/<element>/html/com_virtuemart/`, and when VirtueMart updates those copies rot silently — no error, no log, the shop simply stops gaining features. `check_vmtet_override_drift` compares every override against the core file it shadows and classifies it orphan / possibly stale / diverged / identical; `diff_vmtet_override` shows exactly which upstream lines an override is missing. Plus template inventory, `<config>` schema dumps, schema-**validated** param writes, settings **export / import** (the same settings file as the template's own Export / Import Settings tab: colours, choices, sizes and switches only, never text, code or pictures), changelog extraction, a health audit, and legacy-path file read/write. Free, because buying the template is what pays for it. See below. |
| `plg_system_csmcpforjkunena` | [Kunena](https://www.kunena.org) forum by the Kunena Team, with [Kunena Discuss](https://github.com/Kunena/Kunena-Addons) | 67 tools covering the Kunena forum: post topics and replies as your own account (polls, private parts, subscriptions), start an article's **Kunena Discuss** thread with the plugin's own code, categories and sections, moderation (move, merge, split, sticky, lock, approve, trash, delete), polls, attachments, announcements, members, moderator rights, bans, karma, ranks, smilies, subscriptions, the notification mail queue, the activity log, settings, and maintenance (a recount that checks itself, prune, sync users, clean up IPs), and our free [CS Kunena SEO](https://www.cybersalt.com) plugin (status, settings, and a check of what a search engine gets on any forum page). Every action is checked against the account's own Kunena rights; nothing emails anyone unless you ask; an article's discussion topic can't be hidden by accident. Built against Kunena 7.1.1 and Kunena Discuss 6.2.2; needs MCP for J 2.16.0+. Free, because Kunena is free. |
| `plg_system_csmcpforjhikashop` | [HikaShop](https://www.hikashop.com) by Hikari Software | 100 tools covering everything HikaShop **Starter** can do, on every edition: products with their prices, categories, related products, files and images (uploads go through HikaShop's own file storage: PHP and HTML refused, images checked, SVG cleaned), characteristics and variants (generate, set the default, edit one), categories, customers and addresses, orders (create, add or change lines with totals worked out by HikaShop, status changes with or without the customer e-mail, notes, address changes), discounts and coupons, zones, currencies, tax rates and rules, shipping and payment methods (secrets shown only as set / not set), warehouses, order statuses, badges, reviews, custom fields, read-only mass actions, logs, a sales report, settings, a health check and a redacted table reader. `complete_hikashop_install` finishes an install made without opening HikaShop. Every tool checks HikaShop's own permissions, including Business's access levels, which apply to Super Users too. Built against HikaShop 6.8.4. Business / Essential extras are in the Pro repo. Free, because HikaShop Starter is free. |
| `plg_system_csmcpforjphocagallery` | [Phoca Gallery](https://www.phoca.cz/phocagallery) by Jan Pavelka | 46 tools covering every Phoca Gallery screen: categories with their front-end view / upload / delete rights, owners and upload folders; images with tags, two links, geo, a YouTube video and metadata; **uploading images through Phoca Gallery's own upload check** (type, size) and a check for PHP or script code in the file; Multiple Add (folders become categories, their images become images); YouTube and Imgur imports; thumbnails made, remade, rotated or deleted; batch move / copy; ordering; category and image comments and ratings (also posting and voting as your own account); Phoca Gallery's tags; user avatars and approval; styles (CSS); Options; a health check and a redacted table reader. Works around three traps in Phoca Gallery's own code: its thumbnail page that ends the request, its image save that drops tags, and its Imgur import that first removes every image in the category. Tested with Phoca Gallery 6.1.9 on Joomla 6 and 5.1.3 on Joomla 5. Free, because Phoca Gallery is free. |

### A note on the Proclaim add-on

**Planned with Proclaim's maintainer.** The add-on came out of [Proclaim discussion #2420](https://github.com/Joomla-Bible-Study/Proclaim/discussions/2420), where Brent Cordis (CWM Team) wrote up how an MCP add-on for Proclaim should behave. It needs MCP for J 2.15.0 or later, the version that fixed the points he raised.

**Proclaim's rules, in-process.** An MCP request is an API request to MCP for J, not to Proclaim, so Proclaim's REST controllers and Joomla's `core.api` check on Proclaim never run for it. Every tool reuses Proclaim's own classes instead: its admin models (campus and access-level filtering, its own `canEditState()` / `canDelete()`), its REST views' field lists, its REST write rules (no `created_by` or permissions without Configure ACL & Options; without Edit State a record is saved unpublished and marked for review) and its action-log keys, which read "(via API)".

**Who may read is a setting.** The plugin's "Who may read" option chooses Access Administration Interface on Proclaim (the default), Access Web Services on Proclaim, or both. Access Web Services alone opens only what Proclaim's REST API offers; every tool that copies a back-end screen also needs Access Administration Interface. Writes always need Proclaim's own Create, Edit (Edit Own for messages), Edit State or Delete, and the Administration, backup, migration and template-code tools are for Super Users, as in Proclaim.

**Secrets stay hidden.** Server credentials, API keys, OAuth tokens and AI provider keys are shown only as "set" or "not set" and can only be written by a Super User. Commenter e-mail addresses are never returned, and comment text, referrers and UTM values are labelled as visitor input.

**Destructive and outside-world tools ask first.** Backups, restores, migrations, archiving, asset and image repairs, playlist pushes and Podcast Index submissions preview by default and act only with `confirm: true`. Media file paths and podcast feed names are kept to media and document files outside Joomla's code folders.

### A note on the Akeeba Ticket System add-on

**The most important thing about this add-on is a table it refuses to read.**

`#__ats_managernotes` holds private, staff-only commentary on tickets. It is a Pro feature, and on a Core install the natural assumption — the one that holds for every other Pro-only ATS table — is that it is empty. It isn't necessarily. ATS creates every table unconditionally at install time with no edition branching at all, and a site that ran Professional and later dropped to Core **keeps every note it ever wrote**, because a downgrade removes code, not data.

ATS itself fails closed there. `TicketTable::managerNotes()` returns `[]` on the edition check *before* it builds a query, so on Core those rows are invisible in the UI no matter who is looking. A generic `SELECT` would not fail closed. So this add-on has no manager-notes tool, the table is absent from `query_ats_table`'s allowlist and is refused by name rather than by a generic "unknown table", and `check_ats_health` reports only a **count** of such rows — never their content — so an operator learns their site is holding data the UI will never show them, without the tool being the thing that discloses it.

**The edition gate is a constant nobody defines for us.** Roughly thirty-five places in ATS branch on `defined('ATS_PRO') && ATS_PRO`. That constant is set by `Dispatcher::loadVersion()`, which runs only when Joomla dispatches `com_ats` through its own entry point — which an MCP tool call never does. Left alone the constant is simply *absent*, and absent reads as Core everywhere: on a genuine Pro site we would report attachments and manager notes as unavailable on an install that has them, and `ControlpanelModel.php:67` reads the constant bare, which on PHP 8 is a fatal rather than a notice. The boot trait therefore replicates `loadVersion()` exactly, `version.php` include and `is_dir(src/CliCommand)` fallback both. It never defines `ATS_PRO` to `'1'` on its own initiative — re-implementing the vendor's gate is the point, and the Pro-only surface belongs in the Pro add-on, not in a workaround here.

**Booting the component is not optional.** ATS ships its own `vendor/` tree and the only place it is ever required is `services/provider.php:37`. HTMLPurifier lives in there and `Helper\Filter::filterText()` is on the save path for every ticket and post. Touch an ATS class without `bootComponent('com_ats')` first and the write fatals on a missing class with nothing in the log to explain it.

**Three columns that don't mean what they say.** A ticket's `modified` / `modified_by` are "last reply", not "last edited" — the usual assignment is commented out in both `TicketTable::onBeforeStore()` and `TicketModel::prepareTable()`, with a comment saying so, which is why the reports compute real activity from the newest enabled post instead. `#__ats_tickets.timespent` is derived, recomputed by `PostTable::onAfterStore()` as a `SUM` over *enabled* posts, so writing it directly is pointless and unpublishing a post only reduces the ticket total on the next reply. And `#__ats_posts.attachment_id` is a comma-separated list in a singular-named `VARCHAR(512)`, not a foreign key — it can disagree with `#__ats_attachments.post_id`, which is an `INT(11)` pointing at a `bigint`.

**Posting to a closed ticket is very nearly a no-op**, and silently so: `onAfterStore()` skips the whole status / `modified` / `timespent` block when the status is already `C`. The row lands, nothing else moves, and nobody is notified. `add_ats_post` surfaces that rather than letting a reply disappear into a closed ticket.

**Tickets have no `access` and no `language` column** — both are inherited from the category — so no write tool offers to set them. And because `catid` is a bare `bigint` with no foreign key, every category join carries `extension = 'com_ats'`; without it, a ticket pointing at a `com_content` category joins happily and reports nonsense.

**Visibility is never hand-rolled.** Every read tool runs each candidate row through `Permissions::getTicketPrivileges()` even when the list query already filtered it. ATS 5.6.0 shipped specifically to fix a disagreement between the list query and the single-resource check, where a ticket the collection endpoint correctly omitted was served happily by the single-resource endpoint through the JSON:API — private tickets leaked. Re-deriving that predicate by hand is how you re-create that bug.

**Deliberate omissions:** everything Pro-gated in the vendor's own code — attachments, canned replies, auto-replies, manager notes, user tags (distinct from ticket tags, which are Joomla-native and Core), the Timecard, the Log, scheduling/CRON, the email-template manager UI and the mail gateway. Also the `onAts*` plugin events, which only fire on Pro, and the usage-statistics collector, which is anonymous phone-home to Akeeba rather than a reporting feature.

### A note on the Page Builder CK add-on

Light and Pro are the **same codebase** — same `com_pagebuilderck` element, same version number, same five tables. The manifest carries `<ckpro>0</ckpro><variant>free</variant>`, and the entire Pro licence system is one line in `administrator/helpers/pagebuilderck.php`:

```php
if (file_exists(PAGEBUILDERCK_PATH . '/pro')) { … }
```

No key, no download id, no phone-home. Unlike SP Page Builder — whose `isProVersion()` is hardcoded `true` in the Free build and therefore lies — this probe is honest, so one add-on serves both editions cleanly.

Three findings shaped the design.

**Content is raw HTML, not JSON.** A page is markup in a `htmlcode` column, and every block option is an HTML *attribute* on an empty sibling `<div class="ckprops">`, indexed by a `fieldslist` attribute. There is no encoder to normalise what gets written, so the parser contract is load-bearing. The tools parse with Page Builder CK's **own bundled `simple_html_dom`** rather than DOMDocument or a vendored copy — it is GPL, already on disk, and is literally the parser the renderer uses. Two of that library's *default* arguments corrupt real stored pages: `$lowercase` rewrites the `viewBox` in the Tabler SVG icons that ship inside real content (SVG attribute names are case-sensitive), and `$stripRN` eats the whitespace between blocks. Even at the correct flags the parser drops trailing whitespace, so the edges are captured and re-applied by hand. That combination round-trips all four of the vendor's own shipped `.pbck` sample pages byte-for-byte, and every write additionally re-checks losslessness first and refuses rather than silently altering markup nobody asked to change.

**A missing addon fails OPEN, not blank.** This is the opposite of SP Page Builder. When no enabled plugin provides a block's `data-type`, `renderElement()` returns `''` (`site/models/page.php:645-646`) and `replaceElement()` falls through to `return $e->innertext` (`:575`) — so the block renders its inner markup as static HTML with its CSS still applied, with no error and no log line. Light ships 11 of the 29 addons, and `heading` and `button` are Pro-only. A page using them looks almost right while being inert. The rendered output therefore cannot tell you an addon is missing, so the tools cross-check every `data-type` against the enabled plugins and **warn rather than refuse** — the content is not broken, only inactive.

**Style options written by a tool are inert until a human re-applies.** `administrator/helpers/stylescss.php`, which turns `.ckprops` attributes into a block's `#id`-scoped CSS, is included only by admin views and the editor's AJAX endpoints — never by the site renderer. So changing a padding, background or effect attribute changes nothing visible until someone opens the page in the builder and saves. *Functional* options are different and apply immediately, because the addon's render handler reads them at render time. Every tool that writes options says which kind it just wrote.

Three quirks the tools absorb rather than hide:

- **There is no `styles` column.** The vendor's admin model reads and writes one, but it does not exist and the write is silently dropped. The real page-to-style association is a comma-separated id list in `div.pagebuilderckparams[data-styles]` *inside* `htmlcode`.
- **The editor destroys out-of-band column writes.** `controllers/page.php:59-67` hardcodes `alias`, `ordering`, `state`, `catid`, `created_by` and `access` on every save, so anything written there survives only until the next human Save. Every tool touching those columns says so in its response.
- **The `.pbck` snapshot is taken *before* its own save**, two lines above the store, so the newest backup is the *previous* version — "restore the latest backup" is an off-by-one that silently discards a save. A direct column write makes no snapshot at all.

`#__pagebuilderck_styles` uses `text` (64 KB), not `longtext`, so oversized style content is refused up front rather than silently truncated by MySQL; and all five tables are `utf8mb3`, so astral characters are rejected before they can truncate a value mid-write.

**Security note.** Page Builder CK below **3.6.5** carries known, actively exploited remote-code-execution flaws. CVE-2026-56290 (CVSS 10.0) is on the CISA Known Exploited Vulnerabilities list with public mass-exploitation tooling, and 3.6.0 only partially closed it — 3.6.3 and 3.6.5 fixed two further RCE/SQLi issues. The installer warns on any version below 3.6.5. Font handling is the attack surface, which is why `list_pagebuilderck_fonts` is read-only and there is deliberately no font write tool.

### A note on the J2Commerce add-on

This covers **J2Commerce 6** (`com_j2commerce`, `#__j2commerce_*`), the Joomla 5/6 rewrite. It does not cover J2Store 4 (`com_j2store`), which has a different database. It is free because J2Commerce 6 has no Pro edition gate: `isPro()` gates no capability whatever `version.php` sets it to, and the vendor sells paid apps instead.

Want AI for J2Commerce's paid apps (subscriptions and more)? J2Commerce sells [its own MCP extension](https://www.j2commerce.com/extensions/apps/mcp-server). Our free add-on covers the J2Commerce core. There is no Pro J2Commerce add-on in the Pro repo.

**The architecture follows one vendor fact.** J2Commerce's `ProductService::saveProduct()` treats a save as a complete admin form, so every field it is not given is forced to zero: price, weight, dimensions, tax profile, manufacturer, sale limits, and child-variant stock (`src/Model/Behavior/Simple.php:133-166`, `Variable.php:342-367`). No tool here ever calls it with a partial product. Reads are plain SQL. Writes either call J2Commerce's own narrow, side-effect-correct methods (`OrderModel::updateOrderStatus()`, which is exactly what J2Commerce's REST status endpoint calls; `InventoryHelper::adjustStockAndAvailability()`; `VoucherModel::adjustBalance()`; `ProductService::deleteProduct()`) or do a targeted update of the named columns. Tax profiles and geozones are read and audited (`check_j2commerce_tax_setup`) but never written, because J2Commerce saves them by deleting every rule and re-inserting with no transaction.

A J2Commerce product **is a Joomla article**: the article title is the product name, price and SKU live on the master variant, and stock lives in `#__j2commerce_productquantities`. `create_j2commerce_product` attaches a product to an existing article exactly as J2Commerce's own "create from article" action does. Verified on the storefront: the product renders with its price, SKU, stock and add-to-cart button.

Behaviour found by driving a real checkout and admin on 6.6.5:

- **Guest checkout saves no address row**, so J2Commerce's own Customers screen never lists guest buyers. The customer tools build from orders too.
- **"Notify" is recorded even when nothing is sent.** Moving an order to Delivered with notify on a stock install marks it notified, but no template exists for that status. `set_j2commerce_order_status` predicts which templates can fire and reports the "notified with subject" rows J2Commerce writes when mail actually goes out. The administrator-notification row is stored customer-visible.
- **The coupon "User Group" and "Limit to X items" fields are silently discarded.** The form, table and model all handle them, but no 6.6.5 SQL creates the columns. Joomla's database driver drops unknown properties, so the admin save reports success and nothing is stored.
- **Stock release is hardwired to status ids 3, 5 and 6** (`InventoryHelper.php:986-996`), while the rest of J2Commerce treats status ids as install-dependent. Custom statuses always hold stock.
- **The store-wide "Enable inventory" switch does not control stock**: `isManagingStock()` hardcodes it on. Each variant's "Manage stock" decides; the switch only gates unpaid-order cancellation.
- **An advanced price applies only when below the base price**, and `customer_group_id` 0 matches no shopper. Both are refused up front.

**Secrets.** The guest order-view `token`, raw gateway `transaction_details`, stored payment profiles, IPs, `queue_key` (cron secret and payment-hash HMAC key) and the download ID are never returned. Voucher codes are masked unless explicitly revealed with edit permission. J2Commerce's own `GET /v1/j2commerce/config` returns `queue_key` and `downloadid` in cleartext, and its voucher REST list returns full codes.

### A note on the AcyMailing add-on

**The edition is one configuration row.** AcyMailing's Starter, Essential and Enterprise builds are almost the same code. Every feature check calls `acym_level()`, which reads `#__acym_configuration.level` and drops an expired trial back to Starter. This add-on covers everything Starter can do and works on all three editions. Essential and Enterprise features ship in the Pro repo, gated on `acym_level()`. The config tool here refuses to write `level`, the licence fields, or values AcyMailing only allows on a higher edition.

**Nothing mails anyone by default.** Confirmation, welcome, goodbye and admin-notification emails are all off unless a flag asks for them. `queue_acym_campaign` is a dry run unless it gets `dry_run: false`, `confirm: true` and an `expected_recipients` that equals the live, deduplicated count. Test sends need `confirm: true` and go to at most five addresses. Campaigns that use a segment or an A/B test are refused, because their recipient count can't be predicted.

Behaviour worth knowing:

- **Subjects and bodies are stored double-encoded**, so raw SQL shows "café" as "cafÃ©". The tools decode and encode the same way AcyMailing does.
- **A partial save blanks fields.** Saving a list without every field empties its description and translations, and a mail does the same to its access restriction. Write tools load the row first.
- **Under the API, campaign and subscriber deletes silently skip anything the token owner didn't create.** The delete tools report what was actually removed.
- **The subscriber counts stored on each list are a cache and usually wrong.** Every count here is computed live.
- **`check_acym_eventbooking_sync`** checks that Events Booking registrants have reached their AcyMailing list. Syncing them there is the practical fix for Events Booking's Mass Mail not deduplicating across events.
- **It can't be installed through `install_extension`.** AcyMailing's package script calls the router, which doesn't exist under the API app. Install it from the Joomla admin.

Tool names use the `acym_` token: `php tests/verify-addon.php plg_system_csmcpforjacymailingfree acym_`.

### A note on the Community Builder add-on

**CB's own code does not survive Joomla's API application as-is.** Every CB email builds its `[CONFIRM]` link through `getMenu()`, which throws under the ApiApplication. Approving a member would store the approval, unblock them, and then die before the welcome email. So every CB call here runs inside a temporary AdministratorApplication, which is the context CB's moderation code is written for.

**No tool sends mail by accident.** A listener on CB's own `onBeforeSendMail` event holds back every email unless the caller passes `send_email: true`. Every attempted email is returned in the response as CB built it, with confirmation codes and generated passwords masked. Under the API app CB's site URL ends in `/api`, so the listener also rewrites every link in the email before anything is sent.

Behaviour found by driving CB 2.12.0 live:

- **With "Generate Registration Passwords" on, approving or confirming a member replaces their password.** Only the welcome email delivers the new one, so those tools refuse unless `send_email` is true.
- **`[CONFIRM]` renders as nothing when email confirmation is off.** `get_cb_registration_config` flags it, and also catches confirmation with no Pending email, generated passwords that no email delivers, and approval alerts that no moderator receives.
- **Deleting a field drops its column and every member's answer**, despite a comment in `FieldTable::delete()` saying the data is kept. `delete_cb_field` requires `confirm_data_loss`.
- **The first CB save of a user created outside CB writes a stray activation code into `#__users.activation`.** `update_cb_user_fields` first creates the profile row the way CB's Synchronize Users does.
- **Members store an option's text, not its id**, and CB's option save deletes whatever isn't resubmitted. So `set_cb_field_values` takes the complete list and refuses to orphan members' answers.
- **A CB ban hides the profile but does not stop login.**

CB core only; CB's paid add-ons are not covered. The confirmation code, registration IPs, password columns, CB plugin params and the Joomlapolis install key are never returned. Tool names use the `cb_` token: `php tests/verify-addon.php plg_system_csmcpforjcommunitybuilder cb_`.

### A note on the Cookies Policy Notification Bar add-on

**Covers what the free edition can do, and works on both.** The edition is read from the manifest's `<variant>` tag and Web357's own `isProVersion()` flag (the flag wins if they disagree). Blocking rules, consent logs, GeoIP, multilingual texts and import/export are Pro features and ship in the Pro repo. On a free install, the tools here refuse to write Pro-only settings.

**If CPNB's system plugin is disabled, its own settings save wipes the configuration.** One save took the settings from 434 keys to 2, and the dashboard still looked normal. The tools pass the stored settings to the save themselves, and refuse unknown keys because CPNB drops them silently. `check_cpnb_frontend` fetches the home page and checks that the bar reflects the saved settings.

### A note on the FlexBanners add-on

**On Joomla 6, FlexBanners itself needs "Behaviour - Backward Compatibility 6".** In both 5.1.10 and 6.0.05, `FlexbannersComponent.php` opens with `defined('JPATH_PLATFORM') or die`, and Joomla 6 defines that constant only in the compatibility plugin. Without it the component dies silently on load: a page showing banners returns HTTP 200 containing nothing but `<div class="flexbannergroup">`. If the module gets there first, it fails with `Class "JRoute" not found`. `check_flexbanners_health` reports both. The tools themselves never boot the component, so they work either way.

**Every banner tool says whether the banner will actually show.** mod_flexbanners' query is strict and silent. It requires a valid size and category, `state = 1` and `finished = 0`, and a language of `*` or the site's *default* language, not the page's. It also shows exactly one location per module. The tools apply the same rules and name the one that fails.

**Writes are targeted SQL.** FlexBanners' own banner save can't be driven from outside its admin form. It stores every article restriction as article 0, always clears "finished", and turns an unknown category id into a new category. Module rows go through Joomla's own module model. `create_flexbanners_location_module` makes a new location and a cloned module in one call, which is the "add another row of ads" job.

Other behaviour:

- **Expiry and limits:** 5.1.x never enforces end dates or impression/click limits. 6.x enforces them on every page view and re-publishes unpublished banners whose start date has passed.
- **Clicks aren't bot-filtered.** Impressions are, so click-through can exceed 100%.
- **Statistics are lifetime totals.** FlexBanners keeps no per-day history.

### A note on the Maximenu CK add-on

**Covers Light and Pro; per-item mega-menu writes are Pro.** Light and Pro are separate builds, and the edition is read from the `<ckpro>` flag in the installed component manifest, the way Maximenu's own installer reads it. In Light's menu manager, every per-item mega-menu control (columns, widths, rows, submenu size, icons, modules) shows "Pro only" instead of saving. So this add-on *reads* those settings, and writing them ships in `csmcpforjmaximenuckpro`.

**Custom CSS lives twice on the style row.** `customcss` holds the raw copy, where `|ID|` becomes the bare menu id, so only `#|ID|` rules work there. Maximenu's style editor also appends a second copy to the end of `layoutcss`, where only bare `|ID|` rules work. Writing `customcss` alone leaves the old rules live. `write_maximenuck_style_custom_css` keeps both copies in step, and a later editor re-save leaves the row byte-identical. The module's own `customcss` param is dead code in v9+.

**The compiled CSS file has no cache-buster.** Maximenu links `maximenuck_<id>.css` with no version query, so a CDN keeps serving the old file. With "Load compiled CSS = Yes", the file isn't rebuilt at all until it's deleted. Every CSS write and `clear_maximenuck_compiled_css` return the exact URL to purge.

**Column arithmetic:** the panel width is the sum of every column's width across all rows. The first child must be marked as a column start, or column 1 is unsized and the last columns drop underneath. `check_maximenuck_panel_overflow` works the panel width out the way the renderer does.

### A note on the jDownloads add-on

**Every category is also a folder.** jDownloads keeps its own nested set of categories, not Joomla's, and gives each one a folder under its upload folder; a download's file lives in its category's folder. Renaming or moving a category is therefore a disk operation as well. The tools check the disk before writing anything (old folder present, new name free, not into its own branch), move the folder with a single rename so everything below it moves intact, and then check the database against the disk. jDownloads' own move routine does not do that reliably beyond one level.

**jDownloads' admin save can't be driven from outside its form.** Run that way, its download save blanks the author and URL fields, deletes every screenshot and resets the download's permissions. So downloads are written through jDownloads' own table class, field by field, with tags re-supplied. Tags, custom field values, permission rules and the download counter were checked after live partial edits. New categories go through jDownloads' own category model.

**There is no trash.** jDownloads' delete is final and removes the file as well. `delete_jdownloads_download` wants the download unpublished first and `confirm: true`, and keeps the file unless you pass `delete_file`.

**Files come only from inside the upload folder.** `attach_jdownloads_file` takes a file from the top of the jDownloads upload folder (where its Files manager and FTP uploads put them), or an unclaimed file already in the download's own category folder. Nothing else: no `..`, no symbolic links, no type jDownloads' upload settings block, and never a server-executable type. It records the file name, size, MD5 and SHA-1.

Other behaviour:

- **Publishing a category applies to its whole branch**, and jDownloads won't publish one whose folder is missing or whose parent is unpublished.
- **By default the upload folder is inside the web root with no protection**, so any file can be fetched by URL, bypassing access levels and the counter, until "anti-leech" is turned on. `check_jdownloads_health` warns about this.
- **The counter goes up even when the file is missing.** The visitor is sent back to the home page and the download is still counted.
- **Nothing sends email.** jDownloads' own notifications fire on front-end downloads and uploads, never on these tools.

### A note on the Gantry 5 add-on

**It reads Gantry's YAML itself instead of booting Gantry.** An outline is a Joomla template style, and its layout, styles and particle settings are YAML files under `templates/<theme>/custom/config/<outline>/`. Gantry's own layout reader saves files when its index is out of date, needs the site application and handles one theme per request. So these tools read the files with Joomla's symfony/yaml and look values up in the same order Gantry does. Reads never write.

**Every value says where it comes from.** A setting comes from the outline, the Base Outline, the theme's shipped config or the blueprint default, key by key. Layout sections and particles can also inherit from any other outline. `get_gantry5_particle`, `get_gantry5_particle_defaults` and `get_gantry5_styles` name the source of each value. Write tools refuse an inherited item, name the outline to edit instead, and list every other outline a change reaches.

**Writes change one key in one file.** Only files under `custom/config/` are written, never the theme's own defaults. Keys and values are checked against the particle or style blueprint, the old file is backed up (`restore_gantry5_backup` puts it back), the YAML is written the way Gantry writes it, and the result is read back before it replaces the original. Gantry's own Styles save writes inherited values into the outline; these tools don't. A styles change deletes the outline's compiled CSS, because in Gantry's production mode nothing else makes it recompile.

**Gantry's admin can wipe an outline.** For a template style without a `configuration` param, Gantry's outline list copies the preset's folder over the outline's own, and Gantry's installer creates every style that way. The write tools set the param first, and `check_gantry5_health` flags any style still missing it.

**Joomla 6 needs Gantry 5.6.2 or later.** 5.6.0 and 5.6.1 are Joomla 5 only. Gantry 5.6.4 with Helium runs on Joomla 6.2 without the Backward Compatibility plugin.

Other behaviour:

- **"Module settings per outline" are layout items.** A Module Position renders a Joomla position (key, chrome) and a Module Instance renders one module (module_id). `list_gantry5_outline_modules` also lists positions that hold published modules but that the layout never renders.
- **Deleting a template style that others inherit from** makes them fall back to a preset, and Gantry creates a folder for the deleted outline on the next page view. The health check reports both.
- **Twig in Custom HTML particles runs on the server**, so only a Super User can enable it or edit such content through these tools.
- **Gantry's config YAML is readable over the web.** Keep secrets out of particle settings.

### A note on the JComments add-on

**This is JComments (`com_jcomments`), not "JComment".** The exstreme/Jcomments-4 line is the classic joomlatune component, free, for Joomla 4 to 6. "JComment" (`com_jcomment`) by Joomla! Extensions Store is a separate product with its own tables; the tools name it and refuse when that is what they find. Built against 5.0.6, diffed against 5.0.5.

**JComments' own Publish button emails people; these tools don't unless asked.** Its admin publish pushes a "new comment" mail to every subscriber of the article, and that mail ignores the "enable notification" option, which only covers moderator mail. Approving, replying, unpublishing, deleting and banning here send nothing and fire no JComments plugin event. `notify: true` runs JComments' own code for that action. It was verified on the mail queue's counter, not its row count, because JComments deletes a row the moment it is sent.

**Replies are threaded by JComments itself.** `create_jcomments_reply` posts as the token's own account through JComments' comment table, which fills `parent`, `thread_id`, `path` and `level` from the comment being answered. It refuses rather than truncates a thread too deep for those columns. Like the front-end form, it refuses an identical reply, so a retry cannot post twice. There is no stored comment count to fix up: JComments counts live.

**Spam flags explain themselves.** Each flag names the rule that fired and why: links and their domains, known spam phrases, the site's own censor list, a domain in the author name, disposable email, repeated or shouted text, the same text elsewhere, a burst from one IP, blacklist hits, new authors, reader reports. Scores sort; they decide nothing. No rule looks at the language or script, so Cyrillic sites aren't penalised. JComments has no spam state, so "marking" means unpublishing or deleting, with an optional IP ban on its own blacklist.

Other behaviour:

- **A fresh install shows comments nowhere.** No category is enabled, so only articles containing `{jcomments on}` get comments, and the default flat view has no Reply button. `check_jcomments_health` says so.
- **Some permissions are inverted.** Allowing `comment.captcha`, `comment.flood`, `comment.length_check` or `comment.terms_of_use` *exempts* a group from the check. `get_jcomments_settings` reports them as `skips_*`.
- **IP bans don't stop logged-in users**, who are checked by user id only, and a ban's expiry date is never read.
- **On Joomla 6 without "Behaviour - Backward Compatibility 6", JComments' admin Blacklist form dies** on save. Banning through `mark_jcomments_spam` is unaffected.

### A note on the Page Protector add-on

**Settings are saved through Joomla's own Options save.** Page Protector does its after-save work in `onExtensionAfterSave` for `com_config.component`. It shortens the IPs already in the log when "Shorten IP addresses" is on, and cleans the page and module caches, so a copy cached before a module was protected stops being served. So every settings tool gives com_config's model the full set of stored options with the change applied, never a partial set, and reads the database again afterwards. Unknown options are refused, and menu items, modules, positions and user groups must exist. Switching to "every page except" needs `confirm_all_pages`.

**The IP allow-list fails silently in two ways, and the tools catch both.** Page Protector ignores an entry it can't parse, so `203.0.113.300` in the box exempts nobody. It also splits the list on commas before it strips `#` comments, so commenting out `# 198.51.100.7, 198.51.100.0/24` leaves the /24 exempt. `get_page_protector_settings` flags both, and the add and remove tools refuse them. Both tools also understand CIDR ranges. An address already inside an allow-listed range is skipped, and removing an address that a wider range still covers reports that it is still exempt.

**Logged IPs are not visitor IPs by default.** IP shortening is on out of the box, so the log holds /24 (IPv4) or /48 (IPv6) networks. Every log tool says so and gives the range to block at a firewall, the same value the admin's copy button gives. Page Protector itself blocks nobody, and deleting log rows unblocks nothing.

The tools call Page Protector's own helpers and its Dashboard and Logs models rather than copying their logic. They also use its own permissions: view for reads, write for log deletes, Options for settings, admin for resetting passes. Tool names use the `page_protector` token: `php tests/verify-addon.php plg_system_csmcpforjpageprotector page_protector`.

### A note on the Override Checker add-on

**Why it exists.** Override Checker's copy-paste prompt only works when the AI can call the site's REST API itself with an `X-Joomla-Token` header. Terminal agents manage that; browser chats mostly don't (claude.ai's sandbox blocks the host, ChatGPT can't send the header, long reviews time out). MCP for J already handles the connection for all of them.

**Override Checker does every write.** A fix goes through its `OverridesHelper::applyFix()`, which saves the current file as a backup before writing and refuses anything outside `templates/<template>/html/`. A restore goes through `BackupsHelper::restore()`, which backs up the current file first, so it can be undone too. Nothing in the add-on writes a file itself.

**A fix is only as good as the read it was built from.** Override Checker's in-admin chat cuts file reads at 16 KB. A fix built from a cut-off read deletes the end of the override when it is written back. So the read tools return the whole file (up to the REST API's 1 MB cap), and `apply_override_checker_fix` needs the sha256 of the bytes it was built from and refuses if the file on disk differs. A `.php` fix that doesn't parse is refused (checked with `token_get_all(TOKEN_PARSE)`, which runs nothing), and writing the bytes already there does nothing.

**One row at a time.** There is no dismiss-all. Override Checker removed it from its own chat in 2.3.3 after a misread instruction cleared 70 rows in testing. Dismissing deletes the `#__template_overrides` row; the file is not touched.

**An alternative layout has no core file, and that is not an error.** `get_override_checker_core_file` says why there is nothing to compare (alternative layout, the extension's folder gone, or a path Override Checker can't map) and lists the core folder so a renamed layout can be spotted.

The tools use Override Checker's own permissions: `csoverridechecker.view` for reads, `csoverridechecker.write` for fixes, dismissals, restores and saving sessions (core.manage and Super Users pass both, as in Override Checker). Tool names use the `override_checker` token: `php tests/verify-addon.php plg_system_csmcpforjoverridechecker override_checker`.

### A note on the Advanced Module Manager add-on (MCP for RL AMM)

**Turning its plugin on changes what a module's settings mean.** With `plg_system_advancedmodules` on, the plugin builds the front-end module list itself: `0 AS menuid` and no access filter. So Joomla's access level and menu assignment stop deciding, language and publish dates aren't checked either (a module past its `publish_down` still shows), core's `update_module` can report a change that does nothing, and a module with no Condition Set shows on every page, even one assigned to no pages. Every read says what actually decides, `check_advancedmodules_health` lists the modules affected, and `convert_advancedmodules_core_assignments` makes the sets that keep them as they were. Its preview works with the plugin off, so it can run before the plugin goes on.

**A set is shared, so an edit reaches further than it looks.** One set can serve any number of modules, and other Regular Labs extensions use the same tables. Every write that changes a set names what it reaches. A set that isn't published counts as no set, so unpublishing or trashing one puts all its modules on every page. That, taking a module off its set, and attaching to a set that isn't published all need `confirm: true`. Sets are capped at 100 rules and 50 regular expressions, counting the sets they include, and nesting is capped too.

**`other__php` runs code on the server.** So nothing here writes a PHP rule, and nothing attaches, publishes, copies or nests a set that runs one, or changes a set that one includes. Reads give a line count and a fingerprint, never the code. The test plants a rule that writes a marker file and confirms nothing here runs it.

**Free and Pro ship the same Conditions package.** The edition gate is one list in the plugin, `Helper::getConditionTypes()`, and `passGroup()` skips anything not on it. A Pro rule on a Free site is ignored rather than failing, so a set holding only those shows its modules everywhere. The health check flags that. This add-on's catalog matches the vendor's list exactly, checked against the source.

**Saving a set replaces every group and rule row,** so rule ids don't survive a save. The rule tools refuse a stale id rather than guess by position, and every response carries the fresh ones.

**Deliberate omissions:** the vendor's `ConvertAssignments` helper isn't used: it migrates Joomla 3 `assignto_*` params rather than `#__modules_menu`, and can write PHP rules from them. A module assigned to no pages isn't converted, because a set can't say that: it's listed for a person to decide.

### A note on the VMT / ET templates add-on

**Free, because the template is the purchase.** This is the only add-on here that wraps **our own** products rather than a third party's. It is only useful on a site running a VMT or ET template, and buying the template is what pays for it, so the add-on itself is a public download with no membership gate. (It lived in the Pro repo until 1.0.4, and its notes there still called it paid long after it had been made free on 2026-09-10. They were wrong, and once misled a reader into gating it.) There is no external vendor gate to honour at runtime either. Tools still refuse cleanly, with an explanation, on a site where no VMT/ET template is installed, and refuse any template folder that is not one of ours (that second refusal is not commercial: it is what keeps a tool that reads and writes `.php` from being a general filesystem capability).

**Why the drift tools are the product.** Across roughly 69 VMT templates at about 15 overrides each there are on the order of a thousand frozen copies of VirtueMart core files in the fleet. Two things go wrong and neither announces itself: VirtueMart adds a feature by editing a view the template overrides, so the shop never gains it; or VirtueMart renames a helper the override calls, so the product page white-screens — the fleet-wide PHP 8 `user/edit_address.php` fix was exactly that. Nothing in Joomla, in VirtueMart, or in cs-mcp-for-j core will tell you which overrides have rotted.

Design decisions the tools surface rather than hide:

- **Nothing branches on brand.** `ET/Captiva` ships `<name>captivashop</name>` with VirtueMart fieldsets, and there are a dozen more ET-branded shop templates. VirtueMart integration is a runtime probe for `templates/<element>/html/com_virtuemart/`, full stop.
- **`<name>` is not an identifier.** Live Avant ships `<name>Avant</name>` from the folder `avant`. Every tool keys on the element (folder) name, which is what `#__template_styles.template` holds.
- **Param validation is per-template, against the installed `<config>`.** There genuinely is a durable house schema — 86 field names common to all eight templates sampled, and a Crystal 5.0.2 → 6.1.3.1 major bump kept 164 of 165 names — but field counts range 139 to 375, so a hardcoded list would reject valid keys on half the fleet. That validation is the whole difference from core's `update_template_style`, whose merge is correct but blind: a mistyped field name is stored happily and the setting silently appears not to work.
- **`possibly_stale` is deliberately hedged.** It leans on mtime, which a deploy or Joomla update rewrites wholesale. Weigh `core_only_lines` — substantive lines present upstream and absent from the override — more heavily.
- **Writing `.php` requires `allow_php: true` on every individual call**, is scoped to our own templates, syntax-checks the content first, and always backs the previous file up. Core's `.php` write denylist is deliberate and well-reasoned and is **not** weakened; this is a separate, narrower opt-in.

**An honest caveat.** Three of the fifteen tools (`list_`/`read_`/`write_vmtet_template_file`) exist only because cs-mcp-for-j core cannot see these templates at all: `TemplateFilePathTrait::templateJailRoot()` hardcodes the jail to `media/templates/<client>/<template>/`, and VMT/ET templates install to the legacy `templates/<element>/` path with no `<media>` element in their manifest, so that directory never exists. **The right long-term fix is to teach core's path resolver about the legacy path**, at which point those three tools become redundant and should be retired. The durable value here is the drift detection, not the path workaround.

Tool names use the `vmtet` token: `php tests/verify-addon.php plg_system_csmcpforjvmtettemplates vmtet`.

## Requirements

- A Joomla 5 or 6 site on PHP 8.2 or newer (the same as MCP for J)
- [cs-mcp-for-j](https://github.com/cybersalt/cs-mcp-for-j) installed and enabled (provides the MCP component + tool framework these plugins register against)
- The extension each plugin wraps (for the VMT / ET add-on, a VMT or ET template) must also be installed; the wrapper plugins refuse cleanly on sites without it

## Installing

The easiest path is through the in-admin catalog provided by cs-mcp-for-j: **Components → MCP for J → Browse MCP Add-ons** → click Install on any of these. Catalog metadata, version checks, and download URLs all flow through cs-release-manager on cybersalt.com.

For manual install or development testing, build a standalone zip from this repo (see Building below) and install via **System → Install → Extensions → Upload Package File**.

## Building

`build.ps1` at the repo root produces a standalone Joomla-installable zip for every add-on in the repo. Each add-on carries its own manifest version, so changing one add-on's source and rebuilding only emits a new zip for that one (the others are skipped via the "source unchanged" check).

```powershell
.\build.ps1            # produces dated test builds: <addon>_v<version>_<yyyymmdd>_<hhmm>.zip
.\build.ps1 -Release   # produces stable-named release builds: <addon>_v<version>.zip
```

Requires 7-Zip at `C:\Program Files\7-Zip\7z.exe`.

## Checks

GitHub Actions runs `tests/ci.sh` on PHP 8.2 and 8.4 for every push to `main` and every pull request. It checks each add-on's manifest against its files, lints every PHP file, and makes sure every registered tool loads, builds its schema and calls only methods that exist. Run `bash tests/ci.sh` to do the same locally. See [tests/README.md](tests/README.md).

## License

GPL-2.0-or-later — see [LICENSE.txt](LICENSE.txt). The same license as Joomla itself and cs-mcp-for-j.

## Related repos

- **[cs-mcp-for-j](https://github.com/cybersalt/cs-mcp-for-j)** — the core MCP server component these plugins extend
- **cs-mcp-for-j-addons-pro** (private) — paid wrappers for commercial Joomla extensions (4SEO, RSTicketsPro, etc.), available via a [Cybersalt Pro membership](https://www.cybersalt.com/extensions/pro-membership-activation)
