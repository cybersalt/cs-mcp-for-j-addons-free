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
 * One cell of Administration → Permissions, saved the way
 * CwmpermissionsController::save() saves the grid: the section's whole rule
 * set goes through CwmpermissionsModel's form (filter="rules" drops
 * "inherit", validate="rules" checks the actions) and its save(), which asks
 * core.admin on Proclaim again and stores the section asset.
 */
final class SetPermissionTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;
	use PermissionsTrait;

	public function getName(): string { return 'set_proclaim_permission'; }

	public function getDescription(): string
	{
		return 'Set one Proclaim permission: for one user group, in one section (message, teacher, templatecode, ...), set one '
			. 'action (core.create, core.edit, core.edit.own, core.edit.state, core.delete) to allow, deny or inherit. Saved '
			. 'through Proclaim\'s Permissions screen model. Needs Configure ACL & Options (core.admin) on Proclaim. Returns '
			. 'the setting and the effective result before and after. Proclaim\'s Options → Permissions ("component") is '
			. 'Joomla\'s own screen: use MCP for J\'s set_component_permission for that. Logged in Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'section'  => ['type' => 'string', 'description' => 'Section, e.g. message, teacher, templatecode (get_proclaim_permissions lists them).'],
				'group_id' => ['type' => 'integer', 'description' => 'User group id.'],
				'action'   => ['type' => 'string', 'description' => 'e.g. core.create, core.edit, core.edit.own, core.edit.state, core.delete.'],
				'value'    => ['type' => 'string', 'enum' => ['allow', 'deny', 'inherit']],
			],
			'required'             => ['section', 'group_id', 'action', 'value'],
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
		$this->pcRequireAdmin($actor, 'Changing Proclaim\'s permissions');

		$section = $this->requireString($arguments, 'section');
		$groupId = $this->requirePositiveInt($arguments, 'group_id');
		$action  = $this->requireString($arguments, 'action');
		$value   = (string) ($arguments['value'] ?? '');

		if ($section === 'component') {
			throw new \InvalidArgumentException('"component" is Proclaim\'s Options → Permissions, which Joomla manages: use MCP for J\'s set_component_permission with component com_proclaim. Nothing was changed.');
		}

		// access.xml: template code create/edit is equivalent to Super User, so only a Super User may grant it.
		if ($section === 'templatecode' && !$actor->authorise('core.admin')) {
			throw new \RuntimeException('Permission denied: template code permissions put PHP on the site, so only a Super User may change them.');
		}

		if (!\in_array($section, $this->permSections(false), true)) {
			throw new \InvalidArgumentException('Unknown section "' . $section . '". Proclaim\'s sections: ' . implode(', ', $this->permSections(false)) . '.');
		}

		$actions = $this->permActions($section);

		if (!isset($actions[$action])) {
			throw new \InvalidArgumentException('The ' . $section . ' section has no action "' . $action . '". Its actions: ' . implode(', ', array_keys($actions)) . '.');
		}

		if (!\in_array($value, ['allow', 'deny', 'inherit'], true)) {
			throw new \InvalidArgumentException('value must be allow, deny or inherit.');
		}

		if (!$this->permGroupExists($groupId)) {
			throw new \InvalidArgumentException('No user group with id ' . $groupId . '.');
		}

		$stored        = $this->permStoredRules($section);
		$beforeSetting = $this->permSetting($stored, $action, $groupId);
		$beforeResult  = $this->permEffective($groupId, $action, $section);

		if ($beforeSetting === $value) {
			return ToolResult::json(['ok' => true, 'changed' => false, 'section' => $section, 'group_id' => $groupId, 'action' => $action,
				'setting' => $value, 'effective' => $beforeResult ? 'allowed' : 'denied']);
		}

		// The grid as the screen posts it: every stored cell, then this one ('' = inherit).
		$posted = [];

		foreach (array_keys($actions) as $name) {
			$posted[$name] = [];

			foreach ((array) ($stored[$name] ?? []) as $gid => $v) {
				$posted[$name][(string) $gid] = (string) (int) $v;
			}
		}

		$posted[$action][(string) $groupId] = match ($value) {
			'allow' => '1',
			'deny'  => '0',
			default => '',
		};

		// CwmpermissionsModel::getSection() reads the request.
		$this->app()->getInput()->set('section', $section);

		$model = $this->pcModel('Cwmpermissions');

		if ($model->getSection() !== $section) {
			throw new \RuntimeException('Proclaim\'s Permissions model did not select the ' . $section . ' section. Nothing was changed.');
		}

		$form = $model->getForm(['rules' => $posted], false);

		if (!$form instanceof Form) {
			throw new \RuntimeException('Proclaim\'s Permissions form could not be loaded. Nothing was changed.');
		}

		$data = $model->validate($form, ['rules' => $posted]);

		if ($data === false) {
			throw new McpException(-32602, 'Proclaim refused the permissions: ' . $this->pcModelErrors($model) . ' Nothing was changed.');
		}

		if (!$model->save($data)) {
			throw new \RuntimeException('Proclaim did not save the permissions: ' . ($this->pcModelErrors($model) ?: 'no reason given') . '.');
		}

		\Joomla\CMS\Access\Access::clearStatics();

		$afterSetting = $this->permSetting($this->permStoredRules($section), $action, $groupId);

		if ($afterSetting !== $value) {
			throw new \RuntimeException('Proclaim reported success but the setting is still ' . $afterSetting . '.');
		}

		$afterResult = $this->permEffective($groupId, $action, $section);

		$this->pcAdminLog('Permissions: ' . $section . ' ' . $action . ' = ' . $value . ' for group ' . $groupId, 'permissions',
			'index.php?option=com_proclaim&view=cwmpermissions&section=' . $section);

		return ToolResult::json([
			'ok'       => true,
			'changed'  => true,
			'section'  => $section,
			'group_id' => $groupId,
			'action'   => $action,
			'before'   => ['setting' => $beforeSetting, 'effective' => $beforeResult ? 'allowed' : 'denied'],
			'after'    => ['setting' => $afterSetting, 'effective' => $afterResult ? 'allowed' : 'denied'],
		]);
	}
}
