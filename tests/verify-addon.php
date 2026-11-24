<?php

/**
 * Static gates for the csmcpforjsppagebuilder add-on.
 *
 * These catch the three failure modes that are invisible until after a Joomla
 * install:
 *
 *   1. A PHP syntax error       — fatals the whole MCP request.
 *   2. A namespace or class name that does not match its file path — Joomla's
 *      PSR-4 autoloader silently fails to find the class, so the tool simply
 *      never appears and nothing is logged.
 *   3. A class listed in the plugin's TOOLS array that is not on disk (or the
 *      reverse) — a missing one is a fatal at MCP request time; an unlisted
 *      one is dead code that ships to customers.
 *
 * Run: php verify.php <plugin-root>
 */

declare(strict_types=1);

$root = $argv[1] ?? dirname(__DIR__) . '/plg_system_csmcpforjsppagebuilder';
$root = rtrim(str_replace('\\', '/', $root), '/');

if (!is_dir($root)) {
    fwrite(STDERR, "Not a directory: $root\n");
    exit(2);
}

// Gate 4's collision check needs the distinguishing token that every tool name
// carries. That is USUALLY the add-on slug (csmcpforjsppagebuilder -> tools all
// contain "sppagebuilder"), but not always: the Events Booking add-on names its
// tools after the component's own "eb_" table prefix, which is what an operator
// reading #__eb_registrants expects, and the RSTicketsPro one uses "rst_".
// So: derive the slug by default, allow an explicit override as argv[2].
//   php tests/verify-addon.php ../plg_system_csmcpforjeventbooking eb_
$nameToken = $argv[2] ?? preg_replace('/^plg_system_csmcpforj/', '', basename($root));

// Derived from the plugin folder, not hardcoded: this script documents itself as
// runnable against any add-on, but a fixed namespace made gate 2 compare every
// other add-on's files against the SP Page Builder namespace — so it either
// failed wholesale or, worse, passed for the wrong reason.
// plg_system_csmcpforjfoo -> Cybersalt\Plugin\System\Csmcpforjfoo
$element = preg_replace('/^plg_system_/', '', basename($root));

if ($element === '' || $element === null) {
    fwrite(STDERR, "Cannot derive a namespace from folder: " . basename($root) . "\n");
    exit(2);
}

define('EXPECTED_NS_ROOT', 'Cybersalt\\Plugin\\System\\' . ucfirst($element));

$failures = [];
$warnings = [];
$phpFiles = [];

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

foreach ($it as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
        $phpFiles[] = str_replace('\\', '/', $file->getPathname());
    }
}

sort($phpFiles);

echo "Found " . count($phpFiles) . " PHP files under $root\n\n";

// ---------------------------------------------------------------- gate 1: lint
echo "── Gate 1: php -l ──\n";
$lintFailed = 0;

foreach ($phpFiles as $f) {
    $out = [];
    $rc  = 0;
    exec('php -l ' . escapeshellarg($f) . ' 2>&1', $out, $rc);

    if ($rc !== 0) {
        $lintFailed++;
        $failures[] = "SYNTAX  " . relative($f, $root) . "\n         " . trim(implode(' ', $out));
    }
}

echo $lintFailed === 0
    ? "  OK — " . count($phpFiles) . "/" . count($phpFiles) . " files lint clean\n\n"
    : "  FAIL — $lintFailed file(s) with syntax errors\n\n";

// ------------------------------------------- gate 2: namespace/class vs path
echo "── Gate 2: namespace + class name match file path ──\n";
$nsChecked = 0;
$nsFailed  = 0;

