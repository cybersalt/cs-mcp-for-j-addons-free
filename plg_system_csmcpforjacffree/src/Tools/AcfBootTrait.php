<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;

/**
 * Talking to Advanced Custom Fields (Tassos) from inside an MCP tool. Read this
 * before adding a tool.
 *
 * - There is no component: a system plugin (acf), a framework plugin (nrframework)
 *   and one plugin in the fields group per field type (acf…).
 * - A field is a normal Joomla custom field. What the type can be set to is in the
 *   "fieldparams" column, custom CSS, layout and publishing rules in "params".
 * - The free and the Pro edition use the same tables. Which one is installed is in
 *   version.php. The free edition does not read settings only Pro has, so the tools
 *   refuse them there instead of storing something without effect.
 */
trait AcfBootTrait
{
	protected static bool $acfBooted = false;

	protected static array $acfActionLabels = [
		'core.manage'     => 'Access Administration Interface',
		'core.create'     => 'Create',
		'core.edit'       => 'Edit',
		'core.edit.own'   => 'Edit Own',
		'core.edit.state' => 'Edit State',
		'core.edit.value' => 'Edit Custom Field Value',
	];

	/** Components whose Fields screen Advanced Custom Fields is used on most. */
	protected static array $acfComponents = ['com_content', 'com_users', 'com_contact', 'com_dpcalendar'];

	// ------------------------------------------------------------------ install

	protected function acfInstalled(): bool
	{
		return $this->acfExtensionRow('plugin', 'acf', 'system') !== null
			&& $this->acfExtensionRow('plugin', 'nrframework', 'system') !== null
			&& is_file(JPATH_PLUGINS . '/system/acf/autoload.php')
			&& is_file(JPATH_PLUGINS . '/system/nrframework/autoload.php');
	}

	protected function acfNotInstalled(): ToolResult
	{
		return ToolResult::error(
			'Advanced Custom Fields is not installed on this site, or not completely, so there is nothing for this tool to work on. '
			. 'It comes from tassos.gr in a free and a Pro edition; install either one first.'
		);
	}

	/** @return string[] the plugins every field type needs and that are off */
	protected function acfOff(): array
	{
		$off = [];
		foreach (['acf' => 'the plugin System - Advanced Custom Fields', 'nrframework' => 'the plugin System - Tassos Framework'] as $element => $name) {
			if ((int) ($this->acfExtensionRow('plugin', $element, 'system')['enabled'] ?? 0) !== 1) {
				$off[] = $name;
			}
		}

		return $off;
	}

	/** Pro, free, or unknown when the version.php of the system plugin cannot be read. */
	protected function acfEdition(): string
	{
		$file = (string) @file_get_contents(JPATH_PLUGINS . '/system/acf/version.php');
		if (preg_match('/\$NR_PRO\s*=\s*["\']?([^"\';]*)["\']?\s*;/', $file, $m) !== 1) {
			return 'unknown';
		}

		return in_array(trim($m[1]), ['', '0'], true) ? 'free' : 'Pro';
	}

	protected function acfIsPro(): bool
	{
		return $this->acfEdition() === 'Pro';
	}

	protected function acfExtensionRow(string $type, string $element, string $folder = ''): ?array
	{
		$db = $this->db;
		$q  = $db->getQuery(true)
			->select($db->quoteName(['extension_id', 'element', 'folder', 'enabled', 'ordering', 'manifest_cache', 'params']))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . ' = ' . $db->quote($type))
			->where($db->quoteName('element') . ' = ' . $db->quote($element));
		if ($folder !== '') {
			$q->where($db->quoteName('folder') . ' = ' . $db->quote($folder));
		}

