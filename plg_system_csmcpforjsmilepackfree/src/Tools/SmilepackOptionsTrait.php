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

/**
 * Smile Pack's Options as arguments: name => [option, kind, default, description, what
 * happens when it is removed, what else to say when it is replaced].
 * Kinds: bool, and key for what is only ever shown as set or not set.
 */
trait SmilepackOptionsTrait
{
	protected function spFreeOptions(): array
	{
		return [
			'google_maps_api_key'      => ['googlemap_key', 'key', '', 'API key for Google Maps.', 'Maps from Google Maps stop loading until a new one is set.'],
			'bing_maps_api_key'        => ['bingmap_key', 'key', '', 'API key for Bing Maps.', 'Maps from Bing Maps stop loading until a new one is set.'],
			'openstreetmap_api_key'    => ['openstreetmap_key', 'key', '', 'ArcGIS API key, for the satellite view of OpenStreetMap.', 'The satellite view of OpenStreetMap stops working until a new one is set.'],
			'paypal_client_id'         => ['live_paypal_client_id', 'key', '', 'Client ID of the PayPal app that gets the payments.', 'The PayPal buttons in live mode stop working until a new one is set.', 'Payments of every PayPal button go to the account of the new one.'],
			'paypal_sandbox_client_id' => ['sandbox_paypal_client_id', 'key', '', 'Client ID of the PayPal sandbox app, for buttons in test mode.', 'The PayPal buttons in test mode stop working until a new one is set.'],
		];
	}

	protected function spOptionsSchema(array $options): array
	{
		return array_map(static fn ($o) => ['type' => $o[1] === 'bool' ? 'boolean' : 'string', 'description' => $o[3] . ($o[1] === 'key' ? ' Empty text removes it.' : '')], $options);
	}

	protected function spReadOptions(array $options): array
	{
		$stored = $this->spOptions();
		$out    = [];
		foreach ($options as $name => [$key, $kind, $default]) {
			$v          = is_scalar($stored[$key] ?? '') ? (string) ($stored[$key] ?? '') : '';
			$out[$name] = $kind === 'key' ? ($v === '' ? 'not set' : 'set') : ($stored[$key] ?? null) === true || ($v === '' ? $default : $v) === '1';
		}

		return $out;
	}

	protected function spWriteOptions(array $arguments, array $options): ToolResult
	{
		$before = $this->spReadOptions($options);
		$old    = $this->spOptions();
		// As objects, and only the named ones are touched: the rest is stored again as it was.
		$params = json_decode((string) ($this->spExtensionRow('component', 'com_smilepack')['params'] ?? ''));
		$params = $params instanceof \stdClass ? $params : new \stdClass();
		$text   = static fn (string $key): string => is_scalar($old[$key] ?? '') ? (string) ($old[$key] ?? '') : '';
		$sent   = array_diff_key($arguments, ['confirm' => 1]);
		if ($sent === []) {
			$this->spBad('Say what to change: ' . implode(', ', array_keys($options)) . '.');
		}
		$ask  = [];
		$want = $before;
		$put  = [];
		foreach ($sent as $name => $v) {
			[$key, $kind] = $options[$name];
			if ($kind === 'bool') {
				$want[$name] = $this->spBool($v, $name);
				$put[$key]   = $want[$name] ? '1' : '0';
				continue;
			}
			$v = trim($this->spString($v, $name, 300));
			if (!preg_match($key === 'bingmap_key' ? '/^[A-Za-z0-9._~-]*$/D' : '/^[A-Za-z0-9._-]*$/D', $v)) {
				// Never repeats what was sent: it may be a real key with a typing mistake.
				$this->spBad("$name holds characters such a key does not have. Only letters, digits, dots, " . ($key === 'bingmap_key' ? '-, _ and ~' : '- and _') . ' can be in it.');
			}
			$had = $text($key);
			if ($v !== $had) {
				$ask[] = match (true) {
					$had !== '' && $v === ''          => "$name is removed. Smile Pack keeps no copy of it. " . $options[$name][4],
					$had !== ''                       => "The stored $name is replaced. Smile Pack keeps no copy of the old one. " . ($options[$name][5] ?? ''),
					$key === 'live_paypal_client_id' => "Payments of every PayPal button on this site go to the account of this $name.",
					default                           => '',
				};
			}
			$put[$key] = $v;
		}
		if (isset($arguments['confirm'])) {
			$this->spBool($arguments['confirm'], 'confirm');
		}
		if (($ask = array_filter(array_map('trim', [...$ask, $this->spOptionQuestion($before, $want)]))) !== []) {
			$this->spRequireConfirm($arguments, implode(' ', $ask));
		}
		foreach ($put as $key => $v) {
			$params->$key = $v;
		}
		if (($error = $this->spSaveOptions($params)) !== '') {
			throw new McpException(-32603, 'Nothing was saved. ' . $error);
		}
		$now   = $this->spOptions();
		$wrong = array_values(array_filter(array_keys($sent), static fn ($name) => (string) ($now[$options[$name][0]] ?? '') !== $put[$options[$name][0]]));
		$after = $this->spReadOptions($options);

		return ToolResult::json(array_filter([
			'ok'        => $wrong === [],
			'options'   => $after,
			'replaced'  => array_values(array_filter(array_keys($sent), static fn ($name) => $before[$name] === $after[$name] && $text($options[$name][0]) !== $put[$options[$name][0]])),
			'not_saved' => $wrong,
		], static fn ($v) => $v !== []));
	}

	/**
	 * What to ask before switches change, seen together; '' for nothing.
	 *
	 * @param array $before name => value now
	 * @param array $after  name => value after the call
	 */
	protected function spOptionQuestion(array $before, array $after): string
	{
		return '';
	}
}
