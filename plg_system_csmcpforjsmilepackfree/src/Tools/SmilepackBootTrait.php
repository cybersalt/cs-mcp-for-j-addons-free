<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;

/**
 * Talking to Smile Pack (com_smilepack, Tassos Marinos) from inside an MCP tool.
 * Read this before adding a tool.
 *
 * - Smile Pack is five site modules: gallery, accordion, map, PayPal button, video.
 *   Everything about one is in the "params" of its row in #__modules; the images of
 *   a gallery are files the vendor's plugin (system/smilepack) puts in place when the
 *   module is saved. So a module is always saved with Joomla's own module model.
 * - Which edition is installed is in version.php. The free edition ignores settings
 *   only Pro has, so the tools refuse them there.
 * - Tassos' framework plugin (system/nrframework) holds the widgets, the display
 *   conditions and the smart tags.
 * - Two permission sets: the modules belong to com_modules (and to the module's own
 *   asset), the Options and the dashboard to com_smilepack.
 */
trait SmilepackBootTrait
{
	protected static bool $spBooted = false;

	protected static array $spActionLabels = [
		'core.manage'     => 'Access Administration Interface',
		'core.admin'      => 'Configure ACL & Options',
		'core.options'    => 'Configure Options Only',
		'core.create'     => 'Create',
		'core.edit'       => 'Edit',
		'core.edit.state' => 'Edit State',
		'core.delete'     => 'Delete',
	];

	// ------------------------------------------------------------------ install

	protected function spInstalled(): bool
	{
		return $this->spExtensionRow('component', 'com_smilepack') !== null
			&& is_file($this->spAdminPath() . '/version.php')
			&& is_file($this->spAdminPath() . '/autoload.php')
			&& is_file(JPATH_PLUGINS . '/system/nrframework/autoload.php');
	}

	protected function spNotInstalled(): ToolResult
	{
		return ToolResult::error(
			'Smile Pack (com_smilepack) is not installed on this site, or not completely, so there is nothing for this tool to work on. '
			. 'Smile Pack comes from tassos.gr in a free and a Pro edition; install either one first.'
		);
	}

	protected function spEnabled(): bool
	{
		return (int) ($this->spExtensionRow('component', 'com_smilepack')['enabled'] ?? 0) === 1;
	}

	protected function spAdminPath(): string
	{
		return JPATH_ADMINISTRATOR . '/components/com_smilepack';
	}

	/** Pro, free, or unknown when Smile Pack's version.php cannot be read. */
	protected function spEdition(): string
	{
		$file = (string) @file_get_contents($this->spAdminPath() . '/version.php');
		if (preg_match('/\$NR_PRO\s*=\s*["\']?([^"\';]*)["\']?\s*;/', $file, $m) !== 1) {
			return 'unknown';
		}

		return in_array(trim($m[1]), ['', '0'], true) ? 'free' : 'Pro';
	}

	protected function spIsPro(): bool
	{
		return $this->spEdition() === 'Pro';
	}

	protected function spExtensionRow(string $type, string $element, string $folder = ''): ?array
	{
		$db = $this->db;
		$q  = $db->getQuery(true)
			->select($db->quoteName(['extension_id', 'element', 'folder', 'enabled', 'manifest_cache', 'params']))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . ' = ' . $db->quote($type))
			->where($db->quoteName('element') . ' = ' . $db->quote($element));
		if ($folder !== '') {
			$q->where($db->quoteName('folder') . ' = ' . $db->quote($folder));
		}

