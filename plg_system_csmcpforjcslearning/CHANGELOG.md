# MCP for CS Continuous Learning — Changelog

`plg_system_csmcpforjcslearning`. Versions are independent of every other
add-on in this repo and of cs-mcp-for-j core — see the repo README.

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
