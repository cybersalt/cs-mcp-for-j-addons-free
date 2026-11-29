<?php

/**
 * verify-manifest.php: does an add-on's XML manifest match what is on disk?
 *
 * Joomla stops an install when the manifest names a file that is not in the
 * zip, and it silently leaves out a file that is in the zip but not in the
 * manifest. Both are easy to get wrong when 32 language lines are added by
 * hand, so this checks them before a build:
 *
 *   1. The manifest is well-formed XML and is a system plugin.
 *   2. Every <filename>, <folder> and <scriptfile> it names exists, except
 *      integrity.json, which build.ps1 writes just before zipping. A manifest
 *      that doesn't list integrity.json gets a warning.
 *   3. Every <language> file it names exists, and every .ini under language/
 *      is named (an unlisted translation never installs). Every .ini parses,
 *      and every translation has every en-GB key (Joomla shows the raw
 *      constant for a missing key, not the English text).
 *   4. The plugin="" element, <namespace>, <changelogurl> and <updateservers>
 *      all use this add-on's own element (a copy-paste slip here serves another
 *      add-on's updates).
 *   5. No UTF-8 BOM in the add-on's PHP, XML or INI files (a BOM in a PHP file
 *      is output before Joomla sends its headers).
 *
 * It also prints how many language tags the manifest lists, so the 17-language
 * rollout can be tracked.
 *
 * Usage: php tests/verify-manifest.php <addon-folder>
 * Exit 0 pass / 1 fail / 2 bad args.
 */

declare(strict_types=1);

$root = $argv[1] ?? null;

if ($root === null) {
    fwrite(STDERR, "usage: php tests/verify-manifest.php <addon-folder>\n");
    exit(2);
}

if (!is_dir($root)) {
    $root = dirname(__DIR__) . '/' . $root;
}

if (!is_dir($root)) {
    fwrite(STDERR, "not a directory: {$root}\n");
    exit(2);
}

$root    = rtrim(str_replace('\\', '/', (string) realpath($root)), '/');
$folder  = basename($root);
$element = (string) preg_replace('/^plg_system_/', '', $folder);

$failures = [];
$warnings = [];

echo "Manifest check: {$folder}\n\n";

// ------------------------------------------------- 1. find and parse manifest
$manifestFile = $root . '/' . $element . '.xml';

if (!is_file($manifestFile)) {
    fwrite(STDERR, "no manifest at {$element}.xml\n");
    exit(1);
}

libxml_use_internal_errors(true);
$xml = simplexml_load_file($manifestFile);

if ($xml === false) {
    echo "RESULT: FAIL\n";
    foreach (libxml_get_errors() as $e) {
        echo '  XML     line ' . $e->line . ': ' . trim($e->message) . "\n";
    }
    exit(1);
}

if ($xml->getName() !== 'extension' || (string) $xml['type'] !== 'plugin' || (string) $xml['group'] !== 'system') {
    $failures[] = 'TYPE    root is not <extension type="plugin" group="system">';
}

foreach (['name', 'version', 'description', 'namespace'] as $tag) {
    if (trim((string) $xml->{$tag}) === '') {
        $failures[] = "EMPTY   <{$tag}> is missing or empty";
    }
}

// ------------------------------------------------------ 2. files named exist
$named           = 0;
$integrityListed = false;

if (!isset($xml->files)) {
    $failures[] = 'MISSING no <files> block';
}

foreach (isset($xml->files) ? $xml->files->children() : [] as $node) {
    $path = trim((string) $node);
    $named++;

    // integrity.json is written by build.ps1 just before zipping (git ignores it).
    if ($node->getName() === 'filename' && $path === 'integrity.json') {
        $integrityListed = true;
        continue;
    }

    if ($node->getName() === 'filename' && !is_file($root . '/' . $path)) {
        $failures[] = "MISSING <filename>{$path}</filename> is not on disk";
    }

    if ($node->getName() === 'folder' && !is_dir($root . '/' . $path)) {
        $failures[] = "MISSING <folder>{$path}</folder> is not on disk";
    }

    if (isset($node['plugin']) && (string) $node['plugin'] !== $element) {
        $failures[] = "ELEMENT plugin=\"{$node['plugin']}\" should be \"{$element}\"";
    }
}

// A warning, not a failure, until every add-on in both repos lists it.
if (!$integrityListed) {
    $warnings[] = 'INTEGRITY no <filename>integrity.json</filename> in <files>, so MCP for J cannot check this add-on\'s files after an update';
}

$script = trim((string) $xml->scriptfile);

if ($script !== '' && !is_file($root . '/' . $script)) {
    $failures[] = "MISSING <scriptfile>{$script}</scriptfile> is not on disk";
}

echo "  <files> entries: {$named}\n";

// --------------------------------------------------------- 3. language files
$listed = [];
$tags   = [];

// <languages folder="language"> makes every entry relative to that folder.
$langBase = isset($xml->languages['folder']) ? trim((string) $xml->languages['folder'], '/') . '/' : '';

