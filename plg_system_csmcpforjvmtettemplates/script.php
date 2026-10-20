<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;

/**
 * Installer script for the VMT/ET template MCP add-on.
 *
 * Auto-enables the plugin, then reports honestly what it found: which of our
 * templates are installed, whether any of them are VirtueMart-integrated, and
 * whether VirtueMart is actually present. A site with VirtueMart templates and
 * no VirtueMart is a real and confusing state, so it gets said out loud at
 * install time rather than turning up later as a wall of orphaned overrides.
 */
class PlgSystemCsmcpforjvmtettemplatesInstallerScript implements InstallerScriptInterface
{
	/** Markers that identify one of our templates in its manifest. */
	private const VENDOR_MARKERS = [
		'virtuemarttemplates',
		'energizethemes',
		'cybersalt',
	];

	public function install(InstallerAdapter $adapter): bool   { return true; }
	public function update(InstallerAdapter $adapter): bool    { return true; }
	public function uninstall(InstallerAdapter $adapter): bool { return true; }
	public function preflight(string $type, InstallerAdapter $adapter): bool { return true; }

	public function postflight(string $type, InstallerAdapter $adapter): bool
	{
		if (!\in_array($type, ['install', 'update', 'discover_install'], true)) {
			return true;
		}

		// MCP for Joomla is what gives this add-on somewhere to register its
		// tools. Without it there is nothing to add on TO, so do not switch the
		// plugin on — Joomla installs plugins disabled, and we simply leave it
		// that way and explain. See coreInstalled().
		if (!$this->coreInstalled()) {
			Factory::getApplication()->enqueueMessage(
				'MCP add-on for VMT and ET templates was installed but has been left DISABLED, because '
				. 'the MCP for Joomla extension is not on this site. This add-on only adds tools '
				. 'to MCP for Joomla - on its own it does nothing. Install MCP for Joomla first, '
				. 'then enable this plugin in System -> Plugins. Nothing is broken and the site is '
				. 'unaffected.',
				'warning'
			);

			$this->clearCaches();

			return true;
		}

		$app = Factory::getApplication();

		try {
			$db    = Factory::getContainer()->get(DatabaseInterface::class);
			$query = $db->getQuery(true)
				->update($db->quoteName('#__extensions'))
				->set($db->quoteName('enabled') . ' = 1')
				->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
				->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
				->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjvmtettemplates'));
			$db->setQuery($query)->execute();
		} catch (\Throwable $e) {
			$app->enqueueMessage(
				'csmcpforjvmtettemplates could not enable itself automatically (' . $e->getMessage()
				. '). Enable it by hand under System > Plugins.',
				'warning'
			);
		}

		$app->enqueueMessage(
			'MCP add-on for VMT and ET templates installed and active. 13 tools are now exposed to your '
			. 'connected MCP clients: template inventory, config schema and validated param writes, '
			. 'override drift detection against the VirtueMart core files each override shadows, unified '
			. 'diffs, legacy-path file read and write, and a per-template health audit. The tool worth '
			. 'starting with is check_vmtet_override_drift. There is no separate admin UI for this plugin '
			. 'by design — the tools appear in your MCP client automatically.',
			'message'
		);

		$templates = $this->detectTemplates();

		if ($templates === []) {
			$app->enqueueMessage(
				'No Cybersalt VMT (VirtueMartTemplates.net) or ET (EnergizeThemes.com) template was found '
				. 'on this site, so every tool in this add-on will refuse until one is installed. The '
				. 'add-on itself is installed correctly — there is simply nothing here for it to work on '
				. 'yet. Detection looks for a vendor marker in the manifest <author>, <authorUrl>, '
				. '<authorEmail> or <copyright> of each folder under templates/.',
				'notice'
			);

			return true;
		}

		$this->reportTemplates($app, $templates);
		$this->reportVirtueMart($app, $templates);
		$this->reportCoreGap($app);

		// A newly installed add-on's classes are invisible to a cached
		// autoloader and a warm opcache. See clearCaches().
		$this->clearCaches();

		return true;
	}

