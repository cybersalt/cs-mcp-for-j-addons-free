<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;

/**
 * Talking to EngageBox (com_rstbox, Tassos Marinos) from inside an MCP tool.
 * Read this before adding a tool.
 *
 * - Popups are rows in #__rstbox: a few columns, and a JSON "params" column with
 *   everything else. Opens are rows in #__rstbox_logs.
 * - The free and the Pro edition share that schema. Which one is installed is in
 *   version.php. The free edition does not read settings only Pro has, so the
 *   tools refuse them there instead of storing something without effect.
 * - EngageBox needs Tassos' framework plugin (system/nrframework), which holds the
 *   display conditions, the smart tags and the template library.
 * - The component is com_rstbox, not com_engagebox.
 */
trait EngageboxBootTrait
{
	private static bool $ebBooted = false;

	private static array $ebActionLabels = [
		'core.manage'     => 'Access Administration Interface',
		'core.admin'      => 'Configure ACL & Options',
		'core.options'    => 'Configure Options Only',
		'core.create'     => 'Create',
		'core.edit'       => 'Edit',
		'core.edit.state' => 'Edit State',
		'core.delete'     => 'Delete',
	];

	// ------------------------------------------------------------------ install

	protected function ebInstalled(): bool
	{
		return $this->ebExtensionRow('component', 'com_rstbox') !== null
			&& is_file($this->ebAdminPath() . '/version.php')
			&& is_file(JPATH_PLUGINS . '/system/nrframework/autoload.php')
			&& in_array($this->db->getPrefix() . 'rstbox', $this->db->getTableList(), true);
	}

	protected function ebNotInstalled(): ToolResult
	{
		return ToolResult::error(
			'EngageBox (com_rstbox) is not installed on this site, or not completely, so there is nothing for this tool to work on. '
			. 'EngageBox comes from tassos.gr in a free and a Pro edition; install either one first.'
		);
	}

	protected function ebEnabled(): bool
	{
		return (int) ($this->ebExtensionRow('component', 'com_rstbox')['enabled'] ?? 0) === 1;
	}

	protected function ebAdminPath(): string
	{
		return JPATH_ADMINISTRATOR . '/components/com_rstbox';
	}

	/** Pro, free, or unknown when EngageBox's version.php cannot be read. */
	protected function ebEdition(): string
	{
		$file = (string) @file_get_contents($this->ebAdminPath() . '/version.php');
		if (preg_match('/\$NR_PRO\s*=\s*["\']?([^"\';]*)["\']?\s*;/', $file, $m) !== 1) {
			return 'unknown';
		}

		return in_array(trim($m[1]), ['', '0'], true) ? 'free' : 'Pro';
	}

	protected function ebIsPro(): bool
	{
		return $this->ebEdition() === 'Pro';
	}

	protected function ebExtensionRow(string $type, string $element, string $folder = ''): ?array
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

	protected function ebRowVersion(?array $row): string
	{
		$m = json_decode((string) ($row['manifest_cache'] ?? ''), true);

		return is_array($m) && !empty($m['version']) ? (string) $m['version'] : 'unknown';
	}

	// --------------------------------------------------------------------- boot

	protected function ebBoot(): void
	{
		if (self::$ebBooted) {
			return;
		}
		self::$ebBooted = true;

		require_once JPATH_PLUGINS . '/system/nrframework/autoload.php';
		require_once $this->ebAdminPath() . '/autoload.php';

		try {
			$lang = Factory::getApplication()->getLanguage();
			foreach ([
				['com_rstbox', $this->ebAdminPath()],
				['plg_system_nrframework', JPATH_PLUGINS . '/system/nrframework'],
				['plg_system_rstbox', JPATH_PLUGINS . '/system/rstbox'],
			] as [$name, $own]) {
				$lang->load($name, JPATH_ADMINISTRATOR) || $lang->load($name, $own);
			}
		} catch (\Throwable) {
			// Labels only.
		}
	}

	/** Vendor code may echo; an MCP answer must stay clean. */
	protected function ebQuiet(callable $fn): mixed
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

	/** com_rstbox has no assets of its own per popup: every permission is on the component. */
	protected function ebRequire(User $actor, ?string $action = null): void
	{
		if ($actor->guest || (int) $actor->id === 0) {
			throw new McpException(-32002, 'EngageBox tools need a signed-in Joomla account.');
		}
		foreach (array_unique(['core.manage', $action ?? 'core.manage']) as $need) {
			if (!$actor->authorise($need, 'com_rstbox')) {
				$this->ebRefuse($need);
			}
		}
	}

	protected function ebRefuse(string $action): never
	{
		throw new McpException(-32002,
			'Refused: the Joomla account this AI app acts for does not have the "' . (self::$ebActionLabels[$action] ?? $action)
			. '" permission (' . $action . ') on EngageBox (com_rstbox). MCP4J never lets the AI do more than that account could do in the '
			. 'Joomla administrator. A Super User can grant it in EngageBox\'s Options, on the Permissions tab.'
		);
	}

	/** The Options screen: as Joomla's own configuration screen decides it. */
	protected function ebRequireOptions(User $actor): void
	{
		if (!$actor->authorise('core.admin', 'com_rstbox') && !$actor->authorise('core.options', 'com_rstbox')) {
			$this->ebRefuse('core.options');
		}
	}

	protected function ebIsSuperUser(User $actor): bool
	{
		return (bool) $actor->authorise('core.admin');
	}

	protected function ebRequireSuperUser(User $actor, string $why): void
	{
		if (!$this->ebIsSuperUser($actor)) {
			throw new McpException(-32002, $this->ebNothing() . $why . ' That needs a Super User account.');
		}
	}

	// ------------------------------------------------------------------ options

	protected function ebOptions(): array
	{
		return (array) json_decode((string) ($this->ebExtensionRow('component', 'com_rstbox')['params'] ?? ''), true);
	}

	/** Saves the component options as Joomla's configuration screen does. Returns what went wrong, or ''. */
	protected function ebSaveOptions(array $params): string
	{
		$row   = $this->ebExtensionRow('component', 'com_rstbox');
		$table = new \Joomla\CMS\Table\Extension($this->db);
		if ($row === null || !$table->load((int) $row['extension_id'])) {
			return 'Joomla could not load the EngageBox component record.';
		}
		$table->params = (string) json_encode($params);

		PluginHelper::importPlugin('extension');
		$app = Factory::getApplication();
		if (in_array(false, (array) $this->ebQuiet(static fn () => $app->triggerEvent('onExtensionBeforeSave', ['com_config.component', $table, false])), true)) {
			return 'A plugin on this site stopped the save.';
		}
		if (!$table->check() || !$table->store()) {
			return 'Joomla could not store the EngageBox options.';
		}
		try {
			$this->ebQuiet(static fn () => $app->triggerEvent('onExtensionAfterSave', ['com_config.component', $table, false]));
		} catch (\Throwable) {
			// Saved; a listener failing afterwards does not undo that.
		}
		$this->ebCleanCache('_system', 'com_rstbox');

		return '';
	}

	protected function ebCleanCache(string ...$groups): void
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
