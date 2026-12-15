<?php

declare(strict_types=1);

/**
 * Gate: every `$this->...()` call in a tool resolves to a method that exists.
 *
 * The add-ons in these repos are all the same shape — a couple of fat traits
 * plus many thin tool classes that call into them. The failure this catches is
 * a tool calling a trait helper that was renamed, never written, or simply
 * imagined. PHP does not complain until that exact line executes, so it ships,
 * installs cleanly, passes every static gate in verify-addon.php, and then
 * fatals the MCP request the first time a customer calls that one tool.
 *
 * Deliberately conservative: it only reports a call when the method exists
 * NOWHERE in the plugin's traits, the tool's own class, or the known base-class
 * surface. Dynamic calls (`$this->$name()`) are skipped rather than guessed at.
 *
 * Run: php tests/verify-trait-calls.php <plugin-root>
 */

$root = $argv[1] ?? dirname(__DIR__) . '/plg_system_csmcpforjsppagebuilder';
$root = rtrim(str_replace('\\', '/', $root), '/');

if (!is_dir($root)) {
    fwrite(STDERR, "Not a directory: $root\n");
    exit(2);
}

/**
 * Methods provided by AbstractTool and the Joomla/PHP surface a tool may use.
 * Kept explicit rather than reflected, because this script runs with no Joomla
 * bootstrap and must not require the CMS to be loadable.
 */
const BASE_METHODS = [
    // AbstractTool
    'execute', 'run', 'getName', 'getDescription', 'getInputSchema',
    'getRequiredPermission', 'getCategory', 'getMcpAnnotations',
    'app', 'bootComponent', 'getModel', 'requireString', 'requirePositiveInt',
    'requireItemOrArticleId', 'requireSafeAssetName', 'requireCanEditTargetUser',
    'saveAdminModel',
    // AbstractTool, later additions (all in MCP for J 2.15.0)
    'exceptionTextForClient', 'refuseUnknownArguments', 'resolveTags', 'itemTags',
    'mergeJsonPatch',
    // AbstractTool, MCP for J 2.17.1 (#78; callers guard it with method_exists for older cores)
    'keepSchemaOrgRow',

    // Joomla-provided, via CMSPlugin and the Aware traits the Extension classes
    // use. Listed rather than reflected because this script runs with no CMS
    // bootstrap — requiring Joomla to be loadable would defeat the point.
    'getDatabase', 'setDatabase', 'getApplication', 'setApplication',
    'getDispatcher', 'setDispatcher', 'loadLanguage', 'getInstance',
    'registerListeners', 'checkAllowedAndForbiddenlist',
];

$phpFiles = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

foreach ($it as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
        $phpFiles[] = str_replace('\\', '/', $file->getPathname());
    }
}

// ---------------------------------------------------------------- collect defs
$defined = [];   // method name => file it is defined in

foreach ($phpFiles as $f) {
    $src = file_get_contents($f);

    // The `&` allows reference-returning methods (`function &refAtPath(...)`),
    // which are rare but real here and would otherwise read as undefined.
    if (preg_match_all('/function\s*&?\s*([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $src, $m)) {
        foreach ($m[1] as $name) {
            $defined[$name] = $f;
        }
    }
}

foreach (BASE_METHODS as $name) {
    $defined[$name] ??= '<base class>';
}

printf("Known methods: %d (from %d files)\n\n", count($defined), count($phpFiles));

// ---------------------------------------------------------------- check calls
$problems = [];
$checked  = 0;
$dynamic  = 0;

// Tokenised rather than regexed over raw text. These docblocks quote the
// VENDOR's source heavily — `makeBackup($this->getItem())` and the like — and a
// text scan reports every such quotation as an undefined call. Tokenising drops
// comments and strings for free.
foreach ($phpFiles as $f) {
    $tokens = @token_get_all(file_get_contents($f));

    if ($tokens === false) {
        continue;
    }

    $count = count($tokens);

    for ($i = 0; $i < $count; $i++) {
        $t = $tokens[$i];

        if (!is_array($t) || $t[0] !== T_VARIABLE || $t[1] !== '$this') {
            continue;
        }

        // $this  ->  name  (
        $arrow = next_meaningful($tokens, $i);

        if ($arrow === null || !is_array($tokens[$arrow]) || $tokens[$arrow][0] !== T_OBJECT_OPERATOR) {
            continue;
        }

        $name = next_meaningful($tokens, $arrow);

        if ($name === null) {
            continue;
        }

        // $this->$dynamic() — unresolvable statically, so do not guess.
        if (is_array($tokens[$name]) && $tokens[$name][0] === T_VARIABLE) {
            $dynamic++;
            continue;
        }

        if (!is_array($tokens[$name]) || $tokens[$name][0] !== T_STRING) {
            continue;
        }

        $paren = next_meaningful($tokens, $name);

        // Not followed by "(" — a property read like $this->db, not a call.
        if ($paren === null || $tokens[$paren] !== '(') {
            continue;
        }

        $checked++;
        $call = $tokens[$name][1];

        if (isset($defined[$call])) {
            continue;
        }

        $problems[] = sprintf(
            '%s:%d  $this->%s() is never defined',
            str_replace($root . '/', '', $f),
            $tokens[$name][2],
            $call
        );
    }
}

/** Index of the next token that is not whitespace or a comment, or null. */
function next_meaningful(array $tokens, int $from): ?int
{
    $count = count($tokens);

    for ($i = $from + 1; $i < $count; $i++) {
        if (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        return $i;
    }

    return null;
}

printf("Checked %d call site(s); skipped %d dynamic call(s).\n\n", $checked, $dynamic);

if ($problems === []) {
    echo "RESULT: PASS — every \$this->method() call resolves.\n";
    exit(0);
}

echo "RESULT: FAIL\n\n";

foreach ($problems as $p) {
    echo "  $p\n";
}

printf("\n%d unresolved call site(s).\n", count($problems));
exit(1);
