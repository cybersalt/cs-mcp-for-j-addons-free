<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Table\Table;
use Joomla\CMS\User\User;

/**
 * Talking to Google Structured Data (com_gsd, Tassos Marinos) from inside an MCP tool.
 * Read this before adding a tool.
 *
 * - An item says which markup goes on which pages: a row in #__gsd with a few columns,
 *   and a JSON "params" column with its fields and publishing rules.
 * - The settings are one row, "config", in #__gsd_config. It does not exist before the
 *   first save.
 * - The integrations (Joomla Content, menus, shops, events) are plugins in the group gsd.
 * - The free and the Pro edition share that schema. Which one is installed is in
 *   version.php. The free edition has one content type and one integration, so the
 *   tools refuse the rest there instead of storing something without effect.
 * - The markup is printed by the plugin system/gsd, with Tassos' framework plugin
 *   (system/nrframework) under it.
 */
trait GsdBootTrait
{
	protected static bool $gsBooted = false;

	/** What stays the same during one call, so that 2,000 items do not ask for it 2,000 times. */
	protected array $gsKept = [];

	protected function gsOnce(string $key, callable $fn): mixed
	{
		if (!array_key_exists($key, $this->gsKept)) {
			$this->gsKept[$key] = $fn();
		}

		return $this->gsKept[$key];
	}

	protected static array $gsActionLabels = [
		'core.manage'     => 'Access Administration Interface',
		'core.admin'      => 'Configure ACL & Options',
		'core.create'     => 'Create',
		'core.edit'       => 'Edit',
		'core.edit.state' => 'Edit State',
		'core.delete'     => 'Delete',
	];

	// ------------------------------------------------------------------ install

	protected function gsInstalled(): bool
	{
		return $this->gsExtensionRow('component', 'com_gsd') !== null
			&& is_file($this->gsAdminPath() . '/autoload.php')
			&& is_file(JPATH_PLUGINS . '/system/nrframework/autoload.php')
			&& in_array($this->db->getPrefix() . 'gsd', $this->db->getTableList(), true);
	}

	protected function gsNotInstalled(): ToolResult
	{
		return ToolResult::error(
			'Google Structured Data (com_gsd) is not installed on this site, or not completely, so there is nothing for this tool to work on. '
			. 'Google Structured Data comes from tassos.gr in a free and a Pro edition; install either one first.'
		);
	}

	protected function gsEnabled(): bool
	{
		return (int) ($this->gsExtensionRow('component', 'com_gsd')['enabled'] ?? 0) === 1;
	}

	protected function gsAdminPath(): string
	{
		return JPATH_ADMINISTRATOR . '/components/com_gsd';
	}

	/**
	 * Pro, free, or unknown. Google Structured Data reads the version.php of its system
	 * plugin; the component has the same file. When one of them cannot be read, or they
	 * say different things, nobody can tell what the site will do.
	 */
	protected function gsEdition(): string
	{
		$found = [];
		foreach ([$this->gsAdminPath() . '/version.php', JPATH_PLUGINS . '/system/gsd/version.php'] as $path) {
			if (preg_match('/\$NR_PRO\s*=\s*["\']?([^"\';]*)["\']?\s*;/', (string) @file_get_contents($path), $m) !== 1) {
				return 'unknown';
			}
			$found[] = in_array(trim($m[1]), ['', '0'], true) ? 'free' : 'Pro';
		}

		return $found[0] === $found[1] ? $found[0] : 'unknown';
	}

	protected function gsIsPro(): bool
	{
		return $this->gsOnce('edition', fn () => $this->gsEdition()) === 'Pro';
	}

	protected function gsExtensionRow(string $type, string $element, string $folder = ''): ?array
	{
		$db = $this->db;
		$q  = $db->getQuery(true)
			->select($db->quoteName(['extension_id', 'element', 'folder', 'enabled', 'manifest_cache', 'params', 'checked_out']))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . ' = ' . $db->quote($type))
			->where($db->quoteName('element') . ' = ' . $db->quote($element));
		if ($folder !== '') {
			$q->where($db->quoteName('folder') . ' = ' . $db->quote($folder));
		}

