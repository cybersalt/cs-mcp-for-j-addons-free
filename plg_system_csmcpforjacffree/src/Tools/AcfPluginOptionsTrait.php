<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Options of the plugins, as arguments: name => [plugin, path of the option, kind,
 * default, description]. Keys and passwords are written, never read back.
 */
trait AcfPluginOptionsTrait
{
	/** What the PHP field forbids when nobody changed the list. */
	protected static string $acfForbidden = 'fopen, popen, unlink, rmdir, dl, escapeshellarg, escapeshellcmd, exec, passthru, proc_close, proc_open, shell_exec, symlink, system, pcntl_exec, eval, create_function';

	/** What both editions act on. */
	protected function acfFreeOptions(): array
	{
		return [
			'openstreetmap_key' => ['fields/acfmap', ['openstreetmap_key'], 'secret', '', 'ArcGIS key for OpenStreetMap maps (optional; more map types).'],
			'google_maps_key'   => ['fields/acfmap', ['googlemap_key'], 'secret', '', 'Google Maps API key for map fields with the provider GoogleMap.'],
			'bing_maps_key'     => ['fields/acfmap', ['bingmap_key'], 'secret', '', 'Bing Maps API key for map fields with the provider BingMap.'],
			'address_search_key' => ['system/nrframework', ['gmapkey'], 'secret', '', 'Google Maps API key of Tassos Framework.'],
			'openai_key'        => ['system/nrframework', ['openai_api_key'], 'secret', '', 'OpenAI API key for the AI features of Tassos Framework.'],
			'download_key'      => ['system/nrframework', ['key'], 'secret', '', 'Download key from tassos.gr, for updates of the Pro edition.'],
			'video_preview'     => ['fields/acfvideo', ['enable_previewer'], 'bool', '1', 'Show a preview of the video next to the field while editing.'],
			'tablet_width'      => ['system/nrframework', ['breakpoints', 'tablet'], 'pixels', '1024', 'Screens up to this many pixels wide use the tablet value of an option.'],
			'mobile_width'      => ['system/nrframework', ['breakpoints', 'mobile'], 'pixels', '575', 'Screens up to this many pixels wide use the mobile value of an option.'],
		];
	}

	protected function acfPluginOptionsSchema(array $options): array
	{
		return array_map(static fn ($o) => [
			'type'        => match ($o[2]) { 'bool' => 'boolean', 'pixels' => 'integer', 'functions' => 'array', default => 'string' },
			'description' => $o[4] . ($o[2] === 'secret' ? ' Never shown again after saving. "" removes it.' : ''),
		], $options);
	}

	protected function acfPluginParams(string $plugin): ?array
	{
		[$folder, $element] = explode('/', $plugin);
		$row = $this->acfExtensionRow('plugin', $element, $folder);

		return $row === null ? null : (array) json_decode((string) $row['params'], true);
	}

	protected function acfMapKey(string $provider): string
	{
		return (string) (($this->acfPluginParams('fields/acfmap') ?? [])[strtolower($provider) . '_key'] ?? '');
	}

	protected function acfReadPluginOptions(array $options): array
	{
		$out = [];
		foreach ($options as $name => [$plugin, $path, $kind, $default]) {
			$params = $this->acfPluginParams($plugin);
			if ($params === null) {
				$out[$name] = 'not installed';
				continue;
			}
			$v          = $this->acfGet($params, $path) ?? $default;
			$out[$name] = match ($kind) {
				'secret' => trim((string) $v) !== '' ? 'set' : 'not set',
				'bool'   => (string) $v === '1' || $v === true,
				'pixels' => (int) $v,
				'functions' => array_values(array_filter(array_map('trim', explode(',', (string) $v ?: self::$acfForbidden)))),
				default  => (string) $v,
			};
		}

		return $out;
	}