		return $db->setQuery($q)->loadAssoc() ?: null;
	}

	protected function spRowVersion(?array $row): string
	{
		$m = json_decode((string) ($row['manifest_cache'] ?? ''), true);

		return is_array($m) && !empty($m['version']) ? (string) $m['version'] : 'unknown';
	}

	// --------------------------------------------------------------------- boot

	protected function spBoot(): void
	{
		if (self::$spBooted) {
			return;
		}
		self::$spBooted = true;

		require_once JPATH_PLUGINS . '/system/nrframework/autoload.php';
		require_once $this->spAdminPath() . '/autoload.php';

		try {
			$lang = Factory::getApplication()->getLanguage();
			foreach ([
				['com_smilepack', $this->spAdminPath()],
				['plg_system_nrframework', JPATH_PLUGINS . '/system/nrframework'],
				['plg_system_smilepack', JPATH_PLUGINS . '/system/smilepack'],
			] as [$name, $own]) {
				$lang->load($name, JPATH_ADMINISTRATOR) || $lang->load($name, $own);
			}
		} catch (\Throwable) {
			// Labels only.
		}
	}

	/** Vendor code may echo; an MCP answer must stay clean. */
	protected function spQuiet(callable $fn): mixed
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

	/** A permission on a component, or on one of its items, with core.manage on the component first. */
	protected function spRequire(User $actor, string $component, ?string $action = null, string $asset = ''): void
	{
		if ($actor->guest || (int) $actor->id === 0) {
			throw new McpException(-32002, 'Smile Pack tools need a signed-in Joomla account.');
		}
		if (!$actor->authorise('core.manage', $component)) {
			$this->spRefuse('core.manage', $component);
		}
		if ($action !== null && !$actor->authorise($action, $asset === '' ? $component : $asset)) {
			$this->spRefuse($action, $component, $asset);
		}
	}

	protected function spRefuse(string $action, string $component, string $asset = ''): never
	{
		$on = ['com_modules' => 'Modules', 'com_smilepack' => 'Smile Pack'][$component] ?? $component;
		throw new McpException(-32002,
			$this->spNothing() . 'Refused: the Joomla account this AI app acts for does not have the "' . (self::$spActionLabels[$action] ?? $action)
			. '" permission (' . $action . ') on ' . ($asset === '' ? "$on ($component)" : 'module ' . substr((string) strrchr($asset, '.'), 1) . " ($asset)")
			. '. MCP4J never lets the AI do more than that account could do in the Joomla administrator. A Super User can grant it in the Options of '
			. $on . ', on the Permissions tab' . ($asset === '' ? '.' : ', or in the module itself.')
		);
	}

	/** The Options screen: as Joomla's own configuration screen decides it. */
	protected function spRequireOptions(User $actor): void
	{
		if (!$actor->authorise('core.admin', 'com_smilepack') && !$actor->authorise('core.options', 'com_smilepack')) {
			// Smile Pack's own Permissions tab offers only this one of the two.
			$this->spRefuse('core.admin', 'com_smilepack');
		}
	}

	protected function spIsSuperUser(User $actor): bool
	{
		return (bool) $actor->authorise('core.admin');
	}

	protected function spRequireSuperUser(User $actor, string $why): void
	{
		if (!$this->spIsSuperUser($actor)) {
			throw new McpException(-32002, $this->spNothing() . $why . ' That needs a Super User account.');
		}
	}

	// ------------------------------------------------------------------ options

	protected function spOptions(): array
	{
		return (array) json_decode((string) ($this->spExtensionRow('component', 'com_smilepack')['params'] ?? ''), true);
	}

	/** Saves the component options as Joomla's configuration screen does. Returns what went wrong, or ''. */
	protected function spSaveOptions(object $params): string
	{
		$row   = $this->spExtensionRow('component', 'com_smilepack');
		$table = new \Joomla\CMS\Table\Extension($this->db);
		if ($row === null || !$table->load((int) $row['extension_id'])) {
			return 'Joomla could not load the Smile Pack component record.';
		}
		$table->params = (string) json_encode($params);

		PluginHelper::importPlugin('extension');
		$app = Factory::getApplication();
		if (in_array(false, (array) $this->spQuiet(static fn () => $app->triggerEvent('onExtensionBeforeSave', ['com_config.component', $table, false])), true)) {
			return 'A plugin on this site stopped the save.';
		}
		if (!$table->check() || !$table->store()) {
			return 'Joomla could not store the Smile Pack options.';
		}
		try {
			$this->spQuiet(static fn () => $app->triggerEvent('onExtensionAfterSave', ['com_config.component', $table, false]));
		} catch (\Throwable) {
			// Saved; a listener failing afterwards does not undo that.
		}
		$this->spCleanCache('_system', 'com_smilepack');

		return '';
	}

	protected function spCleanCache(string ...$groups): void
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
