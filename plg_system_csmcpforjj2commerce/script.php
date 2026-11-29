<?php
/**
 * @package     MCP for J2Commerce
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

class PlgSystemCsmcpforjj2commerceInstallerScript implements InstallerScriptInterface
{
	private const LABEL = 'MCP for J2Commerce';

	/** Install messages live in the .sys.ini under this prefix. */
	private const MSG = 'PLG_SYSTEM_CSMCPFORJJ2COMMERCE_POSTINSTALL_';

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

		// Without MCP for J there is nothing to add tools TO. Joomla installs
		// plugins disabled; leave it that way and explain.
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
				->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjj2commerce'));
			$db->setQuery($query)->execute();
		} catch (\Throwable $e) {
			$app->enqueueMessage(
				Text::sprintf(self::MSG . 'AUTOENABLE_FAILED', self::LABEL, htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')),
				'warning'
			);
		}

		$app->enqueueMessage(Text::sprintf(self::MSG . 'OK', self::LABEL), 'message');

		$base = JPATH_ADMINISTRATOR . '/components/com_j2commerce';

		if (!is_dir($base)) {
			if (is_dir(JPATH_ADMINISTRATOR . '/components/com_j2store')) {
				$app->enqueueMessage(Text::_(self::MSG . 'VENDOR_LEGACY'), 'notice');
			} else {
				$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_MISSING', 'J2Commerce'), 'notice');
			}
		} else {
			$version = $this->detectVersion($base);

			$app->enqueueMessage(
				Text::sprintf(self::MSG . 'VENDOR_FOUND', $version !== null ? 'J2Commerce ' . $version : 'J2Commerce', 'check_j2commerce_health'),
				'notice'
			);
			$app->enqueueMessage(Text::_(self::MSG . 'TAX_CHECK'), 'notice');
		}

		$app->enqueueMessage(
			Text::sprintf(self::MSG . 'NEXT', 'index.php?option=com_csmcpforj', 'index.php?option=com_csmcpforj&amp;view=support'),
			'message'
		);

		// A newly installed add-on's classes are invisible to a cached autoloader and a warm opcache.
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
		$lang->load('plg_system_csmcpforjj2commerce.sys', __DIR__)
			|| $lang->load('plg_system_csmcpforjj2commerce.sys', JPATH_ADMINISTRATOR);
	}

	/**
	 * Is the MCP for Joomla component present on this site?
	 *
	 * Fails OPEN on a database error: if we cannot tell, assume the component is
	 * there and let the install proceed normally. The runtime guard in the
	 * plugin's getSubscribedEvents() still covers the case where we guessed wrong.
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
	 * autoload map (a plugin installed after it was written is not in it, and the
	 * first request that dispatches to the new classes fatals), opcache, and
	 * Joomla's cache groups. All best-effort — a cache that cannot be cleared
	 * must never fail an install that otherwise succeeded.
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

	/** Read by regular expression; including version.php would define constants into the installer request. */
	private function detectVersion(string $base): ?string
	{
		$file = $base . '/version.php';

		if (!is_file($file)) {
			return null;
		}

		$raw = (string) @file_get_contents($file);

		if (preg_match("/define\\(\\s*'J2COMMERCE_VERSION'\\s*,\\s*'([^']+)'/", $raw, $m) === 1) {
			return $m[1];
		}

		return null;
	}
}
