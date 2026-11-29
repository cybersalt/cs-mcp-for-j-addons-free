<?php
/**
 * @package     MCP for Community Builder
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

class PlgSystemCsmcpforjcommunitybuilderInstallerScript implements InstallerScriptInterface
{
	private const LABEL = 'MCP for Community Builder';

	/** Install messages live in the .sys.ini under this prefix. */
	private const MSG = 'PLG_SYSTEM_CSMCPFORJCOMMUNITYBUILDER_POSTINSTALL_';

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
		if (!$this->coreInstalled()) {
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
					->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjcommunitybuilder'))
			)->execute();
		} catch (\Throwable $e) {
			$app->enqueueMessage(
				Text::sprintf(self::MSG . 'AUTOENABLE_FAILED', self::LABEL, htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')),
				'warning'
			);
		}

		$app->enqueueMessage(Text::sprintf(self::MSG . 'OK', self::LABEL), 'message');

		if (!is_dir(JPATH_ADMINISTRATOR . '/components/com_comprofiler')) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_MISSING', 'Community Builder'), 'notice');
		} else {
			$app->enqueueMessage(
				Text::sprintf(
					self::MSG . 'VENDOR_FOUND',
					trim('Community Builder ' . ($this->detectVersion() ?? '')),
					'check_cb_health'
				),
				'notice'
			);
			$app->enqueueMessage(Text::sprintf(self::MSG . 'REGISTRATION_AUDIT', 'get_cb_registration_config'), 'notice');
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
		$lang->load('plg_system_csmcpforjcommunitybuilder.sys', __DIR__)
			|| $lang->load('plg_system_csmcpforjcommunitybuilder.sys', JPATH_ADMINISTRATOR);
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

	/** Read from the package's manifest cache; including CB's libraries would boot CB into the installer request. */
	private function detectVersion(): ?string
	{
		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);

			foreach (['pkg_communitybuilder', 'com_comprofiler'] as $element) {
				$cache = (string) ($db->setQuery(
					$db->getQuery(true)
						->select($db->quoteName('manifest_cache'))
						->from($db->quoteName('#__extensions'))
						->where($db->quoteName('element') . ' = ' . $db->quote($element))
				)->loadResult() ?? '');

				$decoded = json_decode($cache, true);

				if (\is_array($decoded) && !empty($decoded['version'])) {
					return (string) $decoded['version'];
				}
			}
		} catch (\Throwable $e) {
			// Fall through.
		}

		return null;
	}
}
