<?php
/**
 * @package     MCP for Failed Login Attempts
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

class PlgSystemCsmcpforjfailedloginsfreeInstallerScript implements InstallerScriptInterface
{
	private const LABEL = 'MCP for Failed Login Attempts';

	/** Install messages live in the .sys.ini under this prefix. */
	private const MSG = 'PLG_SYSTEM_CSMCPFORJFAILEDLOGINSFREE_POSTINSTALL_';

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

		// Without MCP4J there is nothing to add tools to: leave the plugin off.
		if (!$this->extensionExists('component', 'com_csmcpforj')) {
			// An update leaves the plugin as it is, so that message says nothing about on or off.
			$app->enqueueMessage(
				$type === 'update' ? Text::sprintf(self::MSG . 'NO_CORE_UPDATE', self::LABEL) : Text::sprintf(self::MSG . 'NO_CORE', self::LABEL),
				'warning'
			);

			$this->clearCaches();

			return true;
		}

		// First install only: an update leaves a plugin off that somebody switched off.
		$on = $type !== 'update' || PluginHelper::isEnabled('system', 'csmcpforjfailedloginsfree');

		if ($type !== 'update') {
			try {
				$db = Factory::getContainer()->get(DatabaseInterface::class);
				$db->setQuery(
					$db->getQuery(true)
						->update($db->quoteName('#__extensions'))
						->set($db->quoteName('enabled') . ' = 1')
						->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
						->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
						->where($db->quoteName('element') . ' = ' . $db->quote('csmcpforjfailedloginsfree'))
				)->execute();
			} catch (\Throwable $e) {
				$on = false;
				$app->enqueueMessage(
					Text::sprintf(self::MSG . 'AUTOENABLE_FAILED', self::LABEL, htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')),
					'warning'
				);
			}
		}

		if ($on) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'OK', self::LABEL), 'message');
		}

		if (!$this->extensionExists('component', 'com_failedloginattempts')) {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_MISSING', 'Failed Login Attempts'), 'notice');
		} else {
			$app->enqueueMessage(Text::sprintf(self::MSG . 'VENDOR_FOUND', 'Failed Login Attempts', 'get_failedlogins_component_info'), 'notice');
		}

		$app->enqueueMessage(
			Text::sprintf(self::MSG . 'NEXT', 'index.php?option=com_csmcpforj', 'index.php?option=com_csmcpforj&amp;view=support'),
			'message'
		);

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
		$lang->load('plg_system_csmcpforjfailedloginsfree.sys', __DIR__)
			|| $lang->load('plg_system_csmcpforjfailedloginsfree.sys', JPATH_ADMINISTRATOR);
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
	 * autoload map and opcache. Best-effort only. Joomla's cache groups are
	 * left alone: other extensions keep state there (Login as User's pending
	 * one-time links, for one), and a new plugin needs neither of them cleared.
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
	}
}
