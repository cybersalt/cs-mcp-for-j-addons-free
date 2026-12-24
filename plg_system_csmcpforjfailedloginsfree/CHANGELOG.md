# MCP for Failed Login Attempts: changelog

`plg_system_csmcpforjfailedloginsfree`. Versions are independent of every other
add-on in this repo and of MCP4J itself; see the repo README.

## 🚀 Version 1.0.0 (December 24, 2026)

20 tools for every feature of the free edition of Failed Login Attempts. They
work with the free and the Pro edition. Built from and tested on version 2.7.8
on Joomla 6 and Joomla 5.

> **Failed Login Attempts** comes from Web357 (web357.com), in a free and a Pro
> edition. This add-on does nothing without it: every tool then says so. The
> features that only the Pro edition has are in MCP for Failed Login Attempts Pro.
>
> MCP for Failed Login Attempts is not an official Web357 product, and it is not affiliated with or endorsed by Web357. For help with this add-on, please contact Cybersalt.

### ✨ New

- **The log**: list the sign-in attempts by result, side, address, user name and date; totals per day, per month and per reason.
- **Tidy up**: delete chosen entries, empty the log, or remove old entries now instead of waiting for the daily clean-up.
- **Blocked addresses**: list, block, change and unblock IP addresses and IPv4 patterns, for some time or for good, also straight from log entries.
- **Locked accounts**: list and unlock them, and see whether a lock has an effect on this site.
- **Why can somebody not get in?** Check an address or an account: is it blocked, by which entry, until when, and how did it fail lately.
- **Options**: which sign-ins are watched, what is logged, email notices, how long entries are kept, and the page blocked visitors see.
- **Order of the sign-in plugins**: put them in the order Failed Login Attempts asks for.
- **Orientation and health**: `get_failedlogins_component_info` shows version, edition, plugins and permissions; `check_failedlogins_health` looks for plugins that are off, passwords in the log, blocks that hit the wrong people, and a proxy in front of the site.

### 🔒 Security

- Passwords in the log are never returned, searched or sorted by. A tool can switch their logging off, not on, and another one erases what is stored.
- A user name that no account has is always withheld, because it can be a password typed in the wrong box. The answer says how many were withheld.
- Blocking refuses the address the AI app comes from, the server itself, and every pattern that includes one of them. Patterns, private addresses, addresses with successful sign-ins, a longer end, and a site where everybody seems to come through one proxy need a confirmation.
- Unblocking, ending a block sooner, deleting log entries, and options that watch or keep less need the component's Configure permission and a confirmation.
- Options that delete log entries sooner, or that make automatic lockout (Pro) stricter, ask first, with the old and the new values.
- Lists show IP addresses and names only when asked for; tools that change a block name it. The licence key is never shown.
