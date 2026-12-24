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

/**
 * EngageBox's Options as arguments: name => [option, kind, allowed, default, description].
 * The kinds are those of EngageboxFieldsTrait.
 */
trait EngageboxOptionsTrait
{
	/** What both editions act on: name => [option, kind, allowed, default, description, what switching it on sends out]. */
	protected function ebFreeOptions(): array
	{
		return [
			'statistics'           => ['stats', 'bool', null, '1', 'Count how often popups open (a popup can have its own setting).'],
			'keep_statistics_days' => ['statsdays', 'enum', ['15' => '15', '30' => '30', '60' => '60', '90' => '90', '180' => '180', '365' => '365'], '90', 'Older statistics are deleted by EngageBox by itself.'],
			'load_css'             => ['loadCSS', 'bool', null, '1', 'Load EngageBox\'s stylesheet on the site. Off only makes sense when the template brings its own.'],
			'show_when_offline'    => ['assign_offline', 'bool', null, '1', 'Show popups while the site is offline (a popup can have its own setting).'],
			'show_copyright'       => ['showcopyright', 'bool', null, '1', 'Show the vendor\'s copyright line in the administrator.'],
			'usage_tracking'       => ['usage_tracking', 'bool', null, '0', 'Send data about how the extension is used to its maker, Tassos.', 'EngageBox sends data about how it is used on this site to its maker, Tassos'],
			'debug'                => ['debug', 'bool', null, '0', 'Write what popups do to the browser console.'],
		];
	}

	protected function ebOptionsSchema(array $options): array
	{
		return $this->ebFieldsSchema(array_map(static fn ($o) => [$o[0], $o[1], $o[2], $o[4]], $options));
	}

	protected function ebReadOptions(array $options): array
	{
		$stored = $this->ebOptions();
		$out    = [];
		foreach ($options as $name => [$key, $kind, $allowed, $default]) {
			$v          = $stored[$key] ?? '';
			$out[$name] = $this->ebPlainOut($kind, $allowed, $v === '' && $kind !== 'html' ? $default : $v);
			// Array keys that look like numbers come back as numbers; the argument takes text.
			$out[$name] = $kind === 'enum' ? (string) $out[$name] : $out[$name];
		}

		return $out;
	}

	protected function ebWriteOptions(array $arguments, array $options): ToolResult
	{
		$before = $this->ebReadOptions($options);
		$params = $this->ebOptions();
		$sent   = array_diff_key($arguments, ['confirm' => 1]);
		if ($sent === []) {
			$this->ebBad('Say what to change: ' . implode(', ', array_keys($options)) . '.');
		}
		$ask = [];
		foreach ($sent as $name => $v) {
			if ($v === $before[$name]) {
				continue; // as it is, so what was read can be sent back
			}
			[$key, $kind, $allowed] = $options[$name];
			$params[$key]           = $this->ebStoredValue($kind, $allowed, $v, $name);
			if ($v === true && isset($options[$name][5])) {
				$ask[] = "With $name on, {$options[$name][5]}.";
			}
		}
		if (isset($arguments['confirm'])) {
			$this->ebBool($arguments['confirm'], 'confirm');
		}
		$days = (int) ($params['statsdays'] ?? 90);
		if (isset($sent['keep_statistics_days']) && $days < (int) $before['keep_statistics_days']) {
			$db    = $this->db;
			$limit = gmdate('Y-m-d H:i:s', time() - $days * 86400);
			$old   = (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__rstbox_logs'))
				->where($db->quoteName('date') . ' < :limit')->bind(':limit', $limit))->loadResult();
			$ask[] = "Keeping statistics for $days instead of {$before['keep_statistics_days']} days makes EngageBox delete everything older: $old records at this moment.";
		}
		$rows = $this->ebRows();
		if (($worse = $this->ebNewTrouble($rows, $rows, $params)) !== '') {
			$ask[] = $worse;
		}
		if ($ask !== []) {
			$this->ebRequireConfirm($arguments, implode(' ', $ask));
		}
		if (($error = $this->ebSaveOptions($params)) !== '') {
			throw new McpException(-32603, 'Nothing was saved. ' . $error);
		}
		$after = $this->ebReadOptions($options);
		$now   = $this->ebOptions();
		$wrong = array_keys(array_filter($sent, static fn ($v, $name) => (string) ($now[$options[$name][0]] ?? '') !== (string) ($params[$options[$name][0]] ?? ''), ARRAY_FILTER_USE_BOTH));

		return ToolResult::json(array_filter([
			'ok'        => $wrong === [],
			'changed'   => $this->ebChanged($before, $after) ?: new \stdClass(),
			'not_saved' => $wrong,
		], static fn ($v) => $v !== []));
	}
}
