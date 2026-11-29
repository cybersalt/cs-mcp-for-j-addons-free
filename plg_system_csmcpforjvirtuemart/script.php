<?php
/**
 * @package     MCP for VirtueMart
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

class PlgSystemCsmcpforjvirtuemartInstallerScript implements InstallerScriptInterface
{
	private const LABEL = 'MCP for VirtueMart';

	/** Install messages live in the .sys.ini under this prefix. */
	private const MSG = 'PLG_SYSTEM_CSMCPFORJVIRTUEMART_POSTINSTALL_';

	public function install(InstallerAdapter $adapter): bool   { return true; }
	public function update(InstallerAdapter $adapter): bool    { return true; }
	public function uninstall(InstallerAdapter $adapter): bool { return true; }
	public function preflight(string $type, InstallerAdapter $adapter): bool { return true; }

	public function postflight(string $type, InstallerAdapter $adapter): bool
	{
		if (!\in_array($type, ['install', 'update', 'discover_install'], true)) {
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
				->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjvirtuemart'));
			$db->setQuery($query)->execute();
		} catch (\Throwable $e) {
			$app->enqueueMessage(
				Text::sprintf(self::MSG . 'AUTOENABLE_FAILED', self::LABEL, htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')),
				'warning'
			);
		}

		$app->enqueueMessage(Text::sprintf(self::MSG . 'OK', self::LABEL), 'message');

		$base = JPATH_ADMINISTRATOR . '/components/com_virtuemart';

		if (!is_dir($base)) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_MISSING', 'VirtueMart'), 'notice');
		} else {
			$version = $this->detectVersion($base);

			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_FOUND', 'VirtueMart', 'check_virtuemart_health'), 'notice');

			$this->warnOnVulnerableVersion($app, $version);
			$this->warnOnJoomlaSix($app);
			$this->reportLanguageTables($app);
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
		$lang->load('plg_system_csmcpforjvirtuemart.sys', __DIR__)
			|| $lang->load('plg_system_csmcpforjvirtuemart.sys', JPATH_ADMINISTRATOR);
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
	 * VirtueMart's release number, read by regular expression from version.php.
	 *
	 * Deliberately not included: including it would declare `class vmVersion`
	 * into the installer request for no benefit, and on a Joomla 6 site without
	 * the compat aliases we want to touch as little VirtueMart PHP as possible.
	 */
	private function detectVersion(string $base): ?string
	{
		$file = $base . '/version.php';

		if (!is_file($file)) {
			return null;
		}

		$raw = (string) @file_get_contents($file);

		if (preg_match('/\$RELEASE\s*=\s*\'([^\']+)\'/', $raw, $m) === 1) {
			return $m[1];
		}

		return null;
	}

	/**
	 * VirtueMart below 4.8.0 has an unpatched critical payment-plugin flaw, and
	 * below 4.4.10 an authenticated RCE chain.
	 */
	private function warnOnVulnerableVersion(object $app, ?string $version): void
	{
		if ($version === null || version_compare($version, '4.8.0', '>=')) {
			return;
		}

		$app->enqueueMessage(Text::sprintf(self::MSG . 'VULN_CRITICAL', $version), 'error');

		if (version_compare($version, '4.4.10', '<')) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'VULN_OLD', $version), 'error');
		}
	}

	/**
	 * Report the Joomla 6 problem without gating anything on it.
	 *
	 * 47 of the 48 tools work directly against the database and load none of
	 * VirtueMart's PHP, so a broken compat setup does not stop them — but it
	 * does stop VirtueMart, and an administrator installing this add-on is
	 * exactly the person who should know.
	 */
	private function warnOnJoomlaSix(object $app): void
	{
		if (version_compare(JVERSION, '6.0', '<')) {
			return;
		}

		$aliasesLive = class_exists('JFactory') && class_exists('JPlugin');

		if (!$aliasesLive) {
			$app->enqueueMessage(Text::_(self::MSG . 'JOOMLA6_NO_ALIASES'), 'error');

			return;
		}

		$app->enqueueMessage(Text::_(self::MSG . 'JOOMLA6_PDF'), 'warning');
	}

	/**
	 * Point the administrator at the highest-value diagnostic straight away.
	 */
	private function reportLanguageTables(object $app): void
	{
		$app->enqueueMessage(Text::_(self::MSG . 'LANGUAGE_TABLES'), 'notice');
	}
}
