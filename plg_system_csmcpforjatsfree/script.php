<?php
/**
 * @package     MCP for Akeeba Ticket System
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

class PlgSystemCsmcpforjatsfreeInstallerScript implements InstallerScriptInterface
{
	/**
	 * Names used inside the install messages. Product and tool names are never
	 * translated, so they are passed in rather than written into each language.
	 */
	private const ADDON_NAME  = 'MCP for Akeeba Ticket System';
	private const VENDOR_NAME = 'Akeeba Ticket System';
	private const HEALTH_TOOL = 'check_ats_health';

	// Every message below lives in the .sys.ini. During an install Joomla loads
	// only the package's .sys.ini; the plugin's own .ini is not loaded until the
	// plugin runs, which on a first install it does not (it is still disabled
	// when postflight runs). A key that lives only in the .ini would show as the
	// raw constant. Keys are written out in full so a search finds them.

	public function install(InstallerAdapter $adapter): bool   { return true; }
	public function update(InstallerAdapter $adapter): bool    { return true; }
	public function uninstall(InstallerAdapter $adapter): bool { return true; }
	public function preflight(string $type, InstallerAdapter $adapter): bool { return true; }

	public function postflight(string $type, InstallerAdapter $adapter): bool
	{
		if (!in_array($type, ['install', 'update', 'discover_install'], true)) {
			return true;
		}

		// MCP for Joomla is what gives this add-on somewhere to register its
		// tools. Without it there is nothing to add on TO, so do not switch the
		// plugin on — Joomla installs plugins disabled, and we simply leave it
		// that way and explain. See coreInstalled().
		if (!$this->coreInstalled()) {
			Factory::getApplication()->enqueueMessage(
				Text::sprintf('PLG_SYSTEM_CSMCPFORJATSFREE_POSTINSTALL_NO_CORE', self::ADDON_NAME),
				'warning'
			);

			$this->clearCaches();

			return true;
		}

		$app     = Factory::getApplication();
		$enabled = true;

		try {
			$db    = Factory::getContainer()->get(DatabaseInterface::class);
			$query = $db->getQuery(true)
				->update($db->quoteName('#__extensions'))
				->set($db->quoteName('enabled') . ' = 1')
				->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
				->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
				->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjatsfree'));
			$db->setQuery($query)->execute();
		} catch (\Throwable $e) {
			$enabled = false;
			$app->enqueueMessage(
				Text::sprintf('PLG_SYSTEM_CSMCPFORJATSFREE_POSTINSTALL_AUTOENABLE_FAILED', $e->getMessage()),
				'warning'
			);
		}

		if ($enabled) {
			$app->enqueueMessage(Text::sprintf('PLG_SYSTEM_CSMCPFORJATSFREE_POSTINSTALL_OK', self::ADDON_NAME), 'message');
		}

		// ATS is not a hard dependency at install time — someone may install the
		// add-on first — but silently doing nothing afterwards is a confusing
		// outcome, so say plainly what is missing.
		if (!is_dir(JPATH_ADMINISTRATOR . '/components/com_ats')) {
			$app->enqueueMessage(Text::sprintf('PLG_SYSTEM_CSMCPFORJATSFREE_POSTINSTALL_VENDOR_MISSING', self::VENDOR_NAME), 'notice');
		} else {
			$app->enqueueMessage(
				Text::sprintf('PLG_SYSTEM_CSMCPFORJATSFREE_POSTINSTALL_VENDOR_FOUND', self::VENDOR_NAME, self::HEALTH_TOOL),
				'notice'
			);
		}

		// Last: where to go next, and where to get help. Joomla keeps plain
		// links in queued messages.
		$app->enqueueMessage(Text::_('PLG_SYSTEM_CSMCPFORJATSFREE_POSTINSTALL_NEXT'), 'message');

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

}