foreach ($phpFiles as $f) {
    $rel = relative($f, $root);

    // services/provider.php and script.php are deliberately global-namespace.
    if ($rel === 'services/provider.php' || $rel === 'script.php') {
        continue;
    }

    if (!str_starts_with($rel, 'src/')) {
        continue;
    }

    $src = (string) file_get_contents($f);

    if (!preg_match('/^\s*namespace\s+([^;]+);/m', $src, $m)) {
        $nsFailed++;
        $failures[] = "NONS    $rel has no namespace declaration";
        continue;
    }

    $declaredNs = trim($m[1]);

    // Expected namespace is the directory path under src/, PascalCase preserved.
    $dir      = dirname(substr($rel, 4));            // strip 'src/'
    $expected = EXPECTED_NS_ROOT . ($dir === '.' ? '' : '\\' . str_replace('/', '\\', $dir));

    $nsChecked++;

    if ($declaredNs !== $expected) {
        $nsFailed++;
        $failures[] = "NS      $rel\n         declared: $declaredNs\n         expected: $expected";
    }

    // Class/trait/interface name must equal the basename.
    $base = basename($f, '.php');

    if (preg_match('/^\s*(?:final\s+|abstract\s+)?(class|trait|interface|enum)\s+([A-Za-z0-9_]+)/m', $src, $cm)) {
        if ($cm[2] !== $base) {
            $nsFailed++;
            $failures[] = "CLASS   $rel declares {$cm[1]} {$cm[2]}, expected $base";
        }
    } else {
        $warnings[] = "NOCLASS $rel declares no class/trait/interface";
    }
}

echo $nsFailed === 0
    ? "  OK — $nsChecked/$nsChecked namespaced files match their path\n\n"
    : "  FAIL — $nsFailed mismatch(es)\n\n";

// ------------------------------------------- gate 3: TOOLS array vs disk
echo "── Gate 3: registered tools ↔ files on disk ──\n";

// Discovered, not hardcoded — there is exactly one Extension class per add-on
// and its name varies with the add-on.
$extCandidates = glob($root . '/src/Extension/*.php') ?: [];
$extFile       = $extCandidates[0] ?? ($root . '/src/Extension/' . ucfirst($element) . '.php');

if (count($extCandidates) > 1) {
    $warnings[] = "EXTENSION  more than one class in src/Extension/ — checking " . basename($extFile);
}

if (!is_file($extFile)) {
    $failures[] = "MISSING src/Extension/" . ucfirst($element) . ".php not found — cannot check the tool registry";
    echo "  SKIP — extension class not written yet\n\n";
} else {
    $extSrc = (string) file_get_contents($extFile);

    // Built from the derived namespace, not hardcoded. With SP Page Builder's
    // namespace baked in, this matched nothing on every other add-on and so
    // reported the entire tool set as unregistered dead code.
    preg_match_all(
        '/\\\\?' . preg_quote(EXPECTED_NS_ROOT, '/') . '\\\\(Tools\\\\[A-Za-z0-9_\\\\]+)::class/',
        $extSrc,
        $rm
    );

    $registered = array_values(array_unique($rm[1]));

    // Every *Tool.php on disk under src/Tools.
    $onDisk = [];

    foreach ($phpFiles as $f) {
        $rel = relative($f, $root);

        if (!str_starts_with($rel, 'src/Tools/') || !str_ends_with($rel, 'Tool.php')) {
            continue;
        }

        $src = (string) file_get_contents($f);

        // Only concrete tool classes count — traits are shared helpers.
        if (!preg_match('/^\s*(?:final\s+)?class\s+/m', $src)) {
            continue;
        }

        $onDisk[] = str_replace('/', '\\', substr($rel, 4, -4));   // src/…/X.php -> Tools\…\X
    }

    sort($onDisk);
    sort($registered);

    $missingOnDisk    = array_diff($registered, $onDisk);
    $notRegistered    = array_diff($onDisk, $registered);

    echo "  registered: " . count($registered) . "   on disk: " . count($onDisk) . "\n";

    foreach ($missingOnDisk as $c) {
        $failures[] = "GHOST   registered but not on disk: $c  (fatal at MCP request time)";
    }

    foreach ($notRegistered as $c) {
        $failures[] = "UNREG   on disk but not registered: $c  (dead code, tool never appears)";
    }

    if (!$missingOnDisk && !$notRegistered) {
        echo "  OK — registry and disk agree\n";
    }

    echo "\n";
}

// ------------------------------------------- gate 4: tool names + categories
echo "── Gate 4: tool names unique, prefixed, and correctly classified ──\n";

$names   = [];
$dupes   = [];
$badName = 0;