	/**
	 * Is the MCP for Joomla component present on this site?
	 *
	 * Checked at install time so an add-on installed on its own does not get
	 * switched on. The runtime guard in the plugin's getSubscribedEvents() is
	 * the one that actually protects the site; this is what makes the situation
	 * visible to whoever installed it, instead of leaving them with a plugin
	 * that is enabled and silently inert.
	 *
	 * Fails OPEN on a database error: if we cannot tell, assume the component is
	 * there and let the install proceed normally. Refusing a legitimate install
	 * over a transient hiccup would be the worse outcome, and the runtime guard
	 * still covers the case where we guessed wrong.
	 */
	private function coreInstalled(): bool
	{
		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);

			$query = $db->getQuery(true)
				->select('COUNT(*)')
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote('component'))
				->where($db->quoteName('element') . ' = ' . $db->quote('com_csmcpforj'));

			return (int) $db->setQuery($query)->loadResult() > 0;
		} catch (\Throwable $e) {
			return true;
		}
	}

	/**
	 * Drop the caches that can hide a freshly installed add-on.
	 *
	 * Reported by Dragan Subotic 2026-10-07: installing the JCE add-on produced
	 * an HTTP 500 about a minute later, cleared by a manual cache clean. The
	 * install itself was fine — what was stale was everything around it:
	 *
	 *  1. Joomla's PSR-4 autoload map. It is written once and reused; a plugin
	 *     installed after it was generated is simply not in it, so the
	 *     autoloader cannot find the new classes and the first request that
	 *     dispatches to them fatals. This is the one that actually caused the
	 *     500 — delete the map and Joomla rebuilds it on the next request.
	 *  2. opcache, which keeps serving the pre-install compiled files.
	 *  3. Joomla's own cache groups, which can hold a stale plugin list.
	 *
	 * All three are best-effort. A cache that cannot be cleared must never fail
	 * an install that otherwise succeeded, so every step swallows its errors —
	 * the worst case is the operator clearing the cache by hand, which is the
	 * situation before this method existed.
	 */
	private function clearCaches(): void
	{
		// 1. PSR-4 autoload map (both client caches — JPATH_CACHE is whichever
		//    client we happen to be running in).
		foreach ([JPATH_SITE . '/cache', JPATH_ADMINISTRATOR . '/cache'] as $cachePath) {
			$map = $cachePath . '/autoload_psr4.php';

			if (is_file($map)) {
				@unlink($map);
			}
		}

		// 2. opcache. opcache.restrict_api can make this throw or warn when
		//    called from outside the configured prefix; treat that as a no-op.
		if (function_exists('opcache_reset')) {
			@opcache_reset();
		}

		// 3. Joomla's cache groups.
		foreach ([JPATH_SITE . '/cache', JPATH_ADMINISTRATOR . '/cache'] as $cachePath) {
			if (!is_dir($cachePath)) {
				continue;
			}

			foreach ((array) glob($cachePath . '/*', GLOB_ONLYDIR) as $dir) {
				try {
					$cache = Factory::getCache(basename($dir), '');
					$cache->setCaching(true);
					$cache->clean();
				} catch (\Throwable $e) {
					// Best effort - keep going through the other groups.
				}
			}
		}
	}


	/**
	 * Templates under templates/ whose manifest names one of our brands.
	 *
	 * @return array<string, array{version:string, is_vm:bool}>
	 */
	private function detectTemplates(): array
	{
		$root = JPATH_SITE . '/templates';
		$out  = [];

		if (!is_dir($root)) {
			return $out;
		}

		foreach ((array) scandir($root) as $entry) {
			if (!\is_string($entry) || $entry === '.' || $entry === '..') {
				continue;
			}

			$manifest = $root . '/' . $entry . '/templateDetails.xml';

			if (!is_dir($root . '/' . $entry) || !is_file($manifest)) {
				continue;
			}

			$previous = libxml_use_internal_errors(true);
			$xml      = @simplexml_load_string((string) @file_get_contents($manifest));
			libxml_clear_errors();
			libxml_use_internal_errors($previous);

			if ($xml === false) {
				continue;
			}

			$haystack = strtolower(implode(' ', [
				(string) ($xml->author ?? ''),
				(string) ($xml->authorUrl ?? ''),
				(string) ($xml->authorEmail ?? ''),
				(string) ($xml->copyright ?? ''),
			]));

			foreach (self::VENDOR_MARKERS as $marker) {
				if (!str_contains($haystack, $marker)) {
					continue;
				}

				$out[$entry] = [
					'version' => trim((string) ($xml->version ?? '')),
					'is_vm'   => is_dir($root . '/' . $entry . '/html/com_virtuemart'),
				];

				break;
			}
		}

		ksort($out);

		return $out;
	}

	/** @param array<string, array{version:string, is_vm:bool}> $templates */
	private function reportTemplates(object $app, array $templates): void
	{
		$labels = [];

		foreach ($templates as $element => $info) {
			$labels[] = $element . ' ' . ($info['version'] === '' ? '(no version)' : $info['version'])
				. ($info['is_vm'] ? ' [VirtueMart]' : '');
		}

		$app->enqueueMessage(
			\count($templates) . ' VMT/ET template(s) detected: ' . implode(', ', $labels)
			. '. Use the FOLDER name as the "element" argument to every tool here — not the <name> in '
			. 'templateDetails.xml, which is unreliable (Avant ships <name>Avant</name> from the folder '
			. '"avant", and Captiva ships <name>captivashop</name>). The [VirtueMart] marker comes from '
			. 'probing for html/com_virtuemart/, not from the brand: several ET-branded templates are '
			. 'VirtueMart shop templates.',
			'message'
		);
	}

	/** @param array<string, array{version:string, is_vm:bool}> $templates */
	private function reportVirtueMart(object $app, array $templates): void
	{
		$vmTemplates = array_keys(array_filter($templates, static fn (array $t): bool => $t['is_vm']));

		if ($vmTemplates === []) {
			return;
		}

		if (is_dir(JPATH_SITE . '/components/com_virtuemart')) {
			$app->enqueueMessage(
				'VirtueMart is installed, so override drift detection will work against the real core '
				. 'view files. Run check_vmtet_override_drift on ' . implode(', ', $vmTemplates)
				. ' to see which of their VirtueMart overrides have fallen behind. An override is a frozen '
				. 'copy of a core view: when VirtueMart improves the original, the shop silently keeps '
				. 'rendering the old one with no error anywhere.',
				'message'
			);

			return;
		}

		$app->enqueueMessage(
			implode(', ', $vmTemplates) . ' ship a html/com_virtuemart/ override tree, but VirtueMart is '
			. 'NOT installed on this site. Those overrides are inert and check_vmtet_override_drift will '
			. 'correctly report every one of them as an orphan — the cause is the missing component, not '
			. 'a fault in the templates.',
			'notice'
		);
	}

	private function reportCoreGap(object $app): void
	{
		$app->enqueueMessage(
			'Note on the file tools: cs-mcp-for-j core\'s list_template_files, read_template_file and '
			. 'write_template_file cannot see these templates at all. Core resolves paths under '
			. 'media/templates/<client>/<template>/, and VMT/ET templates install to the legacy '
			. 'templates/<element>/ path with no <media> element in their manifest, so that directory '
			. 'never exists. Core also denylists .php for writes, and every VirtueMart override is .php. '
			. 'This add-on therefore ships its own legacy-path file tools. That path limitation is a gap '
			. 'in cs-mcp-for-j core which ideally gets fixed there; the lasting value of this add-on is '
			. 'the drift detection, not the path workaround. Writing .php requires allow_php:true on every '
			. 'individual call, and any existing .php file is backed up first.',
			'notice'
		);
	}
}
