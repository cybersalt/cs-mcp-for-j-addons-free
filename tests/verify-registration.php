<?php

/**
 * verify-registration.php — can every tool in an add-on actually be CONSTRUCTED?
 *
 * WHY THIS EXISTS. cs-mcp-for-j registers an add-on's tools with
 *
 *     foreach (self::TOOLS as $toolClass) { $registry->register(new $toolClass($db)); }
 *
 * and there is no per-tool guard. So if ONE class fails to autoload, has a
 * fatal in its constructor, or trips a trait/interface conflict, the exception
 * propagates out of onRegisterTools() and the dispatcher swallows it — and the
 * site loses ALL of that add-on's tools, silently. No error, no log line, no
 * partial registration. The add-on simply contributes nothing and looks
 * installed-and-enabled while doing so.
 *
 * That is not hypothetical: on 2026-09-14 plg_system_csmcpforjsppagebuilder was
 * installed and enabled on a live site, with all 66 of its files on disk and the
 * correct core version present, and contributed exactly 0 of its 62 tools.
 *
 * verify-addon.php cannot catch this. Its gates check that files exist, that
 * namespaces match paths, and that names are unique — all static. A class can
 * pass every one of those and still explode the moment you say `new`.
 *
 * WHAT THIS DOES. Stubs just enough of Joomla and of cs-mcp-for-j's MCP layer to
 * make the tool classes loadable, then constructs every registered tool and
 * calls the four metadata methods the MCP server calls during tools/list —
 * getName(), getDescription(), getInputSchema(), getRequiredPermission() — plus
 * getCategory() and getMcpAnnotations(). It does NOT call run(), so nothing
 * touches a database and no vendor code executes.
 *
 * It also re-checks two things that only bite at serialisation time:
 *   - an input schema whose `properties` is an empty PHP array, which
 *     json_encode()s to `[]` instead of `{}` and makes strict MCP clients reject
 *     the entire tools/list response;
 *   - a description or name that is empty, which some clients drop silently.
 *
 * USAGE
 *     php tests/verify-registration.php plg_system_csmcpforjeasyblog
 *
 * To sweep every add-on, loop over the plg_system_csmcpforj* directories and
 * pass each basename.
 *
 * Exit 0 pass / 1 fail / 2 bad args.
 */

$root = $argv[1] ?? null;

if ($root === null) {
	fwrite(STDERR, "usage: php tests/verify-registration.php <addon-folder>\n");
	exit(2);
}

if (!is_dir($root)) {
	$root = dirname(__DIR__) . '/' . $root;
}

if (!is_dir($root)) {
	fwrite(STDERR, "not a directory: {$root}\n");
	exit(2);
}

$root    = realpath($root);
$element = preg_replace('/^plg_system_/', '', basename($root));
$nsRoot  = 'Cybersalt\\Plugin\\System\\' . ucfirst($element);

echo "Registration smoke test: " . basename($root) . "\n\n";

// ---------------------------------------------------------------------------
// Minimal Joomla + cs-mcp-for-j stubs. Only what a tool class touches at
// construction and metadata time.
// ---------------------------------------------------------------------------

define('_JEXEC', 1);

if (!defined('JPATH_ROOT')) {
	define('JPATH_ROOT', sys_get_temp_dir() . '/verify-registration-root');
}

if (!defined('JPATH_ADMINISTRATOR')) {
	define('JPATH_ADMINISTRATOR', JPATH_ROOT . '/administrator');
}

