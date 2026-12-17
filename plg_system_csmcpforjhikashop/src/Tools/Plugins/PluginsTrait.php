<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Plugins;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;

/**
 * HikaShop's own Joomla plugins (the ones its package installs: the "hikashop",
 * "hikashoppayment" and "hikashopshipping" groups, system / search / finder /
 * console… plugins named hikashop*, plus custom_price and shoppasswords). Their
 * settings are Joomla plugin parameters (#__extensions.params, JSON) described
 * by the plugin's XML manifest; HikaShop links to them from System → Plugins.
 *
 * These hold HikaShop 6.8's AI switches: the Mass action plugin's admin MCP
 * server (mcp_enable / mcp_slug / api_key), the UCP plugin (API keys, its own MCP
 * endpoint, Google Pay, trusted platforms), the user plugin that loads WebMCP on
 * shop pages, and on Business the Google / OpenAI product feed.
 */
trait PluginsTrait
{
	private static array $hkExtraPlugins = [['system', 'custom_price'], ['authentication', 'shoppasswords']];

	/** SQL condition for HikaShop's own plugins in #__extensions. */
	protected function hkPluginWhere(): string
	{
		$db    = $this->db;
		$extra = array_map(static fn ($p) => '(folder = ' . $db->quote($p[0]) . ' AND element = ' . $db->quote($p[1]) . ')', self::$hkExtraPlugins);

		// Not MCP for HikaShop's own plugins (csmcpforjhikashop…): they are ours, not HikaShop's.
		return "type = 'plugin' AND element NOT LIKE 'csmcpforj%' AND (folder IN ('hikashop', 'hikashoppayment', 'hikashopshipping') OR element LIKE '%hikashop%' OR "
			. implode(' OR ', $extra) . ')';
	}

	/** One HikaShop plugin row from extension_id, or folder + element. */
	protected function hkPluginRow(array $a): array
	{
		$db = $this->db;

		if (!empty($a['extension_id'])) {
			$where = 'extension_id = ' . (int) $a['extension_id'];
		} elseif (!empty($a['folder']) && !empty($a['element'])) {
			$where = 'folder = ' . $db->quote((string) $a['folder']) . ' AND element = ' . $db->quote((string) $a['element']);
		} else {
			throw new \InvalidArgumentException('Give extension_id, or folder + element (list_hikashop_plugins).');
		}

		$row = $db->setQuery('SELECT extension_id, name, folder, element, enabled, params, manifest_cache FROM #__extensions WHERE ' . $where . ' AND ' . $this->hkPluginWhere())->loadAssoc();

		if (!$row) {
			throw new \InvalidArgumentException('That is not one of HikaShop\'s plugins (see list_hikashop_plugins).');
		}

		return $row;
	}

	/**
	 * The settings a plugin's manifest declares: name => [type, label, default, options].
	 * HikaShop's plugins use both <config><fields><field> and the legacy <params><param>.
	 */
	protected function hkPluginFields(string $folder, string $element): array
	{
		if (!preg_match('/^[a-z0-9_\-]+$/i', $folder . $element)) {
			return [];
		}

		$file = JPATH_PLUGINS . '/' . $folder . '/' . $element . '/' . $element . '.xml';

		if (!is_file($file)) {
			return [];
		}

		$prev = libxml_use_internal_errors(true);
		$xml  = simplexml_load_file($file);
		libxml_use_internal_errors($prev);

		if ($xml === false) {
			return [];
		}

		$out = [];

		foreach (array_merge($xml->xpath('//config//fields[@name="params"]//field') ?: [], $xml->xpath('//params//param') ?: []) as $f) {
			$name = (string) $f['name'];
			$type = strtolower((string) $f['type']);

			// Sub-form children are described by their parent; spacers / notes hold no value.
			if ($name === '' || isset($out[$name]) || \in_array($type, ['spacer', 'note'], true) || \count($f->xpath('ancestor::field[@type="subform"]')) > 0) {
				continue;
			}

			$label   = (string) $f['label'];
			$options = [];

			foreach ($f->option as $o) {
				$options[] = ['value' => (string) $o['value'], 'label' => \Joomla\CMS\Language\Text::_(trim((string) $o))];
			}

			$sub = [];

			if ($type === 'subform') {
				foreach ($f->xpath('.//form//field') ?: [] as $s) {
					$sub[] = (string) $s['name'];
				}
			}

			$out[$name] = array_filter([
				'type'    => $type ?: 'text',
				'label'   => $label !== '' ? \Joomla\CMS\Language\Text::_($label) : null,
				'default' => isset($f['default']) ? (string) $f['default'] : null,
				'options' => $options ?: null,
				'columns' => $sub ?: null,
			], static fn ($v) => $v !== null);
		}

		return $out;
	}

	/** The plugin's language files, so labels read as words (inside hkRun()). */
	protected function hkPluginLanguage(string $folder, string $element): void
	{
		$lang = \Joomla\CMS\Factory::getApplication()->getLanguage();
		$ext  = 'plg_' . $folder . '_' . $element;
		$lang->load($ext, JPATH_ADMINISTRATOR) || $lang->load($ext, JPATH_PLUGINS . '/' . $folder . '/' . $element);
	}

	/** Setting names to mask: secret-looking names plus password-type fields. */
	protected function hkPluginSecretFields(array $fields): array
	{
		return array_keys(array_filter($fields, static fn ($f) => ($f['type'] ?? '') === 'password'));
	}

	/** May this account change Joomla plugin settings? HikaShop's core.admin plus Joomla's own right on plugins. */
	protected function hkPluginEditGuard(User $actor, bool $state): void
	{
		if (!$actor->authorise('core.admin', 'com_hikashop')) {
			throw new \RuntimeException('Refused: changing HikaShop\'s plugin settings needs "Configure ACL & Options" (core.admin) on HikaShop.');
		}

		if (!$actor->authorise('core.edit', 'com_plugins') || ($state && !$actor->authorise('core.edit.state', 'com_plugins'))) {
			throw new \RuntimeException('Refused: the account has no right to ' . ($state ? 'enable / disable' : 'edit') . ' plugins in Joomla (Plugins: Edit' . ($state ? ' / Edit State' : '') . ').');
		}
	}
}
