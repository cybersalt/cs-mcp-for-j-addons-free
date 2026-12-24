<?php
/**
 * @package     MCP for Advanced Custom Fields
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

class PlgSystemCsmcpforjacffreeInstallerScript implements InstallerScriptInterface
{
	private const LABEL = 'MCP for Advanced Custom Fields';

	/** Install messages live in the .sys.ini under this prefix. */
	private const MSG = 'PLG_SYSTEM_CSMCPFORJACFFREE_POSTINSTALL_';

	public function install(InstallerAdapter $adapter): bool   { return true; }
	public function update(InstallerAdapter $adapter): bool    { return true; }
	public function uninstall(InstallerAdapter $adapter): bool { return true; }

	/** MCP for J needs PHP 8.2 as well. */
	public function preflight(string $type, InstallerAdapter $adapter): bool
	{
		if ($type !== 'uninstall' && version_compare(PHP_VERSION, '8.2', '<')) {
			Factory::getApplication()->enqueueMessage(Text::sprintf('JLIB_INSTALLER_MINIMUM_PHP', '8.2'), 'error');

			return false;
		}

		return true;
	}

	public function postflight(string $type, InstallerAdapter $adapter): bool
	{
		if (!in_array($type, ['install', 'update', 'discover_install'], true)) {
			return true;
		}

		$app = Factory::getApplication();
		$this->loadLanguage();

		// MCP for Joomla is what gives this add-on somewhere to register its
		// tools. Without it there is nothing to add on TO, so do not switch the
		// plugin on: Joomla installs plugins disabled, and we simply leave it
		// that way and explain. See coreInstalled().
		if (!$this->coreInstalled()) {
			// An update leaves the plugin on or off as it was, so its message claims neither.
			$app->enqueueMessage(Text::sprintf(self::MSG . ($type === 'update' ? 'NO_CORE_UPDATE' : 'NO_CORE'), self::LABEL), 'warning');

			$this->clearCaches();

			return true;
		}

		// First install only: an update keeps the plugin switched off when someone switched it off.
		if ($type !== 'update') {
			try {
				$db    = Factory::getContainer()->get(DatabaseInterface::class);
				$query = $db->getQuery(true)
					->update($db->quoteName('#__extensions'))
					->set($db->quoteName('enabled') . ' = 1')
					->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
					->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
					->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjacffree'));
				$db->setQuery($query)->execute();
			} catch (\Throwable $e) {
				$app->enqueueMessage(
					Text::sprintf(self::MSG . 'AUTOENABLE_FAILED', self::LABEL, htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')),
					'warning'
				);
			}
		}

		// Confirmation so the operator knows the install did something, MCP
		// add-ons by design have NO admin UI.
		if ($type !== 'update' || PluginHelper::isEnabled('system', 'csmcpforjacffree')) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'OK', self::LABEL), 'message');
		}

		// Advanced Custom Fields is a third-party extension (free and Pro). Installing this
		// add-on without it is harmless (every tool refuses cleanly), but say so
		// up front rather than letting the first tool call be the discovery.
		try {
			$db    = Factory::getContainer()->get(DatabaseInterface::class);
			$query = $db->getQuery(true)
				->select($db->quoteName('enabled'))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
				->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
				->where($db->quoteName('element') . ' = ' . $db->quote('acf'));

			$enabled = $db->setQuery($query)->loadResult();

			if ($enabled === null) {
				$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_MISSING', 'Advanced Custom Fields'), 'warning');
			} else {
				$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_FOUND', 'Advanced Custom Fields', 'check_acf_health'), 'notice');
			}
		} catch (\Throwable) {
			// Diagnostic only, never block an install over it.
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
		$lang->load('plg_system_csmcpforjacffree.sys', __DIR__)
			|| $lang->load('plg_system_csmcpforjacffree.sys', JPATH_ADMINISTRATOR);
	}

	/**
	 * Is the MCP for Joomla component present on this site?
	 *
	 * Checked at install time so an add-on installed on its own does not get
	 * switched on. The runtime guard in the plugin's getSubscribedEvents() is
	 * the one that actually protects the site; this is what makes the situation
	 * visible to whoever installed it.
	 *
	 * Fails OPEN on a database error: if we cannot tell, assume the component is
	 * there and let the install proceed normally.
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
	 * Drop the caches that can hide a freshly installed add-on: Joomla's PSR-4
	 * autoload map (the cause of the HTTP 500 Dragan Subotic reported on
	 * 2026-10-07), opcache, and Joomla's cache groups. All best-effort.
	 */
	private function clearCaches(): void
	{
		foreach ([JPATH_SITE . '/cache', JPATH_ADMINISTRATOR . '/cache'] as $cachePath) {
			$map = $cachePath . '/autoload_psr4.php';

			if (is_file($map)) {
				@unlink($map);
			}
		}

		if (function_exists('opcache_reset')) {
			@opcache_reset();
		}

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