eval(<<<'STUBS'
namespace Joomla\Database {
	interface DatabaseInterface {}
	class StubDriver implements DatabaseInterface {
		public function getPrefix() { return 'jos_'; }
		public function quoteName($n, $a = null) { return '`' . $n . '`'; }
		public function quote($v) { return "'" . $v . "'"; }
		public function getQuery($new = false) { return new \Joomla\Database\StubQuery(); }
		public function setQuery($q, $o = 0, $l = 0) { return $this; }
		public function loadAssocList() { return []; }
		public function loadAssoc() { return null; }
		public function loadResult() { return null; }
		public function loadObjectList() { return []; }
		public function execute() { return true; }
		public function getTableList() { return []; }
		public function getTableColumns($t, $typeOnly = true) { return []; }
	}
	class StubQuery {
		public function __call($m, $a) { return $this; }
		public function __toString() { return ''; }
	}
}

namespace Joomla\CMS\User {
	class User { public $id = 0; public $name = 'stub'; }
}

namespace Joomla\CMS\Application {
	class SiteApplication {}
}

// Tools whose descriptions are language strings (JoomRecipe) and tools that take
// plugin params (a Registry) need these at metadata time.
namespace Joomla\CMS\Language {
	class Text {
		public static function _($k, ...$a) { return (string) $k; }
		public static function sprintf($k, ...$a) { return (string) $k; }
	}
}

namespace Joomla\Registry {
	class Registry {
		private array $d;
		public function __construct($data = []) { $this->d = is_array($data) ? $data : (array) json_decode((string) $data, true); }
		public function get($k, $default = null) { return $this->d[$k] ?? $default; }
		public function toArray() { return $this->d; }
	}
}

namespace Joomla\CMS\Factory {
}

namespace Joomla\CMS {
	class Factory {
		public static $application = null;
		public static function getApplication() { return null; }
		public static function getContainer() { return null; }
	}
}

namespace Cybersalt\Component\Csmcpforj\Administrator\MCP {
	use Joomla\CMS\User\User;
	use Joomla\Database\DatabaseInterface;

	class ToolResult {
		public static function text($t, $e = false) { return new self(); }
		public static function json($d, $e = false) { return new self(); }
		public static function error($m) { return new self(); }
	}

	interface ToolInterface {}

	abstract class AbstractTool implements ToolInterface {
		public function __construct(protected readonly DatabaseInterface $db) {}
		final public function execute(array $a, User $u): ToolResult {
			try { return $this->run($a, $u); }
			catch (\Throwable $e) { return ToolResult::error($e->getMessage()); }
		}
		abstract protected function run(array $a, User $u): ToolResult;
		public function getCategory(): string {
			$p = explode('\\', static::class);
			$i = array_search('Tools', $p, true);
			if ($i === false || !isset($p[$i + 1])) { return 'general'; }
			return strtolower((string) preg_replace('/([a-z])([A-Z])/', '$1_$2', (string) $p[$i + 1]));
		}
		public function getMcpAnnotations(): array { return []; }
		protected function requireString(array $a, string $k): string { return (string) ($a[$k] ?? ''); }
		protected function requirePositiveInt(array $a, string $k): int { return (int) ($a[$k] ?? 1); }
	}
}
STUBS);

// ---------------------------------------------------------------------------
// Autoloader mapping the add-on's namespace onto src/.
// ---------------------------------------------------------------------------

spl_autoload_register(static function (string $class) use ($nsRoot, $root): void {
	if (!str_starts_with($class, $nsRoot . '\\')) {
		return;
	}

	$rel  = str_replace('\\', '/', substr($class, strlen($nsRoot) + 1));
	$file = $root . '/src/' . $rel . '.php';

	if (is_file($file)) {
		require_once $file;
	}
});

// ---------------------------------------------------------------------------
// Pull the registered class list straight out of the extension class, so this
// tests what would ACTUALLY be registered rather than what happens to be on disk.
// ---------------------------------------------------------------------------

$extFiles = glob($root . '/src/Extension/*.php');

if (!$extFiles) {
	fwrite(STDERR, "no extension class under src/Extension/\n");
	exit(2);
}

$extSrc = (string) file_get_contents($extFiles[0]);
preg_match_all(
	'/\\\\?' . preg_quote($nsRoot, '/') . '\\\\(Tools\\\\[A-Za-z0-9_\\\\]+)::class/',
	$extSrc,
	$m
);

$registered = array_values(array_unique($m[1] ?? []));

