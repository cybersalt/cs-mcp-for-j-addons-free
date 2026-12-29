#!/usr/bin/env bash
#
# Every repo-level check, run on every add-on. GitHub Actions runs this on each
# push and pull request (.github/workflows/ci.yml), and you can run the same
# thing anywhere PHP 8.2+ is installed (MCP for J's own floor):
#
#   bash tests/ci.sh                                   # php from PATH
#   PHP=/opt/cpanel/ea-php82/root/usr/bin/php bash tests/ci.sh
#   bash tests/ci.sh plg_system_csmcpforjeasyblog      # just one add-on
#   ENUM_GUARD=../cs-mcp-for-j/tests/enum-guard.php bash tests/ci.sh
#
# Per add-on: verify-manifest.php, verify-addon.php (which also runs php -l on
# every file), verify-registration.php and verify-trait-calls.php. Then php -l
# on tests/ itself, and core's enum guard when ENUM_GUARD points at it.
# Exit code is 0 only when everything passes.

set -uo pipefail

cd "$(dirname "$0")/.."

PHP="${PHP:-php}"
PHP_BIN="$(command -v "$PHP" || true)"

if [ -z "$PHP_BIN" ]; then
    echo "PHP not found: $PHP" >&2
    exit 2
fi

# verify-addon.php shells out to plain `php -l`, so the chosen binary has to be
# first on PATH or gate 1 would lint with a different version.
PATH_DIR="$(mktemp -d)"
trap 'rm -rf "$PATH_DIR"' EXIT
ln -s "$PHP_BIN" "$PATH_DIR/php"
export PATH="$PATH_DIR:$PATH"

echo "PHP: $(php -r 'echo PHP_VERSION;') ($PHP_BIN)"
echo

# Tool-name token for verify-addon.php gate 4, where the tools are named after
# something other than the folder slug (see tests/README.md and the repo
# READMEs). A wrong token only adds PREFIX warnings; it never fails a run.
# This one list covers both add-on repos, so the file stays identical in each.
token_for() {
    case "$1" in
        plg_system_csmcpforjacffree|plg_system_csmcpforjacfpro) echo "acf" ;;
        plg_system_csmcpforjacymailingfree|plg_system_csmcpforjacymailingpro) echo "acym_" ;;
        plg_system_csmcpforjcodesnippetsfree|plg_system_csmcpforjcodesnippetspro) echo "code_snippet" ;;
        plg_system_csmcpforjcommunitybuilder)   echo "cb_" ;;
        plg_system_csmcpforjeasycustomcodefree|plg_system_csmcpforjeasycustomcodepro) echo "easycustomcode" ;;
        plg_system_csmcpforjengageboxfree|plg_system_csmcpforjengageboxpro) echo "engagebox" ;;
        plg_system_csmcpforjeventbooking)       echo "eb_" ;;
        plg_system_csmcpforjfailedloginsfree|plg_system_csmcpforjfailedloginspro) echo "failedlogins" ;;
        plg_system_csmcpforjfix404free|plg_system_csmcpforjfix404pro) echo "fix404" ;;
        plg_system_csmcpforjgmailsmtppro) echo "gmailsmtp" ;;
        plg_system_csmcpforjgsdfree|plg_system_csmcpforjgsdpro) echo "gsd" ;;
        plg_system_csmcpforjhikashoppro)        echo "hikashop" ;;
        plg_system_csmcpforjjlogsfree|plg_system_csmcpforjjlogspro) echo "jlogs" ;;
        plg_system_csmcpforjjmaillogpro) echo "jmaillog" ;;
        plg_system_csmcpforjmailchimpautosubscribepro) echo "mailchimpautosubscribe" ;;
        plg_system_csmcpforjmembershippro)      echo "mp_" ;;
        plg_system_csmcpforjoutlook365pro) echo "outlook365" ;;
        plg_system_csmcpforjoverridechecker)    echo "override_checker" ;;
        plg_system_csmcpforjpageprotector)      echo "page_protector" ;;
        plg_system_csmcpforjpagebuilderckfree|plg_system_csmcpforjpagebuilderckpro) echo "pagebuilderck" ;;
        plg_system_csmcpforjplaywhenready)      echo "play_when_ready" ;;
        plg_system_csmcpforjsmilepackfree|plg_system_csmcpforjsmilepackpro) echo "smilepack" ;;
        plg_system_csmcpforjvmtettemplates)     echo "vmtet" ;;
        *) echo "" ;;
    esac
}

if [ "$#" -gt 0 ]; then
    addons=("$@")
else
    addons=()
    for d in plg_system_csmcpforj*/; do
        addons+=("${d%/}")
    done
fi

LOG="$(mktemp)"
failed=()
start_group() { [ -n "${GITHUB_ACTIONS:-}" ] && echo "::group::$1" || echo "── $1"; }
end_group()   { [ -n "${GITHUB_ACTIONS:-}" ] && echo "::endgroup::"; return 0; }

run_check() {
    # run_check <label> <addon> <command...>
    local label="$1" addon="$2"
    shift 2

    if "$@" > "$LOG" 2>&1; then
        local warn
        warn="$(grep -m1 -o '^WARNINGS ([0-9]*)' "$LOG" | tr -dc '0-9')"
        printf '  %-20s PASS  %s%s\n' "$label" \
            "$(grep -m1 '^RESULT' "$LOG" | sed 's/^RESULT: PASS *[—-]* *//')" \
            "${warn:+  ($warn warnings; run the script alone to see them)}"
    else
        printf '  %-20s FAIL\n' "$label"
        sed 's/^/      /' "$LOG"
        failed+=("$addon: $label")
        [ -n "${GITHUB_ACTIONS:-}" ] && echo "::error title=$label::$addon failed $label"
    fi
}

for addon in "${addons[@]}"; do
    addon="${addon%/}"

    if [ ! -d "$addon" ]; then
        echo "No such add-on folder: $addon" >&2
        failed+=("$addon: missing")
        continue
    fi

    token="$(token_for "$addon")"
    start_group "$addon"
    run_check "verify-manifest"     "$addon" php tests/verify-manifest.php "$addon"
    if [ -n "$token" ]; then
        run_check "verify-addon"    "$addon" php tests/verify-addon.php "$addon" "$token"
    else
        run_check "verify-addon"    "$addon" php tests/verify-addon.php "$addon"
    fi
    run_check "verify-registration" "$addon" php tests/verify-registration.php "$addon"
    run_check "verify-trait-calls"  "$addon" php tests/verify-trait-calls.php "$addon"
    end_group
done

start_group "tests/ lint"
for f in tests/*.php; do
    run_check "php -l $(basename "$f")" "tests" php -l "$f"
done
end_group

if [ -n "${ENUM_GUARD:-}" ]; then
    start_group "enum guard (core tests/enum-guard.php)"
    run_check "enum-guard" "repo" php "$ENUM_GUARD" "${addons[@]}"
    end_group
fi

rm -f "$LOG"
echo

if [ "${#failed[@]}" -gt 0 ]; then
    echo "FAILED (${#failed[@]}):"
    printf '  %s\n' "${failed[@]}"
    exit 1
fi

echo "ALL PASSED: ${#addons[@]} add-on(s) on PHP $(php -r 'echo PHP_VERSION;')"
exit 0
