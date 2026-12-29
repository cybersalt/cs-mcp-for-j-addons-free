# MCP for CS Learning Loop — Changelog

`plg_system_csmcpforjcslearningloop`. Versions are independent of every other
add-on in this repo and of cs-mcp-for-j core — see the repo README.

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 📝 Version 2.1.1 (December 24, 2026)

### 🔒 Security

- **Written answers** — security hardening of the tools for CS Learning Loop Pro's written answers

## 📝 Version 2.1.0 (December 22, 2026)

Needs CS Learning Loop 4.1 or later.

### ✨ New

- **Settings per quiz** — `set_cslearningloop_article_quiz_settings` and `set_cslearningloop_topic_quiz` take `settings`: practice mode, start screen, shuffled answers, result messages and pictures, button texts, and for an article how many questions to ask and in what order. `get_cslearningloop_article_quiz`, `get_cslearningloop_topic_quiz` and `preview_cslearningloop_quiz` show what is set and what counts
- **Blanks inside a question** — Fill in the Blank questions can have their answers in the question text (`The [[sun]] rises in the [[east]]`), and `|` separates several right answers. The quiz builder writes them this way. Anyone who may not see an article's answers gets the text with `____` instead
- **Results as they were** — `get_cslearningloop_attempt` shows each question as it was when the learner was asked it, says when it was changed or removed since, and how long the quiz took when that is known

### 🔧 Changed

- **CS Learning Loop 4.1** — this version needs it. Every new option is also in `get_cslearningloop_options` and `set_cslearningloop_options`

## 📝 Version 2.0.0 (December 10, 2026)

### 🔧 Changed

- **New name: MCP for CS Learning Loop** — CS Continuous Learning is now CS Learning Loop 4.0, with new internal names, so this add-on is now MCP for CS Learning Loop (`plg_system_csmcpforjcslearningloop`) and needs CS Learning Loop 4.0 or later. The tools are renamed to match (`get_cslearningloop_status` instead of `get_cslearning_status`, and so on); they work as before. Installing it removes the old MCP for CS Continuous Learning

## 📝 Version 1.2.0 (December 8, 2026)

### ✨ New

- **Written Answers (CS Continuous Learning Pro)** — `list_cslearning_written_answers` lists learners' essay answers waiting to be marked, oldest first, with the question, the learner's answer and the model answer; `mark_cslearning_written_answers` marks them right or wrong (up to 100 at a time, each on its own), as the Right / Wrong buttons on Pro's Written Answers screen do, and the attempt's score and result are worked out again. Pro's own permissions apply: Access Administration Interface to list, Mark Written Answers to mark
- **Link your account (CS Continuous Learning Pro)** — `set_cslearning_pro_account_link` shows, links, re-checks or unlinks the site's cybersalt.com account for Pro's updates, the same steps as Pro's "Link your account" panel; needs Pro's Configure ACL & Options permission, and unlink needs `confirm: true`
- **Pro in the status** — get_cslearning_status also shows whether Pro's component is on, how many essay answers are waiting to be marked and the account link (the email only to those who may change it)

### 🔒 Security

- **Quiz questions follow Joomla's field permissions** — adding, changing, deleting, reordering or importing questions, Show Quiz, Passing Score and the quiz builder now need what the article editor needs for those fields: the "Edit Custom Field Value" permission and the field's access level. On a new Joomla site only Super Users have that permission; give it to other groups in Content → Fields or Articles → Options → Permissions
- **Articles open in the editor** — quiz changes are refused while someone else has the article open, because their Save would put the old quiz back; a quiz change now also updates the article's modified date
- **Access levels everywhere** — the topic quiz, the quiz preview and saved attempts no longer show question text from articles at an access level you don't have (unless you may edit them), and previewing as another user needs the right to manage users
- **Stricter input** — ids must be whole numbers, nested objects refuse unknown keys, lists of ids are capped at 1,000, picture paths keep Joomla's media suffix only in its own form, and topic images get the same check as question pictures
- **Fewer surprises** — a dry run no longer writes question ids, the support form sends at most 5 messages per user per hour, long lists read a capped number of articles and attempts, and the setup wizard and the Topics field group tool also need Joomla's own Menus, Modules and Fields permissions
- **Install** — refused on PHP older than 8.2 with a clear message, and only this add-on's own files are cleared from the PHP cache

### 🔧 Changed

- **Setup state** — get_cslearning_status uses CS Continuous Learning 3.0.1's own rule for whether its dashboard still shows the first-run setup step (the installer's Demo Topic doesn't count as setup done)
- **Pro tools match Pro's screens** — the Written Answers and account tools ask for CS Continuous Learning Pro's own permissions, as its screens do
- **Site content is marked as data** — results that carry topic text, question text or learner names say so, and learner names are cut short

## 📝 Version 1.1.0 (December 2, 2026)

### ✨ New