foreach ($phpFiles as $f) {
    $rel = relative($f, $root);

    if (!str_starts_with($rel, 'src/Tools/') || !str_ends_with($rel, 'Tool.php')) {
        continue;
    }

    $src = (string) file_get_contents($f);

    if (!preg_match('/function\s+getName\(\)\s*:\s*string\s*\{\s*return\s*\'([^\']+)\'/', $src, $nm)) {
        $warnings[] = "NONAME  $rel — could not extract getName()";
        continue;
    }

    $name = $nm[1];

    if (isset($names[$name])) {
        $dupes[] = "$name  ({$names[$name]}  vs  $rel)";
    }

    $names[$name] = $rel;

    if (!str_contains($name, $nameToken)) {
        $badName++;
        $warnings[] = "PREFIX  $rel — tool name '$name' does not contain '$nameToken'; it may collide with core cs-mcp-for-j";
    }

    // A tool whose name starts with a read verb but which declares write
    // permission (or vice versa) will be misclassified by the read-only filter.
    preg_match('/function\s+getRequiredPermission\(\)\s*:\s*string\s*\{\s*return\s*\'([^\']+)\'/', $src, $pm);
    $perm = $pm[1] ?? '(none)';

    $isReadVerb = (bool) preg_match('/^(list|get|read|check|validate|fetch|describe|query|export)_/', $name);

    if ($isReadVerb && $perm === 'write') {
        $warnings[] = "PERM    $rel — '$name' reads like a read tool but requires 'write'";
    }

    if (!$isReadVerb && $perm === 'read') {
        $warnings[] = "PERM    $rel — '$name' reads like a write tool but requires 'read'";
    }
}

foreach ($dupes as $d) {
    $failures[] = "DUPE    duplicate tool name $d";
}

echo "  " . count($names) . " tool name(s), " . count($dupes) . " duplicate(s)\n\n";

// ------------------------------------------- gate 5: trait usage sanity
echo "── Gate 5: every tool uses the boot trait ──\n";
$noTrait = 0;

// Discovered from disk rather than hardcoded: the boot trait's name tracks the
// wrapped extension (SppagebuilderBootTrait, ConvertFormsProBootTrait,
// PagebuilderckBootTrait...) and does not follow a derivable rule.
$bootTraits = array_map(
    static fn (string $p): string => basename($p, '.php'),
    glob($root . '/src/Tools/*BootTrait.php') ?: []
);

if ($bootTraits === []) {
    echo "  SKIP — no *BootTrait.php found in src/Tools/\n\n";
} else {

foreach ($phpFiles as $f) {
    $rel = relative($f, $root);

    if (!str_starts_with($rel, 'src/Tools/') || !str_ends_with($rel, 'Tool.php')) {
        continue;
    }

    $src = (string) file_get_contents($f);

    if (!preg_match('/^\s*(?:final\s+)?class\s+/m', $src)) {
        continue;
    }

    $usesOne = false;

    foreach ($bootTraits as $trait) {
        if (str_contains($src, $trait)) {
            $usesOne = true;
            break;
        }
    }

    if (!$usesOne) {
        $noTrait++;
        $warnings[] = "TRAIT   $rel uses none of [" . implode(', ', $bootTraits)
            . "] — its category will not be prefixed";
    }
}

}

echo $noTrait === 0 ? "  OK\n\n" : "  $noTrait tool(s) missing the boot trait\n\n";

// ------------------------------------------------------------------- report
echo str_repeat('=', 72) . "\n";

if ($warnings) {
    echo "\nWARNINGS (" . count($warnings) . "):\n";
    foreach ($warnings as $w) {
        echo "  $w\n";
    }
}

if ($failures) {
    echo "\nFAILURES (" . count($failures) . "):\n";
    foreach ($failures as $f) {
        echo "  $f\n";
    }
    echo "\nRESULT: FAIL\n";
    exit(1);
}

echo "\nRESULT: PASS — " . count($names) . " tools, " . count($phpFiles) . " files\n";
exit(0);

function relative(string $path, string $root): string
{
    return ltrim(substr($path, strlen($root)), '/');
}
