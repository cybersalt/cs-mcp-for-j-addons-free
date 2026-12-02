<?php
/**
 * @package     MCP for JCE
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjce\Tools\Config;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceBootTrait;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceSettingsTrait;
use Joomla\CMS\User\User;

/**
 * Writes JCE's Mediabox screen, checked against the plugin's own form, the way
 * JCE's MediaboxModel saves it: into plg_system_jcemediabox's params.
 */
final class SetMediaboxConfigTool extends AbstractTool
{
	use JceBootTrait;
	use JceSettingsTrait;

	public function getName(): string { return 'set_jce_mediabox_config'; }

	public function getDescription(): string
	{
		return 'Change JCE MediaBox settings (JCE\'s Mediabox screen), name => value, e.g. {"theme": "light", '
			. '"overlay": "1"}. get_jce_mediabox_config lists every setting and what it accepts; each value is '
			. 'checked against the plugin\'s own form and nothing is saved if any fails. dry_run=true shows the '
			. 'change report without saving. Needs JCE\'s Access Component and Mediabox permissions.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'settings' => ['type' => 'object', 'description' => 'Setting name => value.'],
				'dry_run'  => ['type' => 'boolean', 'description' => 'true to check and report without saving. Default false.'],
			],
			'required' => ['settings'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->jceRequireRights($actor, ['core.manage', 'jce.mediabox']);

		if ($this->jceAdminBase() === null) {
			return $this->jceNotInstalledError();
		}

		$fields = $this->jceMediaboxFields();
		$row    = $this->jceExtensionRow('plugin', 'jcemediabox', 'system');

		if ($fields === null || $row === null) {
			return $this->refusal('JCE MediaBox (plg_system_jcemediabox) is not installed on this site. Nothing was saved.');
		}

		$settings = $arguments['settings'] ?? null;

		if (!\is_array($settings) || $settings === [] || array_is_list($settings)) {
			return $this->refusal('Nothing was saved. "settings" must be an object of setting name => value.');
		}

		$params  = $row['params'];
		$changes = [];

		foreach ($settings as $name => $value) {
			$name = (string) $name;

			if (!isset($fields[$name])) {
				return $this->refusal('Nothing was saved. JCE MediaBox has no setting "' . $name . '". Settings: '
					. implode(', ', array_keys($fields)) . '.');
			}

			$checked = $this->jceValidateSetting($name, $value, $fields[$name]);

			if (!$checked['ok']) {
				return $this->refusal('Nothing was saved. ' . $checked['error']);
			}

			$was = \array_key_exists($name, $row['params']) ? $row['params'][$name] : null;

			$params[$name] = $checked['value'];
			$changes[]     = [
				'setting' => $name,
				'label'   => $fields[$name]['label'],
				'was'     => $was ?? $fields[$name]['default'],
				'was_default' => $was === null,
				'now'     => $checked['value'],
			];
		}

		$response = ['ok' => true, 'changes' => $changes];

		if (!$row['enabled']) {
			$response['note'] = 'The plugin is disabled, so these settings do nothing until it is enabled.';
		}

		if ((bool) ($arguments['dry_run'] ?? false)) {
			$response['dry_run'] = true;
			$response['written'] = false;

			return ToolResult::json($response);
		}

		$this->jceSaveExtensionParams($row['id'], $params);

		$reread = $this->jceExtensionRow('plugin', 'jcemediabox', 'system');

		$response['written']       = true;
		$response['cache_cleared'] = $this->jceCleanSettingsCache();
		$response['verified']      = $reread !== null && json_encode($reread['params']) === json_encode($params);

		return ToolResult::json($response);
	}

	private function refusal(string $message): ToolResult
	{
		return ToolResult::json(['ok' => false, 'error' => $message], true);
	}
}