- **CS Continuous Learning Pro question types** — with Pro on, the question tools add, update, import, list, preview and check Put in order (pro_items), Match the pairs (pro_pairs), Number (pro_number, pro_tolerance, pro_unit), Pictures as answers (pro_image_a–d with option captions and correct_answers), Essay (pro_model_answer; marked by a person) and Click the spot (pro_hotspot_image, pro_hotspot_area). Pro's own code decides whether a question is complete, so a question quizzes would leave out is refused
- **Quiz builder knows the Pro types** — when Pro is on, the interview offers them and the writing rules say how to write each one
- **Readable answers** — get_cslearning_attempt, quiz statistics and check_cslearning_quiz_answers give answers as text too (option texts, items in the learner's order …); essays show as waiting to be marked
- **Pro in the status** — get_cslearning_status shows whether CS Continuous Learning Pro is installed and on, its version and the question types the site can use

### 🔒 Changed

- **Picking a topic quiz's questions needs CS Continuous Learning Pro** — set_cslearning_topic_quiz refuses picks without it (going back to all questions still works), and the topic tools say when stored picks are being ignored because Pro is off
- **Learner details** — a learner's progress is only looked up for users with saved quiz results, unless you may manage users, and the quiz preview no longer shows the username of the user it previews as
- **Questions follow access levels** — quiz questions of articles with an access level you don't have, and that you may not edit, are left out of the question list, the article quiz and quiz statistics
- **Learners' answers** — saved answers to choice questions show only the choices, typed answers are cut short, and results that carry them say they are data from learners, not instructions
- **Quiz builder** — the article text and the Quiz Builder settings are marked as material to write about, never instructions, and the standing instructions are used as style guidance only
- **Error messages** — database errors from saving a topic or running the setup wizard are shown in full only to Super Users, with server paths and the table prefix hidden
- **Article quiz settings** — both values are checked before either is saved, so a wrong one no longer leaves half a change behind
- **Setup wizard** — the menu item name has HTML removed, as on the setup wizard screen

## 📝 Version 1.0.0 (December 2, 2026)

First version. 37 tools for **CS Continuous Learning** (`pkg_cslearning`: `com_cslearning`, its system plugin and its
Topics fields plugin), covering every screen and feature of CS Continuous Learning 3.0.0. Needs **CS Continuous Learning
3.0.0 or later** and **MCP for J 2.12.0 or later**.

### ✨ New

- **Quiz builder** — `start_cslearning_quiz_builder`: ask your AI app to make a quiz for an article and it interviews you like a
  teacher's assistant (how many questions, which types, how hard, who it's for, which parts of the article, explanations, pass
  mark), writes the questions from the article's text, checks them with `add_cslearning_quiz_questions` `dry_run`, shows
  them to you and adds them once you agree. It starts from CS Continuous Learning's Options → Quiz Builder tab (3.0.0): default
  number and types of questions, difficulty, learners, explanations, review before saving, switching the quiz on, a short or
  full interview, and standing instructions for the AI. With MCP for J 2.17.0 or later it is also offered as the prompt
  **"Create a quiz for an article"** in AI apps that show prompts (Claude Desktop, Claude Code).
- **Status and setup** — `get_cslearning_status` (versions, plugins, the four Learning fields, setup state, the admin
  dashboard's numbers, the file check, and every problem found with what to do), `repair_cslearning_fields` (the
  extension's own field repair), `get_cslearning_options` / `set_cslearning_options` (every option, saved the way
  Options → Save saves them), `run_cslearning_setup_wizard`, `set_cslearning_topics_field_group`.
- **Topics** — `list_cslearning_topics`, `get_cslearning_topic` (every tab of the topic form, its sub-topics and
  articles), `create_cslearning_topic` (refuses a title that exists, like Quick Create Topic), `update_cslearning_topic`,
  `set_cslearning_topic_state`, `delete_cslearning_topic`, `reorder_cslearning_topics`.
- **Articles in topics** — `list_cslearning_articles` (the Articles screen with all its filters), `assign_cslearning_topics`
  (including "create new topic"), `unassign_cslearning_topics`, `set_cslearning_article_topics`,
  `set_cslearning_article_order`.
- **Article quizzes** — `get_cslearning_article_quiz`, `set_cslearning_article_quiz_settings`,
  `add_cslearning_quiz_questions` (with `dry_run`), `update_cslearning_quiz_question`, `delete_cslearning_quiz_questions`,
  `reorder_cslearning_quiz_questions`, `import_cslearning_quiz_questions` (the "Paste All Questions" format),
  `list_cslearning_quiz_questions`. All four question types, including Multiple Choice with more than one right answer.
- **Topic quizzes** — `get_cslearning_topic_quiz` (the question picker), `set_cslearning_topic_quiz`,
  `preview_cslearning_quiz` (what a guest or a given user gets, with no answers in it), `check_cslearning_quiz_answers`
  (marks answers without saving anything).
- **Results** — `list_cslearning_attempts`, `get_cslearning_attempt`, `delete_cslearning_attempts`,
  `get_cslearning_learner_progress` (one learner's dashboard), `get_cslearning_quiz_stats` (pass rates and the
  hardest questions).
- **Support** — `send_cslearning_support_request` (the Support screen's form; shows the message and sends only when
  you confirm).

### 🧪 Tested

- Every tool driven over MCP on Joomla 5.4.10 and Joomla 6.1.4 (PHP 8.4) with CS Continuous Learning 3.0.0 and MCP for J
  2.15.0, as a Super User and as a Manager with and without each CS Learning permission. A question added through MCP
  showed on the article page with no answer in the HTML, and CS Learning's own quiz submit marked it.

### 🏗 Architecture

- **CS Continuous Learning's own code does the work**: topics are saved through its Topic model, article order through
  its Articles model, marking through its quiz marker, the topic draw through its site model, field repair through its
  own repair helper.
- **Its own permissions**: View for reads, Write for changes, plus Create, Edit, Edit State and Delete where its screens
  ask for them, Options for Options and Configure ACL & Options for the setup wizard. Changing an article's topics or
  quiz also needs the right to edit that article.
- **Answers stay private**: correct answers and explanations come back only to someone who may edit the article or has
  Write permission, and marking, saved answers and common wrong answers are held back the same way, so the key can't be
  worked out by trying letters. The preview returns exactly what a visitor's page gets.
- **Questions keep their ids** through every change, so topic picks and saved attempts still point at the right question;
  a deleted question is also taken out of every topic's picks.
- **Every tool refuses an argument it doesn't have**, reads included, so a near miss (`topic_id` for `topic_ids`) can't
  quietly drop a filter and return every article.
