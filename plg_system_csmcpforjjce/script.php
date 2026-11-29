<?php
/**
 * @package     MCP for JCE
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;

class PlgSystemCsmcpforjjceInstallerScript implements InstallerScriptInterface
{
	private const LABEL = 'MCP for JCE';

	/** Install messages live in the .sys.ini under this prefix. */
	private const MSG = 'PLG_SYSTEM_CSMCPFORJJCE_POSTINSTALL_';

	/** The version that fixed CVE-2026-48907. Below this, all write tools refuse. */
	private const CVE_FIX_VERSION = '2.9.99.5';

	/** Current recommended floor. Below this, CVE-2026-65891 is unpatched. */
	private const RECOMMENDED_VERSION = '2.9.99.10';

	public function install(InstallerAdapter $adapter): bool   { return true; }
	public function update(InstallerAdapter $adapter): bool    { return true; }
	public function uninstall(InstallerAdapter $adapter): bool { return true; }
	public function preflight(string $type, InstallerAdapter $adapter): bool { return true; }

	public function postflight(string $type, InstallerAdapter $adapter): bool
	{
		if (!in_array($type, ['install', 'update', 'discover_install'], true)) {
			return true;
		}

		$app = Factory::getApplication();
		$this->loadLanguage();

		// MCP for Joomla is what gives this add-on somewhere to register its
		// tools. Without it there is nothing to add on TO, so do not switch the
		// plugin on — Joomla installs plugins disabled, and we simply leave it
		// that way and explain. See coreInstalled().
		if (!$this->coreInstalled()) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'NO_CORE', self::LABEL), 'warning');

			$this->clearCaches();

			return true;
		}

		try {
			$db    = Factory::getContainer()->get(DatabaseInterface::class);
			$query = $db->getQuery(true)
				->update($db->quoteName('#__extensions'))
				->set($db->quoteName('enabled') . ' = 1')
				->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
				->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
				->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjjce'));
			$db->setQuery($query)->execute();
		} catch (\Throwable $e) {
			$app->enqueueMessage(
				Text::sprintf(self::MSG . 'AUTOENABLE_FAILED', self::LABEL, htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')),
				'warning'
			);
		}

		$app->enqueueMessage(Text::sprintf(self::MSG . 'OK', self::LABEL), 'message');

		$base = JPATH_ADMINISTRATOR . '/components/com_jce';

		if (!is_dir($base)) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_MISSING', 'JCE'), 'notice');
		} else {
			$version = $this->readVersion($base);

			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_FOUND', 'JCE', 'check_jce_health'), 'notice');

			$this->reportEdition($app);
			$this->warnOnVulnerableVersion($app, $version);
			$this->auditHint($app);
		}

		$app->enqueueMessage(
			Text::sprintf(self::MSG . 'NEXT', 'index.php?option=com_csmcpforj', 'index.php?option=com_csmcpforj&amp;view=support'),
			'message'
		);

		// A newly installed add-on's classes are invisible to a cached
		// autoloader and a warm opcache. See clearCaches().
		$this->clearCaches();

		return true;
	}

	/**
	 * This add-on's .sys.ini, where the install messages are. On a first install
	 * the plugin is not enabled yet, so Joomla has not loaded it: read it from the
	 * install source, or from administrator/language on discover_install.
	 */
	private function loadLanguage(): void
	{
		$lang = Factory::getApplication()->getLanguage();
		$lang->load('plg_system_csmcpforjjce.sys', __DIR__)
			|| $lang->load('plg_system_csmcpforjjce.sys', JPATH_ADMINISTRATOR);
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
	 * Version from the component manifest, falling back to the WF_VERSION
	 * constant, which is a plain literal in includes/constants.php:16.
	 */
	private function readVersion(string $base): ?string
	{
		$manifest = $base . '/jce.xml';

		if (is_file($manifest)) {
			$xml = @simplexml_load_file($manifest);

			if ($xml !== false) {
				$version = trim((string) ($xml->version ?? ''));

				if ($version !== '') {
					return $version;
				}
			}
		}

		$constants = $base . '/includes/constants.php';

		if (is_file($constants)) {
			$body = (string) @file_get_contents($constants);

			if (preg_match("/define\(\s*'WF_VERSION'\s*,\s*'([^']+)'/", $body, $m) === 1) {
				return $m[1];
			}
		}

		return null;
	}

	/**
	 * Say which edition is present.
	 *
	 * The Pro gate is one call in one place — models/cpanel.php:127-131 — and
	 * there is no licence-key check at runtime anywhere in the component.
	 */
	private function reportEdition(object $app): void
	{
		if (PluginHelper::isEnabled('system', 'jcepro')) {
			// plg_system_jcepro's enabled state is JCE's entire Pro gate. There is
			// deliberately no separate Pro add-on: it adds no table and no new
			// stored entity, only more keys inside the same #__wf_profiles.params.
			$app->enqueueMessage(Text::_(self::MSG . 'EDITION_PRO'), 'message');

			return;
		}

		$app->enqueueMessage(Text::_(self::MSG . 'EDITION_FREE'), 'notice');
	}

	/**
	 * JCE below 2.9.99.5 carries an actively exploited, CISA-KEV-listed 10.0.
	 *
	 * This is the loudest message this installer can produce, and rightly so.
	 * The documented in-the-wild attack writes a #__wf_profiles row that permits
	 * .php uploads — the exact table this add-on operates on.
	 */
	private function warnOnVulnerableVersion(object $app, ?string $version): void
	{
		if ($version === null) {
			$app->enqueueMessage(Text::_(self::MSG . 'VERSION_UNKNOWN'), 'warning');

			return;
		}

		if (version_compare($version, self::CVE_FIX_VERSION, '<')) {
			$app->enqueueMessage(
				Text::sprintf(self::MSG . 'VERSION_VULNERABLE', $version, self::CVE_FIX_VERSION, self::RECOMMENDED_VERSION),
				'error'
			);

			return;
		}

		if (version_compare($version, self::RECOMMENDED_VERSION, '<')) {
			$app->enqueueMessage(
				Text::sprintf(self::MSG . 'VERSION_OLD', $version, self::RECOMMENDED_VERSION),
				'warning'
			);
		}
	}

	private function auditHint(object $app): void
	{
		$app->enqueueMessage(Text::_(self::MSG . 'AUDIT_HINT'), 'notice');
	}
}
