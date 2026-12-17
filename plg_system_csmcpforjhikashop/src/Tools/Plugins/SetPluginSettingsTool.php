<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Plugins;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * Change one of HikaShop's Joomla plugins: settings its manifest declares, checked
 * against the field's type and choices, and its enabled state. Stored through
 * Joomla's own extension table, as the plugin screen does.
 */
final class SetPluginSettingsTool extends AbstractTool
{
	use HikashopBootTrait;
	use PluginsTrait;

	public function getName(): string { return 'set_hikashop_plugin_settings'; }

	public function getDescription(): string
	{
		return 'Change settings of one of HikaShop\'s Joomla plugins (get_hikashop_plugin_settings lists them) and / or switch it on or off. '
			. 'Only the settings given change; each must be one the plugin declares, a choice must be one of its options, and a masked "••••" '
			. 'value is refused. Repeatable settings (e.g. the UCP plugin\'s api_keys) take the whole list of rows. Examples: turn HikaShop\'s '
			. 'admin MCP server off ({"element": "hikashopmassaction", "folder": "system", "settings": {"mcp_enable": "0"}}), set its API key, '
			. 'turn on the UCP plugin\'s MCP endpoint. Needs core.admin on HikaShop plus access to Joomla\'s Plugins screen and the right to '
			. 'edit plugins; settings that name a file, folder or address (feed paths, import URLs) need a Super User, and a feed file must '
			. 'be .xml, .json, .csv, .txt or .log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'extension_id' => ['type' => 'integer'],
				'folder'       => ['type' => 'string', 'description' => 'With element, instead of extension_id.'],
				'element'      => ['type' => 'string'],
				'settings'     => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Setting name => new value.'],
				'enabled'      => ['type' => 'boolean', 'description' => 'Switch the plugin on or off.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'plugins', 'manage', function () use ($arguments, $actor): array {
			$settings = $arguments['settings'] ?? [];
			$state    = \array_key_exists('enabled', $arguments);

			if ((!\is_array($settings) || $settings === []) && !$state) {
				return ['ok' => false, 'error' => 'Give settings and / or enabled. Nothing was saved.'];
			}

			$this->hkPluginEditGuard($actor, $state);

			$row    = $this->hkPluginRow($arguments);
			$fields = $this->hkPluginFields((string) $row['folder'], (string) $row['element']);
			$params = json_decode((string) $row['params'], true);
			$params = \is_array($params) ? $params : [];
			$before = $params;

			foreach ((array) $settings as $key => $val) {
				$key = (string) $key;

				if (!isset($fields[$key]) && !\array_key_exists($key, $params)) {
					return ['ok' => false, 'error' => '"' . $key . '" is not a setting of this plugin. Settings: ' . implode(', ', array_keys($fields)) . '. Nothing was saved.'];
				}

				if ($this->hkPluginIsPathSetting($key) && !$actor->authorise('core.admin')) {
					return ['ok' => false, 'error' => '"' . $key . '" names a file, folder or address the plugin reads, writes or fetches; only a Super User may change it. Nothing was saved.'];
				}

				// A feed or report file the plugin writes under the site root: a data file, never a script.
				if (preg_match('/(local_path|savepath)$/i', $key) && \is_string($val) && $val !== ''
					&& (!preg_match('/\.(xml|json|csv|txt|log)$/i', $val) || str_contains($val, '..'))) {
					return ['ok' => false, 'error' => $key . ' must name a .xml, .json, .csv, .txt or .log file, without "..". Nothing was saved.'];
				}

				try {
					$params[$key] = $this->clean($key, $val, $fields[$key] ?? ['type' => 'text']);
				} catch (\InvalidArgumentException $e) {
					return ['ok' => false, 'error' => $e->getMessage() . ' Nothing was saved.'];
				}
			}

			$table = new \Joomla\CMS\Table\Extension($this->db);

			if (!$table->load((int) $row['extension_id'])) {
				return ['ok' => false, 'error' => 'Joomla could not load the plugin. Nothing was saved.'];
			}

			$table->params = json_encode($params);

			if ($state) {
				$table->enabled = !empty($arguments['enabled']) ? 1 : 0;
			}

			// Joomla's own plugin save fires these (User Actions Log, other plugins' checks).
			\Joomla\CMS\Plugin\PluginHelper::importPlugin('extension');
			\Joomla\CMS\Plugin\PluginHelper::importPlugin('actionlog');
			$app = \Joomla\CMS\Factory::getApplication();

			if (\in_array(false, (array) $app->triggerEvent('onExtensionBeforeSave', ['com_plugins.plugin', $table, false]), true)) {
				return ['ok' => false, 'error' => 'A Joomla plugin refused the change (onExtensionBeforeSave). Nothing was saved.'];
			}

			if (!$table->check() || !$table->store()) {
				return ['ok' => false, 'error' => 'Joomla refused to save the plugin: ' . $table->getError() . '. Nothing was saved.'];
			}

			$app->triggerEvent('onExtensionAfterSave', ['com_plugins.plugin', $table, false]);

			try {
				\Joomla\CMS\Factory::getCache('com_plugins', '')->clean();
			} catch (\Throwable) {
				// The cache is a convenience; the change is stored.
			}

			$secret  = $this->hkPluginSecretFields($fields);
			$changed = [];

			foreach (array_keys((array) $settings) as $k) {
				$changed[$k] = [
					'before' => $this->hkMaskParams([$k => $before[$k] ?? null], false, $secret)[$k],
					'after'  => $this->hkMaskParams([$k => $params[$k]], false, $secret)[$k],
				];
			}

			return [
				'ok'           => true,
				'extension_id' => (int) $row['extension_id'],
				'folder'       => $row['folder'],
				'element'      => $row['element'],
				'enabled'      => (int) $table->enabled,
				'changed'      => $changed,
			];
		});
	}

	/** One value checked against its manifest field; text as HikaShop's plugin forms clean it (strip_tags). */
	private function clean(string $key, mixed $val, array $field): mixed
	{
		$type    = (string) ($field['type'] ?? 'text');
		$options = isset($field['options']) ? array_map(static fn ($o) => (string) $o['value'], $field['options']) : null;

		$scalar = function (mixed $v) use ($key): string {
			if (\is_array($v) || \is_object($v)) {
				throw new \InvalidArgumentException($key . ' takes a single value.');
			}

			if ($this->hkIsMasked($v)) {
				throw new \InvalidArgumentException($key . ' is a masked value ("••••"); send the real value or leave it out.');
			}

			return \is_bool($v) ? ($v ? '1' : '0') : strip_tags((string) $v);
		};

		switch ($type) {
			case 'plugintrigger':
				throw new \InvalidArgumentException($key . ' is a button, not a setting.');

			case 'subform':
				if (!\is_array($val)) {
					throw new \InvalidArgumentException($key . ' takes a list of rows.');
				}

				$cols = $field['columns'] ?? [];
				$rows = [];

				foreach (array_values($val) as $i => $r) {
					if (!\is_array($r) && !\is_object($r)) {
						throw new \InvalidArgumentException($key . '[' . $i . '] must be an object.');
					}

					$clean = [];

					foreach ((array) $r as $c => $v) {
						if ($cols !== [] && !\in_array((string) $c, $cols, true)) {
							throw new \InvalidArgumentException($key . '[' . $i . ']: "' . $c . '" is not a column (' . implode(', ', $cols) . ').');
						}

						$clean[(string) $c] = $scalar($v);
					}

					$rows[$key . $i] = $clean;
				}

				return $rows;

			case 'checkboxes':
				$list = array_map($scalar, \is_array($val) ? array_values($val) : [$val]);

				if ($options !== null && array_diff($list, $options) !== []) {
					throw new \InvalidArgumentException($key . ' takes some of: ' . implode(', ', $options) . '.');
				}

				return $list;

			case 'number':
			case 'integer':
				$v = $scalar($val);

				if ($v !== '' && !is_numeric($v)) {
					throw new \InvalidArgumentException($key . ' must be a number.');
				}

				return $v;

			default:
				if (\is_array($val) && ($field['options'] ?? null) === null && !\in_array($type, ['list', 'radio'], true)) {
					// Multi-value HikaShop fields (category / group pickers): a flat list of plain values.
					return array_map($scalar, array_values($val));
				}

				$v = $scalar($val);

				if ($options !== null && \in_array($type, ['list', 'radio'], true) && !\in_array($v, $options, true)) {
					throw new \InvalidArgumentException($key . ' must be one of: ' . implode(', ', $options) . '.');
				}

				return $v;
		}
	}
}