if (!$registered) {
	fwrite(STDERR, "no tool classes referenced in " . basename($extFiles[0]) . "\n");
	exit(2);
}

echo "Registered tool classes: " . count($registered) . "\n\n";

// ---------------------------------------------------------------------------
// Construct each one, exactly as ToolRegistry would.
// ---------------------------------------------------------------------------

$db       = new \Joomla\Database\StubDriver();
$failures = [];
$warnings = [];
$names    = [];
$ok       = 0;

foreach ($registered as $short) {
	$fqcn = $nsRoot . '\\' . $short;

	try {
		if (!class_exists($fqcn)) {
			$failures[] = ['LOAD', $short, 'class_exists() false — autoload failed'];
			continue;
		}

		$tool = new $fqcn($db);

		$name = $tool->getName();
		$desc = $tool->getDescription();
		$schema = $tool->getInputSchema();
		$perm = $tool->getRequiredPermission();
		$cat  = $tool->getCategory();
		$tool->getMcpAnnotations();

		if ($name === '') {
			$failures[] = ['NAME', $short, 'getName() returned an empty string'];
			continue;
		}

		if (isset($names[$name])) {
			$failures[] = ['DUPE', $short, "name '{$name}' already registered by {$names[$name]}"];
			continue;
		}

		$names[$name] = $short;

		if (trim((string) $desc) === '') {
			$warnings[] = ['DESC', $short, 'empty description — some clients drop the tool'];
		}

		if (!in_array($perm, ['use', 'write'], true)) {
			$warnings[] = ['PERM', $short, "getRequiredPermission() returned '{$perm}' (expected use|write)"];
		}

		// The empty-properties shape. NOT a failure: cs-mcp-for-j normalises it
		// centrally in ToolRegistry::describeForMcp() (`$inputSchema['properties']
		// = new \stdClass()`), added 2026-08-15 after Claude Desktop 1.30096
		// rejected a tools/list carrying 12 offenders with "expected record,
		// received array". Verified on the wire 2026-09-14: a tool declaring
		// `'properties' => []` is served as `"properties": {}`.
		//
		// So this is a style note only — worth surfacing because a tool that
		// declares stdClass itself is self-documenting and does not depend on
		// the core fix staying in place, but nothing breaks either way.
		if (is_array($schema) && array_key_exists('properties', $schema)
			&& is_array($schema['properties']) && $schema['properties'] === []) {
			$warnings[] = [
				'SCHEMA', $short,
				'inputSchema.properties is an empty PHP array. Harmless — core rewrites it to '
				. 'stdClass before serialising — but declaring new \stdClass() directly does not '
				. 'rely on that.',
			];
		}

		$encoded = json_encode($schema);

		if ($encoded === false) {
			$failures[] = ['SCHEMA', $short, 'inputSchema is not JSON-encodable: ' . json_last_error_msg()];
			continue;
		}

		$ok++;
	} catch (\Throwable $e) {
		$failures[] = [
			'CONSTRUCT',
			$short,
			get_class($e) . ': ' . $e->getMessage()
				. ' @ ' . basename($e->getFile()) . ':' . $e->getLine(),
		];
	}
}

echo "  constructed + queried cleanly: {$ok}/" . count($registered) . "\n";

if ($warnings) {
	echo "\nWARNINGS (" . count($warnings) . "):\n";

	foreach ($warnings as [$code, $cls, $msg]) {
		printf("  %-8s %s\n           %s\n", $code, $cls, $msg);
	}
}

echo "\n" . str_repeat('=', 72) . "\n\n";

if ($failures) {
	echo 'FAILURES (' . count($failures) . "):\n";

	foreach ($failures as [$code, $cls, $msg]) {
		printf("  %-10s %s\n             %s\n", $code, $cls, $msg);
	}

	echo "\nAny ONE of these costs the site EVERY tool in this add-on, silently.\n";
	echo "RESULT: FAIL\n";
	exit(1);
}

echo "RESULT: PASS — all " . count($registered) . " tools construct and describe themselves\n";
exit(0);
