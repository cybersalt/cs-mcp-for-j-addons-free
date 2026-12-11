<?php
/**
 * @package     MCP for CS Learning Loop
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

class PlgSystemCsmcpforjcslearningloopInstallerScript implements InstallerScriptInterface
{
	private const LABEL = 'MCP for CS Learning Loop';

	/** Install messages live in the .sys.ini under this prefix. */
	private const MSG = 'PLG_SYSTEM_CSMCPFORJCSLEARNINGLOOP_POSTINSTALL_';

	public function install(InstallerAdapter $adapter): bool   { return true; }
	public function update(InstallerAdapter $adapter): bool    { return true; }
	public function uninstall(InstallerAdapter $adapter): bool { return true; }
	/** The add-on's classes use constants in traits (PHP 8.2); on 8.1 they would break every MCP request. */
	public function preflight(string $type, InstallerAdapter $adapter): bool
	{
		if ($type !== 'uninstall' && version_compare(PHP_VERSION, '8.2', '<')) {
			$this->loadLanguage();
			Factory::getApplication()->enqueueMessage(Text::sprintf(self::MSG . 'PHP_TOO_OLD', self::LABEL, '8.2', PHP_VERSION), 'error');

			return false;
		}

		return true;
	}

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
				->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjcslearningloop'));
			$db->setQuery($query)->execute();
		} catch (\Throwable $e) {
			$app->enqueueMessage(
				Text::sprintf(self::MSG . 'AUTOENABLE_FAILED', self::LABEL, htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')),
				'warning'
			);
		}

		$app->enqueueMessage(Text::sprintf(self::MSG . 'OK', self::LABEL), 'message');

		$this->removeOldAddon();

		if (!is_dir(JPATH_ADMINISTRATOR . '/components/com_cslearningloop')) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_MISSING', 'CS Learning Loop'), 'notice');
		} else {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_FOUND', 'CS Learning Loop', 'get_cslearningloop_status'), 'notice');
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
		$lang->load('plg_system_csmcpforjcslearningloop.sys', __DIR__)
			|| $lang->load('plg_system_csmcpforjcslearningloop.sys', JPATH_ADMINISTRATOR);
	}

	/**
	 * This add-on was MCP for CS Continuous Learning (plg_system_csmcpforjcslearning) up to 1.3.0.
	 * It only worked with the old package, so it is removed here. Best effort.
	 */
	private function removeOldAddon(): void
	{
		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);
			$id = (int) $db->setQuery(
				$db->getQuery(true)
					->select($db->quoteName('extension_id'))
					->from($db->quoteName('#__extensions'))
					->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
					->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
					->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjcslearning'))
			)->loadResult();

			if (!$id) {
				return;
			}

			$installer = new \Joomla\CMS\Installer\Installer();
			$installer->setDatabase($db);
			$installer->uninstall('plugin', $id);

			Factory::getApplication()->enqueueMessage(Text::_(self::MSG . 'OLD_REMOVED'), 'message');
		} catch (\Throwable $e) {
			// The old add-on is switched off already; an admin can uninstall it by hand.
		}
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

	/** Best effort: the PSR-4 autoload map, this add-on's files in opcache and Joomla's cache groups. Never fails an install. */
	private function clearCaches(): void
	{
		foreach ([JPATH_SITE . '/cache', JPATH_ADMINISTRATOR . '/cache'] as $cachePath) {
			$map = $cachePath . '/autoload_psr4.php';

			if (is_file($map)) {
				@unlink($map);
			}
		}

		// Only this add-on's own files: a whole opcache_reset() would empty the cache for every site on a shared host.
		$own = JPATH_PLUGINS . '/system/csmcpforjcslearningloop';

		if (function_exists('opcache_invalidate') && is_dir($own)) {
			try {
				foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($own, \FilesystemIterator::SKIP_DOTS)) as $file) {
					if ($file->isFile() && $file->getExtension() === 'php') {
						@opcache_invalidate($file->getPathname(), true);
					}
				}
			} catch (\Throwable $e) {
				// Best effort.
			}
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
