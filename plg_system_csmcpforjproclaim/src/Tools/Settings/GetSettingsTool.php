<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Settings;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\ProclaimAdminTrait;
use Joomla\CMS\User\User;

/** Proclaim's Administration settings, as its edit screen loads them. Super User, like CwmadminController. */
final class GetSettingsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;
	use SettingsTrait;

	public function getName(): string { return 'get_proclaim_settings'; }

	public function getDescription(): string
	{
		return 'Get Proclaim\'s Administration settings (Proclaim → Administration: Simple Mode, organisation name, meta, '
			. 'default images, download buttons, uploads path, AI provider, scripture providers, analytics, GDPR mode, '
			. 'security headers, debug...). API keys and secrets show as "[set, hidden]" or "". Pass with_field_info for '
			. 'each setting\'s label, type, default and allowed values. Super Users only, like Proclaim\'s own Administration '
			. 'screen. Change them with update_proclaim_settings.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'with_field_info' => ['type' => 'boolean', 'default' => false, 'description' => 'Add label, type, default and options per setting.'],
				'only'            => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Only these setting names.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'Proclaim\'s Administration settings');

		[$form, $fields, $values] = $this->settingsCurrent();

		$only = array_values(array_filter(array_map('strval', (array) ($arguments['only'] ?? []))));

		if (($unknown = array_diff($only, array_keys($fields))) !== []) {
			throw new \InvalidArgumentException('Unknown setting(s): ' . implode(', ', $unknown) . '. Call get_proclaim_settings without only for the names.');
		}

		$settings = [];
		$info     = [];

		foreach ($fields as $name => [$field]) {
			if ($only !== [] && !\in_array($name, $only, true)) {
				continue;
			}

			$settings[$name] = $this->settingShown($name, $field, $values[$name]);

			if (!empty($arguments['with_field_info'])) {
				$info[$name] = $this->settingInfo($form, $field) +($this->settingIsSecret($name, $field) ? ['secret' => true] : []);
			}
		}

		$out = ['settings' => $settings];

		if ($info !== []) {
			$out['field_info'] = $info;
		}

		if ($only === []) {
			// Stored params no form field owns: Proclaim's own state (wizard, health quiet marks, legacy player options).
			$internal = array_diff_key($this->pcAdminParams()->toArray(), $fields, array_flip(self::NOT_SETTINGS));
			$out['internal_state'] = $this->settingsInternal($internal);
			$out['note'] = 'internal_state is kept by Proclaim itself and cannot be changed with update_proclaim_settings.';
		}

		return ToolResult::json($out);
	}
}
