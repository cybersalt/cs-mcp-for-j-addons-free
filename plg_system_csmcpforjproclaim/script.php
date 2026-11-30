<?php
/**
 * @package     MCP for Proclaim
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

class PlgSystemCsmcpforjproclaimInstallerScript implements InstallerScriptInterface
{
	private const LABEL = 'MCP for Proclaim';

	/** Install messages live in the .sys.ini under this prefix. */
	private const MSG = 'PLG_SYSTEM_CSMCPFORJPROCLAIM_POSTINSTALL_';

	/** MCP for J 2.15.0 is the first version this add-on is built for (Proclaim discussion #2420). */
	private const MIN_CORE = '2.15.0';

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

		$coreVersion = $this->coreVersion();

		if ($coreVersion !== '' && version_compare($coreVersion, self::MIN_CORE, '<')) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'OLD_CORE', self::LABEL, self::MIN_CORE, $coreVersion), 'warning');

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
				->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjproclaim'));
			$db->setQuery($query)->execute();
		} catch (\Throwable $e) {
			$app->enqueueMessage(
				Text::sprintf(self::MSG . 'AUTOENABLE_FAILED', self::LABEL, htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')),
				'warning'
			);
		}

		$app->enqueueMessage(Text::sprintf(self::MSG . 'OK', self::LABEL), 'message');

		if (!is_dir(JPATH_ADMINISTRATOR . '/components/com_proclaim')) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_MISSING', 'Proclaim'), 'notice');
		} else {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_FOUND', 'Proclaim', 'get_proclaim_info'), 'notice');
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
		$lang->load('plg_system_csmcpforjproclaim.sys', __DIR__)
			|| $lang->load('plg_system_csmcpforjproclaim.sys', JPATH_ADMINISTRATOR);
	}

	/** Fails OPEN on a database error; the runtime guard in getSubscribedEvents() covers a wrong guess. */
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

	/** The pkg_csmcpforj version from manifest_cache, or '' when it can't be read. */
	private function coreVersion(): string
	{
		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);

			$query = $db->getQuery(true)
				->select($db->quoteName('manifest_cache'))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote('package'))
				->where($db->quoteName('element') . ' = ' . $db->quote('pkg_csmcpforj'));

			$cache = json_decode((string) $db->setQuery($query)->loadResult(), true);

			return \is_array($cache) ? (string) ($cache['version'] ?? '') : '';
		} catch (\Throwable $e) {
			return '';
		}
	}

	/** Best effort: the PSR-4 autoload map, opcache and Joomla's cache groups. Never fails an install. */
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
					// Best effort.
				}
			}
		}
	}
}