		return $db->setQuery($q)->loadAssoc() ?: null;
	}

	protected function acfRowVersion(?array $row): string
	{
		$m = json_decode((string) ($row['manifest_cache'] ?? ''), true);

		return is_array($m) && !empty($m['version']) ? (string) $m['version'] : 'unknown';
	}

	// --------------------------------------------------------------------- boot

	protected function acfBoot(): void
	{
		if (self::$acfBooted) {
			return;
		}
		self::$acfBooted = true;

		require_once JPATH_PLUGINS . '/system/nrframework/autoload.php';
		require_once JPATH_PLUGINS . '/system/acf/autoload.php';

		foreach (['plg_system_nrframework' => 'system/nrframework', 'plg_system_acf' => 'system/acf'] as $name => $folder) {
			$this->acfLanguage($name, JPATH_PLUGINS . '/' . $folder);
		}
	}

	protected function acfLanguage(string $name, string $own): void
	{
		try {
			$lang = Factory::getApplication()->getLanguage();
			$lang->load($name, JPATH_ADMINISTRATOR) || $lang->load($name, $own);
		} catch (\Throwable) {
			// Labels only.
		}
	}

	/** Vendor code may echo; an MCP answer must stay clean. */
	protected function acfQuiet(callable $fn): mixed
	{
		$level = ob_get_level();
		ob_start();
		try {
			return $fn();
		} finally {
			while (ob_get_level() > $level) {
				ob_end_clean();
			}
		}
	}

	// -------------------------------------------------------------- permissions

	protected function acfRequireSignedIn(User $actor): void
	{
		if ($actor->guest || (int) $actor->id === 0) {
			throw new McpException(-32002, 'Advanced Custom Fields tools need a signed-in Joomla account.');
		}
	}

	/** Someone who can open the Fields screen of at least one component. */
	protected function acfRequireFieldsScreen(User $actor): void
	{
		foreach (self::$acfComponents as $component) {
			if ($actor->authorise('core.manage', $component)) {
				return;
			}
		}
		$this->acfRefuse('core.manage', 'Articles, Users or Contacts, the components whose custom fields this is about');
	}

	protected function acfRefuse(string $action, string $where, string $how = ''): never
	{
		throw new McpException(-32002,
			'Refused: the Joomla account this AI app acts for does not have the "' . (self::$acfActionLabels[$action] ?? $action)
			. '" permission (' . $action . ') on ' . $where . '. MCP4J never lets the AI do more than that account could do in Joomla itself.'
			. ($how !== '' ? ' ' . $how : '')
		);
	}

	/** The Plugins screen: opening it, and changing something there. */
	protected function acfRequirePlugins(User $actor, string ...$actions): void
	{
		foreach (['core.manage', ...$actions] as $action) {
			if (!$actor->authorise($action, 'com_plugins')) {
				$this->acfRefuse($action, 'Plugins (com_plugins)');
			}
		}
	}

	protected function acfIsSuperUser(User $actor): bool
	{
		return (bool) $actor->authorise('core.admin');
	}

	protected function acfRequireSuperUser(User $actor, string $why): void
	{
		if (!$this->acfIsSuperUser($actor)) {
			throw new McpException(-32002, $this->acfNothing() . $why . ' That needs a Super User account.');
		}
	}

	// ------------------------------------------------------------------ plugins

	/** Saves the options of a plugin, or switches it, as the Plugins screen does. Returns what went wrong, or ''. */
	protected function acfSavePlugin(string $folder, string $element, array $change): string
	{
		$row   = $this->acfExtensionRow('plugin', $element, $folder);
		$table = new \Joomla\CMS\Table\Extension($this->db);
		if ($row === null || !$table->load((int) $row['extension_id'])) {
			return 'Joomla could not load the plugin record.';
		}
		if (array_key_exists('params', $change)) {
			$table->params = (string) json_encode($change['params'] === [] ? new \stdClass() : $change['params']);
		}
		if (array_key_exists('enabled', $change)) {
			$table->enabled = $change['enabled'] ? 1 : 0;
		}

		PluginHelper::importPlugin('extension');
		$app = Factory::getApplication();
		if (in_array(false, (array) $this->acfQuiet(static fn () => $app->triggerEvent('onExtensionBeforeSave', ['com_plugins.plugin', $table, false])), true)) {
			return 'Another plugin on this site stopped the save.';
		}
		if (!$table->check() || !$table->store()) {
			return 'Joomla could not store the plugin.';
		}
		try {
			$this->acfQuiet(static fn () => $app->triggerEvent('onExtensionAfterSave', ['com_plugins.plugin', $table, false]));
		} catch (\Throwable) {
			// Saved; a listener failing afterwards does not undo that.
		}
		$this->acfCleanCache('com_plugins', '_system', 'com_content', 'com_contact');

		return '';
	}

	protected function acfCleanCache(string ...$groups): void
	{
		foreach ($groups as $group) {
			foreach ([JPATH_CACHE, JPATH_ADMINISTRATOR . '/cache', JPATH_ROOT . '/cache'] as $base) {
				try {
					$cache = Factory::getContainer()->get(\Joomla\CMS\Cache\CacheControllerFactoryInterface::class)
						->createCacheController('callback', ['defaultgroup' => $group, 'cachebase' => $base]);
					$cache->clean($group);
				} catch (\Throwable) {
				}
			}
		}
	}
}