	/** Checks everything first, then saves plugin by plugin. */
	protected function acfWritePluginOptions(array $arguments, array $options): ToolResult
	{
		$sent = array_diff_key($arguments, ['confirm' => 1]);
		if ($sent === []) {
			$this->acfBad('Say what to change: ' . implode(', ', array_keys($options)) . '.');
		}
		$before = $this->acfReadPluginOptions($options);
		$new    = [];
		$old    = [];
		foreach ($sent as $name => $v) {
			[$plugin, $path, $kind] = $options[$name];
			if (!isset($new[$plugin])) {
				$old[$plugin] = $new[$plugin] = $this->acfPluginParams($plugin) ?? $this->acfBad("$name: the plugin $plugin is not installed on this site.");
			}
			$this->acfPut($new[$plugin], $path, match ($kind) {
				'secret' => $this->acfSecret($v, $name),
				'bool'   => $this->acfBool($v, $name) ? '1' : '0',
				'pixels' => (string) $this->acfInt($v, $name, 200, 4000),
				default  => $this->acfFunctionList($v, $name),
			});
		}
		$widths = $new['system/nrframework']['breakpoints'] ?? [];
		if ((isset($sent['tablet_width']) || isset($sent['mobile_width'])) && (int) ($widths['mobile'] ?? 575) >= (int) ($widths['tablet'] ?? 1024)) {
			$this->acfBad('mobile_width must be smaller than tablet_width.');
		}
		foreach (array_keys($sent) as $name) {
			[$plugin, $path, $kind] = $options[$name];
			$had = trim((string) $this->acfGet($old[$plugin], $path));
			$now = (string) $this->acfGet($new[$plugin], $path);
			if ($kind === 'secret' && $had !== '' && $had !== $now) {
				$this->acfAsk("$name is set now and would be " . ($now === '' ? 'removed' : 'replaced') . '. The old one cannot be brought back from here.');
			}
		}
		$this->acfBeforePluginOptions($arguments, $before, $new);
		$this->acfAskAll($arguments);
		$saved = [];
		foreach ($new as $plugin => $params) {
			if ($params === $old[$plugin]) {
				continue;
			}
			[$folder, $element] = explode('/', $plugin);
			if (($error = $this->acfSavePlugin($folder, $element, ['params' => $params])) !== '') {
				throw new McpException(-32603, ($saved === [] ? 'Nothing was saved. ' : 'Saved for ' . implode(', ', $saved) . ', but not for ' . $plugin . '. ') . $error);
			}
			$saved[] = $plugin;
		}
		$after = $this->acfReadPluginOptions($options);
		$wrong = [];
		foreach (array_keys($sent) as $name) {
			[$plugin, $path] = $options[$name];
			if ((string) $this->acfGet((array) $this->acfPluginParams($plugin), $path) !== (string) $this->acfGet($new[$plugin], $path)) {
				$wrong[] = $name;
			}
		}

		return ToolResult::json(array_filter([
			'ok'        => $wrong === [],
			'changed'   => $saved !== [],
			'now'       => array_intersect_key($after, $sent),
			'not_saved' => $wrong ?: null,
		], static fn ($x) => $x !== null));
	}

	/** For the Pro add-on: changes that need a yes first. */
	protected function acfBeforePluginOptions(array $arguments, array $before, array $new): void
	{
	}

	protected function acfSecret(mixed $v, string $label): string
	{
		$v = is_string($v) ? trim($v) : null;
		if ($v === null || !preg_match('/^[\w.:\/+=-]{0,300}$/D', $v)) {
			// Without the value itself: it may be a real key with a typing mistake.
			$this->acfBad("$label must be a key: letters, digits and . _ - : / + = only, without spaces.");
		}

		return $v;
	}

	protected function acfFunctionList(mixed $v, string $label): string
	{
		if (!is_array($v) || $v === [] || !array_is_list($v) || array_filter($v, static fn ($f) => !is_string($f) || !preg_match('/^\w{1,60}$/D', $f)) !== []) {
			$this->acfBad("$label must be a list of function names, such as [\"exec\", \"system\"].");
		}

		return implode(',', array_unique(array_map('strtolower', $v)));
	}

	/** Switching a field type or another plugin of this extension; needs Edit State on Plugins. */
	protected function acfRequirePluginState(User $actor): void
	{
		$this->acfRequirePlugins($actor, 'core.edit.state');
	}
}
