<?php
/**
 * @package     MCP for Cookies Policy Notification Bar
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

class PlgSystemCsmcpforjcpnbfreeInstallerScript implements InstallerScriptInterface
{
	private const LABEL = 'MCP for Cookies Policy Notification Bar';

	/** Install messages live in the .sys.ini under this prefix. */
	private const MSG = 'PLG_SYSTEM_CSMCPFORJCPNBFREE_POSTINSTALL_';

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

		// Without MCP for Joomla there is nothing to add tools TO, so leave the
		// plugin disabled (Joomla installs plugins disabled) and explain.
		if (!$this->extensionExists('component', 'com_csmcpforj')) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'NO_CORE', self::LABEL), 'warning');

			$this->clearCaches();

			return true;
		}

		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);
			$db->setQuery(
				$db->getQuery(true)
					->update($db->quoteName('#__extensions'))
					->set($db->quoteName('enabled') . ' = 1')
					->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
					->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
					->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjcpnbfree'))
			)->execute();
		} catch (\Throwable $e) {
			$app->enqueueMessage(
				Text::sprintf(self::MSG . 'AUTOENABLE_FAILED', self::LABEL, htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')),
				'warning'
			);
		}

		$app->enqueueMessage(Text::sprintf(self::MSG . 'OK', self::LABEL), 'message');

		if (!$this->extensionExists('plugin', 'cookiespolicynotificationbar', 'system')) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_MISSING', 'Cookies Policy Notification Bar'), 'notice');
			$app->enqueueMessage(Text::_(self::MSG . 'VERSION_REQUIRED'), 'notice');
		} else {
			$app->enqueueMessage(
				Text::sprintf(self::MSG . 'VENDOR_FOUND', 'Cookies Policy Notification Bar', 'check_cpnb_health'),
				'notice'
			);
			$app->enqueueMessage(Text::_(self::MSG . 'PRO_ADDON'), 'notice');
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
		$lang->load('plg_system_csmcpforjcpnbfree.sys', __DIR__)
			|| $lang->load('plg_system_csmcpforjcpnbfree.sys', JPATH_ADMINISTRATOR);
	}

	/** Fails OPEN on a database error, so an install never fails on the check itself. */
	private function extensionExists(string $type, string $element, string $folder = ''): bool
	{
		try {
			$db    = Factory::getContainer()->get(DatabaseInterface::class);
			$query = $db->getQuery(true)
				->select('COUNT(*)')
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote($type))
				->where($db->quoteName('element') . ' = ' . $db->quote($element));

			if ($folder !== '') {
				$query->where($db->quoteName('folder') . ' = ' . $db->quote($folder));
			}

			return (int) $db->setQuery($query)->loadResult() > 0;
		} catch (\Throwable $e) {
			return true;
		}
	}

	/**
	 * Drop the caches that can hide a freshly installed add-on: Joomla's PSR-4
	 * autoload map, opcache, and Joomla's cache groups. Best-effort only.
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
				// Never touch Login as User's pending one-time links, or any other
				// extension's non-cache state that happens to live under cache/.
				if (basename((string) $dir) === 'plg_system_loginasuser') {
					continue;
				}

				try {
					$cache = Factory::getCache(basename((string) $dir), '');
					$cache->setCaching(true);
					$cache->clean();
				} catch (\Throwable $e) {
					// Best effort.
				}
			}
		}
	}
}
