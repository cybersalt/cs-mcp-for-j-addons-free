# MCP for JLogs: changelog

`plg_system_csmcpforjjlogsfree`. Versions are independent of every other
add-on in this repo and of MCP4J itself; see the repo README.

## 🚀 Version 1.0.0 (December 24, 2026)

8 tools for every feature of the free edition of JLogs. They work with the free
and the Pro edition. Built from and tested on version 1.0.9 on Joomla 6 and
Joomla 5.

> **JLogs** comes from Web357 (web357.com), in a free and a Pro edition. This
> add-on does nothing without it: every tool then says so. Emptying and deleting
> log files and the date format are in MCP for JLogs Pro.
>
> MCP for JLogs is not an official Web357 product, and it is not affiliated with or endorsed by Web357. For help with this add-on, please contact Cybersalt.

### ✨ New

- **Log files**: list every file in Joomla's log folder with its size and the time of the last change, in the order JLogs uses or another one.
- **Read a log**: the latest entries first, or those with a level, a text or a date you choose, and further back from there. A file is read from its end, so its size does not matter. An error that runs over many lines stays together.
- **Search all logs at once**: for example every error since yesterday, with the latest hits per file.
- **Count**: how many errors, warnings and notices a file has, in all or in a period. The levels in PHP's own error log count too: a fatal error is an ERROR, deprecated is a NOTICE.
- **Options**: the columns and the order of the list in the administrator.
- **Orientation and health**: `get_jlogs_component_info` shows version, edition and permissions; `check_jlogs_health` looks for a log folder that is missing or can't be written to, files that visitors may be able to open, log files in PHP that are empty, files that don't look like logs, very large files and links. It says what it looked at and what it can't see from inside the site.

### 🔒 Security

- Every tool needs access to JLogs in the administrator; the options need the permission to configure it. On top of that come MCP4J's own Use and Write permissions.
- Only the files that JLogs lists can be read. Links are never followed. A log folder that holds this site, another site directly in it, files of the operating system, a home folder or temporary files is refused; a folder with only logs next to a site is fine.
- Passwords, keys, tokens and card numbers that the add-on recognises are hidden, and there is no way to switch that off. It can't recognise every secret. One in the middle of a sentence, such as 'the password was changed to ...', can show. Where it is in doubt it hides, so now and then harmless text is hidden too.
- IP addresses, email addresses and labelled user names and phone numbers are hidden unless you ask for them. The path of the site on the server shows as `[site]`.
- The search, the levels and the dates work on the text as it is shown, so they don't tell whether a guess at something hidden is right.
- Log lines can hold text that visitors typed; every answer marks them as data.