foreach ($xml->languages->language ?? [] as $lang) {
    $path = $langBase . trim((string) $lang);
    $tag  = (string) $lang['tag'];
    $listed[$path] = true;
    $tags[$tag]    = true;

    if (!is_file($root . '/' . $path)) {
        $failures[] = "MISSING <language tag=\"{$tag}\">{$path}</language> is not on disk";
    }

    if (!str_contains($path, '/' . $tag . '/')) {
        $failures[] = "LANG    {$path} is listed under tag {$tag}";
    }
}

foreach (glob($root . '/language/*/*.ini') ?: [] as $ini) {
    $rel = substr(str_replace('\\', '/', $ini), strlen($root) + 1);

    if (!isset($listed[$rel])) {
        $failures[] = "UNLISTED {$rel} is on disk but not in <languages>, so it never installs";
    }
}

foreach (['ini', 'sys.ini'] as $kind) {
    if (!isset($listed["language/en-GB/plg_system_{$element}.{$kind}"])) {
        $failures[] = "LANG    en-GB plg_system_{$element}.{$kind} is not listed";
    }
}

// Every .ini must parse the way Joomla reads it (one stray double quote and
// Joomla drops the whole file), and every translation must carry every en-GB
// key: Joomla does not fall back to English for a single missing key, it
// shows the raw constant.
$parse = static function (string $file): ?array {
    $data = @parse_ini_file($file, false, INI_SCANNER_RAW);

    return $data === false ? null : $data;
};

foreach (['ini', 'sys.ini'] as $kind) {
    $enFile = "{$root}/language/en-GB/plg_system_{$element}.{$kind}";
    $en     = is_file($enFile) ? $parse($enFile) : null;

    if (is_file($enFile) && $en === null) {
        $failures[] = "INI     language/en-GB/plg_system_{$element}.{$kind} does not parse";
    }

    foreach (glob("{$root}/language/*/plg_system_{$element}.{$kind}") ?: [] as $file) {
        $tag = basename(dirname($file));

        if ($tag === 'en-GB') {
            continue;
        }

        $tr = $parse($file);

        if ($tr === null) {
            $failures[] = "INI     language/{$tag}/plg_system_{$element}.{$kind} does not parse";
            continue;
        }

        if ($en !== null && ($missing = array_diff(array_keys($en), array_keys($tr)))) {
            $failures[] = "KEYS    language/{$tag}/plg_system_{$element}.{$kind} lacks " . count($missing)
                . ' en-GB key(s): ' . implode(', ', array_slice($missing, 0, 3)) . (count($missing) > 3 ? ', ...' : '');
        }

        if ($en !== null && ($extra = array_diff(array_keys($tr), array_keys($en)))) {
            $warnings[] = "KEYS    language/{$tag}/plg_system_{$element}.{$kind} has " . count($extra) . ' key(s) en-GB lacks';
        }
    }
}

echo '  language tags: ' . count($tags) . ' of 17 (' . implode(' ', array_keys($tags)) . ")\n";

// --------------------------------------------------- 4. element used everywhere
$ns = trim((string) $xml->namespace);

if ($ns !== '' && $ns !== 'Cybersalt\\Plugin\\System\\' . ucfirst($element)) {
    $failures[] = "NS      <namespace>{$ns}</namespace> should be Cybersalt\\Plugin\\System\\" . ucfirst($element);
}

$urls = [];

if (trim((string) $xml->changelogurl) !== '') {
    $urls['changelogurl'] = (string) $xml->changelogurl;
} else {
    $warnings[] = 'CHANGELOG no <changelogurl>';
}

foreach ($xml->updateservers->server ?? [] as $server) {
    $urls['updateserver'] = (string) $server;
}

if (!isset($urls['updateserver'])) {
    $warnings[] = 'UPDATES no <updateservers> entry';
}

foreach ($urls as $what => $url) {
    if (!preg_match('/[?&]element=([^&]+)/', $url, $m) || $m[1] === $element) {
        continue;
    }

    // An add-on that is also shipped inside its own package (Convert Forms Pro)
    // may point at the package record. Worth a look, not a failure.
    if ($m[1] === 'pkg_' . $element) {
        $warnings[] = "ELEMENT {$what} asks for the package (element={$m[1]}); check that is intended";
        continue;
    }

    $failures[] = "ELEMENT {$what} asks for element={$m[1]}, should be {$element}";
}

// --------------------------------------------------------------- 5. no BOMs
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

foreach ($it as $file) {
    if (!$file->isFile() || !preg_match('/\.(php|xml|ini)$/i', $file->getFilename())) {
        continue;
    }

    $fh   = fopen($file->getPathname(), 'rb');
    $head = $fh ? (string) fread($fh, 3) : '';

    if ($fh) {
        fclose($fh);
    }

    if ($head === "\u{FEFF}") {
        $failures[] = 'BOM     ' . substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);
    }
}

// ------------------------------------------------------------------- report
echo "\n" . str_repeat('=', 72) . "\n";

if ($warnings) {
    echo "\nWARNINGS (" . count($warnings) . "):\n";
    foreach ($warnings as $w) {
        echo "  {$w}\n";
    }
}

if ($failures) {
    echo "\nFAILURES (" . count($failures) . "):\n";
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    echo "\nRESULT: FAIL\n";
    exit(1);
}

echo "\nRESULT: PASS\n";
exit(0);
