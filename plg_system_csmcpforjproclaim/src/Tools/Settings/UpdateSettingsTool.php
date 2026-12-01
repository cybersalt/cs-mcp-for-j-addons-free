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
use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\ProclaimAdminTrait;
use Joomla\CMS\Form\Form;
use Joomla\CMS\User\User;

/**
 * Changes named Administration settings the way the screen's Save does
 * (CwmadminController save → CwmadminModel::validate() + save()): the whole
 * form is submitted, starting from what the screen would load, with only the
 * named settings changed. Super User, like CwmadminController::execute().
 */
final class UpdateSettingsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;
	use SettingsTrait;

	public function getName(): string { return 'update_proclaim_settings'; }

	public function getDescription(): string
	{
		return 'Change Proclaim Administration settings. Pass settings as name => value with the names get_proclaim_settings '
			. 'returns; only those change, and null removes one (Proclaim then uses its default). Proclaim\'s form validates and filters every value; an unknown '
			. 'name is refused and nothing is saved. API keys can be set here (they are never shown back). Turning on '
			. 'drop_tables (drops Proclaim\'s tables when it is uninstalled) needs confirm: true. Super Users only, like '
			. 'Proclaim\'s Administration screen. Returns what changed. Logged in Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'settings' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'name => value, e.g. {"org_name": "Grace Church", "studylistlimit": 20}.'],
				'confirm'  => ['type' => 'boolean', 'description' => 'Required to turn drop_tables on.'],
			],
			'required'             => ['settings'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'Changing Proclaim\'s Administration settings');

		$patch = $arguments['settings'] ?? null;

		if (!\is_array($patch) || $patch === [] || array_is_list($patch)) {
			throw new McpException(-32602, 'settings must be an object of name => value with at least one setting. Nothing was saved.');
		}

		[, $fields, $before, $storedParams] = $this->settingsCurrent();

		// Accept "params.x" as well as "x".
		$named = [];

		foreach ($patch as $key => $value) {
			$named[str_starts_with((string) $key, 'params.') ? substr((string) $key, 7) : (string) $key] = $value;
		}

		if (($unknown = array_diff(array_keys($named), array_keys($fields))) !== []) {
			throw new McpException(-32602, 'Nothing was saved. Proclaim\'s Administration screen has no setting named ' . implode(', ', $unknown)
				. '. Call get_proclaim_settings for the names.');
		}

		if (\array_key_exists('drop_tables', $named) && (int) $named['drop_tables'] === 1 && ($arguments['confirm'] ?? false) !== true) {
			throw new \InvalidArgumentException('drop_tables = 1 makes uninstalling Proclaim delete all of its data. Nothing was saved. '
				. 'Call again with confirm: true if that is really wanted.');
		}

		/*
		 * The stored settings, then the patch. Only settings that are stored now
		 * are sent back: CwmadminModel::save() keeps a form setting only when it
		 * is submitted, and Joomla's form turns a submitted '' into the field's
		 * default, so sending every field (as the screen does) would write
		 * defaults for settings nobody named. null leaves a setting out, which
		 * removes it, so Proclaim falls back to its default.
		 */
		$data = ['id' => 1, 'params' => []];

		foreach ($fields as $name => [$field, $isColumn]) {
			// get_proclaim_settings shows secrets as "[set, hidden]"; sent back, that means "keep the stored value".
			if (\array_key_exists($name, $named) && $named[$name] !== '[set, hidden]') {
				$value = $named[$name];
			} else {
				$value = $before[$name] ?? null;
			}

			if ($isColumn) {
				$data[$name] = $value ?? (string) $field->getAttribute('default', '0');
			} elseif ($value !== null) {
				$data['params'][$name] = $value;
			}
		}

		// Stored params the form does not own ride along untouched (the model keeps them anyway).
		$data['params'] += array_diff_key($storedParams, $fields);

		$model = $this->settingsModel();
		$form  = $model->getForm($data, false);

		if (!$form instanceof Form) {
			throw new \RuntimeException('Proclaim\'s Administration form could not be loaded: ' . $this->pcModelErrors($model));
		}

		$valid = $model->validate($form, $data);

		if ($valid === false) {
			throw new McpException(-32602, 'Proclaim refused the settings: ' . $this->pcModelErrors($model) . ' Nothing was saved.');
		}

		$valid['id'] = 1;

		if (!$model->save($valid)) {
			throw new \RuntimeException('Proclaim did not save the settings: ' . ($this->pcModelErrors($model) ?: 'no reason given') . '.');
		}

		// Read back through a fresh model, the way the screen reloads.
		[, , $after] = $this->settingsCurrent();
		$changed     = [];
		$notApplied  = [];

		foreach ($named as $name => $value) {
			$field = $fields[$name][0];

			if ($this->same($before[$name] ?? null, $after[$name] ?? null)) {
				if (!$this->same($after[$name] ?? null, $value)) {
					$notApplied[] = $name;
				}

				continue;
			}

			$changed[$name] = [
				'from' => $this->settingShown($name, $field, $before[$name] ?? null),
				'to'   => $this->settingShown($name, $field, $after[$name] ?? null),
			];
		}

		if ($changed !== []) {
			$this->pcAdminLog('Administration settings: ' . implode(', ', array_keys($changed)), 'settings');
		}

		$out = ['ok' => true, 'changed' => $changed];

		if ($notApplied !== []) {
			$out['unchanged'] = $notApplied;
			$out['note']      = 'These kept their stored value after Proclaim\'s form filtered them (or already had it). '
				. 'Check the allowed values with get_proclaim_settings with_field_info.';
		}

		if ($queued = $this->pcTakeQueuedMessages()) {
			$out['messages'] = $queued;
		}

		return ToolResult::json($out);
	}

	private function same(mixed $a, mixed $b): bool
	{
		$norm = static fn (mixed $v): string => \is_array($v) ? json_encode(array_values(array_map('strval', $v))) : (string) ($v ?? '');

		return $norm($a) === $norm($b);
	}
}