		return $db->setQuery($q)->loadAssoc() ?: null;
	}

	protected function gsRowVersion(?array $row): string
	{
		$m = json_decode((string) ($row['manifest_cache'] ?? ''), true);

		return is_array($m) && !empty($m['version']) ? (string) $m['version'] : 'unknown';
	}

	/** The version is kept in the system plugin; the component's own manifest does not carry it. */
	protected function gsVersion(): string
	{
		return $this->gsRowVersion($this->gsExtensionRow('plugin', 'gsd', 'system'));
	}

	// --------------------------------------------------------------------- boot

	protected function gsBoot(): void
	{
		if (self::$gsBooted) {
			return;
		}
		self::$gsBooted = true;

		require_once JPATH_PLUGINS . '/system/nrframework/autoload.php';
		require_once $this->gsAdminPath() . '/autoload.php';

		try {
			$lang = Factory::getApplication()->getLanguage();
			foreach ([
				['com_gsd', $this->gsAdminPath()],
				['plg_system_nrframework', JPATH_PLUGINS . '/system/nrframework'],
				['plg_system_gsd', JPATH_PLUGINS . '/system/gsd'],
			] as [$name, $own]) {
				$lang->load($name, JPATH_ADMINISTRATOR) || $lang->load($name, $own);
			}
		} catch (\Throwable) {
			// Labels only.
		}
	}

	/** Vendor code may echo; an MCP answer must stay clean. */
	protected function gsQuiet(callable $fn): mixed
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

	/** com_gsd has no assets of its own per item: every permission is on the component. */
	protected function gsRequire(User $actor, ?string $action = null): void
	{
		if ($actor->guest || (int) $actor->id === 0) {
			throw new McpException(-32002, 'Google Structured Data tools need a signed-in Joomla account.');
		}
		foreach (array_unique(['core.manage', $action ?? 'core.manage']) as $need) {
			if (!$actor->authorise($need, 'com_gsd')) {
				$this->gsRefuse($need);
			}
		}
	}

	protected function gsRefuse(string $action): never
	{
		throw new McpException(-32002,
			'Refused: the Joomla account this AI app acts for does not have the "' . (self::$gsActionLabels[$action] ?? $action)
			. '" permission (' . $action . ') on Google Structured Data (com_gsd). MCP4J never lets the AI do more than that account could do in the '
			. 'Joomla administrator. A Super User can grant it in Google Structured Data\'s Options, on the Permissions tab.'
		);
	}

	/** Switching an integration on or off, or its settings, is editing a plugin. */
	protected function gsRequirePlugins(User $actor, string $action): void
	{
		if (!$actor->authorise('core.manage', 'com_plugins') || !$actor->authorise($action, 'com_plugins')) {
			throw new McpException(-32002,
				'Refused: integrations are Joomla plugins, and the account this AI app acts for does not have the "'
				. (self::$gsActionLabels[$action] ?? $action) . '" permission (' . $action . ') on Plugins (com_plugins).'
			);
		}
	}

	protected function gsIsSuperUser(User $actor): bool
	{
		return (bool) $actor->authorise('core.admin');
	}

	protected function gsRequireSuperUser(User $actor, string $why): void
	{
		if (!$this->gsIsSuperUser($actor)) {
			throw new McpException(-32002, $this->gsNothing() . $why . ' That needs a Super User account.');
		}
	}

	// ----------------------------------------------------------------- settings

	/** Everything on the Configuration screen, or null when it was never saved. */
	protected function gsConfig(): ?array
	{
		$db   = $this->db;
		$json = $db->setQuery(
			$db->getQuery(true)->select($db->quoteName('params'))->from($db->quoteName('#__gsd_config'))
				->where($db->quoteName('name') . ' = ' . $db->quote('config'))
		)->loadResult();
		if ($json === null) {
			return null;
		}
		$params = json_decode((string) $json, true);

		return is_array($params) ? $params : [];
	}

	/** Stores the settings through Google Structured Data's own model and reads them back. */
	protected function gsSaveConfig(array $params): void
	{
		unset($params['name']);
		$json = (string) json_encode($params);
		if ($json === '' || strlen($json) > 65535) {
			$this->gsBad('The settings together are larger than the 64 KB Google Structured Data can store.');
		}
		$model = $this->gsModel('config');
		$model->setState('config.id', 'config');
		if ($this->gsQuiet(static fn () => $model->save(['name' => 'config', 'params' => $json])) !== true) {
			throw new McpException(-32603, 'The settings were not saved. ' . $this->gsModelError($model));
		}
		if ($this->gsConfig() != json_decode($json, true)) {
			throw new McpException(-32603, 'The settings were saved, but another extension on this site changed them on the way. Read them back with get_gsd_settings.');
		}
		\GSD\Helper::$params = null;
		$this->gsCleanCache('_system', 'com_gsd', 'page');
	}

	protected function gsModel(string $name): AdminModel
	{
		$class = 'GSDModel' . ucfirst($name);
		if (!class_exists($class)) {
			require_once $this->gsAdminPath() . "/models/$name.php";
		}
		Table::addIncludePath($this->gsAdminPath() . '/tables');

		return new $class(['ignore_request' => true, 'table_path' => $this->gsAdminPath() . '/tables', 'dbo' => $this->db]);
	}

	protected function gsModelError(object $model): string
	{
		$message = method_exists($model, 'getError') ? trim(strip_tags((string) $model->getError())) : '';

		return $message !== '' ? 'Joomla said: ' . $this->gsShow($message) : 'Google Structured Data or another extension on this site refused it without a reason.';
	}

	/** Joomla's plugin screen does not save over someone who has the plugin open; neither do these tools. */
	protected function gsRequireFree(array $row, User $actor): void
	{
		if ((int) ($row['checked_out'] ?? 0) !== 0 && (int) $row['checked_out'] !== (int) $actor->id) {
			$this->gsBad("Another user has the integration {$row['element']} open in Joomla's plugin screen. Try again when they have closed it, or check it in (System, Maintenance, Global Check-in).");
		}
	}

	/** Changes a plugin's settings and state, the way Joomla's plugin screen stores them. */
	protected function gsSavePlugin(string $element, ?array $params, ?bool $enabled): void
	{
		$row   = $this->gsExtensionRow('plugin', $element, 'gsd');
		$table = new \Joomla\CMS\Table\Extension($this->db);
		if ($row === null || !$table->load((int) $row['extension_id'])) {
			$this->gsBad("There is no integration named $element.");
		}
		$this->gsKept = [];
		if ($params !== null) {
			$table->params = (string) json_encode($params === [] ? new \stdClass() : $params);
		}
		if ($enabled !== null) {
			$table->enabled = $enabled ? 1 : 0;
		}
		PluginHelper::importPlugin('extension');
		$app = Factory::getApplication();
		if (in_array(false, (array) $this->gsQuiet(static fn () => $app->triggerEvent('onExtensionBeforeSave', ['com_plugins.plugin', $table, false])), true)) {
			throw new McpException(-32603, 'Nothing was saved. A plugin on this site stopped it.');
		}
		if (!$table->check() || !$table->store()) {
			throw new McpException(-32603, 'Nothing was saved. Joomla could not store the plugin.');
		}
		try {
			$this->gsQuiet(static fn () => $app->triggerEvent('onExtensionAfterSave', ['com_plugins.plugin', $table, false]));
		} catch (\Throwable) {
			// Saved; a listener failing afterwards does not undo that.
		}
		$this->gsCleanCache('com_plugins', '_system', 'page');
		$saved = $this->gsExtensionRow('plugin', $element, 'gsd');
		if (($enabled !== null && ((int) $saved['enabled'] === 1) !== $enabled) || ($params !== null && json_decode((string) $saved['params'], true) != $params)) {
			throw new McpException(-32603, 'The plugin was saved, but reading it back gives something else. Look at it in System, Manage, Plugins.');
		}
	}

	protected function gsCleanCache(string ...$groups): void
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
