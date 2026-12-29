<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;

/**
 * Talking to Code Snippets (com_tassoscodesnippets, Tassos Marinos) from inside an
 * MCP tool. Read this before adding a tool.
 *
 * - Snippets are rows in #__tassos_codesnippets. "params" is JSON with what belongs to
 *   one type or one place, "publishing_rules" is JSON with the display conditions.
 * - Only state 1 runs. -3 is what Code Snippets sets itself after an error.
 * - The free and the Pro edition share that table. Which one is installed is in
 *   version.php. The free edition has no code for the places and conditions of Pro.
 * - Code Snippets needs Tassos' framework plugin (system/nrframework), which holds the
 *   display conditions, the smart tags and the part that runs PHP.
 * - No tool here ever runs stored code. In Joomla's API application, where MCP4J
 *   works, Code Snippets runs none either, so these tools go on working when a snippet
 *   has broken the site or the administrator.
 */
trait CodesnippetsBootTrait
{
	private static bool $csBooted = false;

	private static array $csActionLabels = [
		'core.manage'     => 'Access Administration Interface',
		'core.admin'      => 'Configure ACL & Options',
		'core.options'    => 'Configure Options Only',
		'core.create'     => 'Create',
		'core.edit'       => 'Edit',
		'core.edit.state' => 'Edit State',
		'core.delete'     => 'Delete',
	];

	// ------------------------------------------------------------------ install

	protected function csInstalled(): bool
	{
		return $this->csExtensionRow('component', 'com_tassoscodesnippets') !== null
			&& is_file($this->csAdminPath() . '/version.php')
			&& is_file(JPATH_PLUGINS . '/system/nrframework/autoload.php')
			&& in_array($this->db->getPrefix() . 'tassos_codesnippets', $this->db->getTableList(), true);
	}

	protected function csNotInstalled(): ToolResult
	{
		return ToolResult::error(
			'Code Snippets (com_tassoscodesnippets) is not installed on this site, or not completely, so there is nothing for this tool to work on. '
			. 'Code Snippets comes from tassos.gr in a free and a Pro edition; install either one first.'
		);
	}

	protected function csEnabled(): bool
	{
		return (int) ($this->csExtensionRow('component', 'com_tassoscodesnippets')['enabled'] ?? 0) === 1;
	}

	protected function csAdminPath(): string
	{
		return JPATH_ADMINISTRATOR . '/components/com_tassoscodesnippets';
	}

	/** Pro, free, or unknown when Code Snippets's version.php cannot be read. */
	protected function csEdition(): string
	{
		if (!isset($this->csMemo['edition'])) {
			$file  = (string) @file_get_contents($this->csAdminPath() . '/version.php');
			$known = preg_match('/\$NR_PRO\s*=\s*["\']?([^"\';]*)["\']?\s*;/', $file, $m) === 1;
			$this->csMemo['edition'] = !$known ? 'unknown' : (in_array(trim($m[1]), ['', '0'], true) ? 'free' : 'Pro');
		}

		return $this->csMemo['edition'];
	}

	protected function csIsPro(): bool
	{
		return $this->csEdition() === 'Pro';
	}

	protected function csExtensionRow(string $type, string $element, string $folder = ''): ?array
	{
		$key = "$type/$folder/$element";
		if (array_key_exists($key, $this->csMemo['extensions'] ?? [])) {
			return $this->csMemo['extensions'][$key];
		}
		$db = $this->db;
		$q  = $db->getQuery(true)
			->select($db->quoteName(['extension_id', 'element', 'folder', 'enabled', 'manifest_cache', 'params']))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . ' = ' . $db->quote($type))
			->where($db->quoteName('element') . ' = ' . $db->quote($element));
		if ($folder !== '') {
			$q->where($db->quoteName('folder') . ' = ' . $db->quote($folder));
		}

