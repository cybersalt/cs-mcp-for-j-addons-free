# tests

Development-only. Nothing here ships: `build.ps1` only packages
`plg_system_csmcpforj*` folders. All scripts run under plain PHP 8.2+ with no
Joomla bootstrap and no database.

**These are copies.** The source is `tests/` in the private
cs-mcp-for-j-addons-pro repo, whose README explains each check in full. Its CI
fails when a copy here differs, so change a script there first, copy it here,
and push this repo before the Pro one.

## `ci.sh` (what GitHub Actions runs)

`.github/workflows/ci.yml` runs `bash tests/ci.sh` on PHP 8.2 and 8.4 on every
push to `main` and every pull request. Run the same thing yourself to reproduce
a red run:

```bash
bash tests/ci.sh                                          # every add-on, php from PATH
PHP=/opt/cpanel/ea-php82/root/usr/bin/php bash tests/ci.sh  # pick a PHP (on green)
bash tests/ci.sh plg_system_csmcpforjjce                  # one add-on
ENUM_GUARD=../cs-mcp-for-j/tests/enum-guard.php bash tests/ci.sh  # plus core's enum guard
```

For each add-on it runs:

| Script | Catches |
|---|---|
| `verify-manifest.php` | A manifest that names a missing file, a language file on disk that isn't listed (so it never installs), another add-on's element in the update or changelog URL, a UTF-8 BOM. |
| `verify-addon.php` | Syntax errors (`php -l` on every file), a namespace or class name that doesn't match its path, tools registered but missing or present but unregistered, duplicate tool names. |
| `verify-registration.php` | A tool class that fails to load or construct. One such class makes the site lose every tool in that add-on, silently. |
| `verify-trait-calls.php` | A `$this->method()` call to a method that doesn't exist anywhere. |

Then it lints `tests/` and, when `ENUM_GUARD` is set, runs core's
`tests/enum-guard.php` (an empty-string enum makes Gemini reject the whole tool
list). CI checks out the public core repo for that.

Gate 4 of `verify-addon.php` looks for a token in every tool name. Most add-ons
use their folder slug; the others are listed in `token_for()` in `ci.sh`.