		return $this->csMemo['extensions'][$key] = $db->setQuery($q)->loadAssoc() ?: null;
	}

	protected function csRowVersion(?array $row): string
	{
		$m = json_decode((string) ($row['manifest_cache'] ?? ''), true);

		return is_array($m) && !empty($m['version']) ? (string) $m['version'] : 'unknown';
	}

	// --------------------------------------------------------------------- boot

	protected function csBoot(): void
	{
		if (self::$csBooted) {
			return;
		}
		self::$csBooted = true;

		require_once JPATH_PLUGINS . '/system/nrframework/autoload.php';

		try {
			$lang = Factory::getApplication()->getLanguage();
			foreach ([
				['com_tassoscodesnippets', $this->csAdminPath()],
				['plg_system_nrframework', JPATH_PLUGINS . '/system/nrframework'],
				['plg_system_tassoscodesnippets', JPATH_PLUGINS . '/system/tassoscodesnippets'],
			] as [$name, $own]) {
				$lang->load($name, JPATH_ADMINISTRATOR) || $lang->load($name, $own);
			}
		} catch (\Throwable) {
			// Labels only.
		}
	}

	/** Vendor code may echo; an MCP answer must stay clean. */
	protected function csQuiet(callable $fn): mixed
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

	/**
	 * Code Snippets checks its own screens on the component. A category can have
	 * permissions too, and so can one snippet (the Permissions tab of its form), so
	 * these tools ask all three: the component and the category must allow it, and the
	 * snippet must not forbid it.
	 */
	protected function csRequire(User $actor, ?string $action = null, ?array $row = null): void
	{
		if ($actor->guest || (int) $actor->id === 0) {
			throw new McpException(-32002, 'Code Snippets tools need a signed-in Joomla account.');
		}
		foreach (array_unique(['core.manage', $action ?? 'core.manage']) as $need) {
			if (!$actor->authorise($need, 'com_tassoscodesnippets')) {
				$this->csRefuse($need);
			}
		}
		if ($action !== null && $row !== null && !$this->csMay($actor, $action, $row)) {
			throw new McpException(-32002, $this->csNothing() . 'Refused: the permissions of its category or of the snippet itself do not give the account this AI app acts for "'
				. (self::$csActionLabels[$action] ?? $action) . '" (' . $action . ') on ' . $this->csName($row) . '.');
		}
	}

	protected function csMay(User $actor, string $action, array $row): bool
	{
		if ($this->csIsSuperUser($actor)) {
			return true;
		}
		if (!$actor->authorise($action, 'com_tassoscodesnippets')) {
			return false;
		}
		$catid = (int) ($row['catid'] ?? 0);
		if ($catid > 0 && !$actor->authorise($action, 'com_tassoscodesnippets.category.' . $catid)) {
			return false;
		}
		$asset = (int) ($row['asset_id'] ?? 0);

		return $asset === 0 || Access::getAssetRules($asset, false, false)->allow($action, Access::getGroupsByUser((int) $actor->id)) !== false;
	}

	protected function csRefuse(string $action): never
	{
		throw new McpException(-32002,
			$this->csNothing() . 'Refused: the Joomla account this AI app acts for does not have the "' . (self::$csActionLabels[$action] ?? $action)
			. '" permission (' . $action . ') on Code Snippets (com_tassoscodesnippets). MCP4J never lets the AI do more than that account could do in the '
			. 'Joomla administrator. A Super User can grant it in Options of Code Snippets, on the Permissions tab.'
		);
	}

	protected function csDeny(string $why): never
	{
		throw new McpException(-32002, $this->csNothing() . $why);
	}

	/** The Options screen: as Joomla's own configuration screen decides it. */
	protected function csRequireOptions(User $actor): void
	{
		if (!$actor->authorise('core.admin', 'com_tassoscodesnippets') && !$actor->authorise('core.options', 'com_tassoscodesnippets')) {
			$this->csRefuse('core.options');
		}
	}

	/** Values of the Options are shown only to accounts that may open them. */
	protected function csMayOptions(): bool
	{
		return $this->csActor !== null && ($this->csActor->authorise('core.admin', 'com_tassoscodesnippets') || $this->csActor->authorise('core.options', 'com_tassoscodesnippets'));
	}

	protected function csIsSuperUser(User $actor): bool
	{
		return (bool) $actor->authorise('core.admin');
	}

	protected function csRequireSuperUser(User $actor, string $why): void
	{
		if (!$this->csIsSuperUser($actor)) {
			throw new McpException(-32002, $this->csNothing() . $why . ' That needs a Super User account.');
		}
	}

	// ------------------------------------------------------------------ options

	protected function csOptions(): array
	{
		return (array) json_decode((string) ($this->csExtensionRow('component', 'com_tassoscodesnippets')['params'] ?? ''), true);
	}

	/** @return array{log_errors: bool, notify_admin: bool} as Code Snippets reads them */
	protected function csReadOptions(): array
	{
		$stored = $this->csOptions();
		$out    = [];
		foreach (['log_errors', 'notify_admin'] as $name) {
			$v          = $stored[$name] ?? '1';
			$out[$name] = is_scalar($v) && (bool) $v;
		}

		return $out;
	}

	/** Saves the component options as Joomla's configuration screen does. Returns what went wrong, or ''. */
	protected function csSaveOptions(array $params): string
	{
		$row   = $this->csExtensionRow('component', 'com_tassoscodesnippets');
		$table = new \Joomla\CMS\Table\Extension($this->db);
		if ($row === null || !$table->load((int) $row['extension_id'])) {
			return 'Joomla could not load the Code Snippets component record.';
		}
		$table->params = (string) json_encode($params);

		PluginHelper::importPlugin('extension');
		$app = Factory::getApplication();
		if (in_array(false, (array) $this->csQuiet(static fn () => $app->triggerEvent('onExtensionBeforeSave', ['com_config.component', $table, false])), true)) {
			return 'A plugin on this site stopped the save.';
		}
		if (!$table->check() || !$table->store()) {
			return 'Joomla could not store the Code Snippets options.';
		}
		unset($this->csMemo['extensions']);
		try {
			$this->csQuiet(static fn () => $app->triggerEvent('onExtensionAfterSave', ['com_config.component', $table, false]));
		} catch (\Throwable) {
			// Saved; a listener failing afterwards does not undo that.
		}
		$this->csCleanCache('_system', 'com_tassoscodesnippets');

		return '';
	}

	protected function csCleanCache(string ...$groups): void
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
