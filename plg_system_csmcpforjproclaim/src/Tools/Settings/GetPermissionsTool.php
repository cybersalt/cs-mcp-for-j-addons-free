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
use Joomla\CMS\User\User;

/**
 * Who may do what in Proclaim, per section, as Administration → Permissions
 * shows it. core.admin on Proclaim, like CwmpermissionsController::execute().
 */
final class GetPermissionsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use PermissionsTrait;

	public function getName(): string { return 'get_proclaim_permissions'; }

	public function getDescription(): string
	{
		return 'Show Proclaim\'s permissions. Without section: every section (messages, teachers, servers, template code, ...) '
			. 'with the rules set on it, by group. With section: every user group\'s setting (allow, deny, inherit) and the '
			. 'effective result for each action, inheritance included. "component" is Proclaim\'s Options → Permissions. '
			. 'Needs Configure ACL & Options (core.admin) on Proclaim. Change one with set_proclaim_permission.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'section'  => ['type' => 'string', 'description' => 'One section (e.g. message, templatecode, component). Leave out for the overview.'],
				'group_id' => ['type' => 'integer', 'description' => 'Only this user group (with section).'],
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
		$this->pcRequireAdmin($actor, 'Proclaim\'s permissions');

		$groups   = $this->permGroups();
		$sections = $this->permSections(true);
		$section  = trim((string) ($arguments['section'] ?? ''));

		if ($section === '') {
			$out = [];

			foreach ($sections as $name) {
				$stored = $this->permStoredRules($name);
				$set    = [];

				foreach ($stored as $action => $rules) {
					foreach ((array) $rules as $gid => $value) {
						$set[$action][] = ['group_id' => (int) $gid, 'group' => $groups[(int) $gid][0] ?? '?', 'setting' => (int) $value === 1 ? 'allow' : 'deny'];
					}
				}

				$out[] = ['section' => $name, 'actions' => array_keys($this->permActions($name)), 'rules_set_here' => $set ?: new \stdClass()];
			}

			return ToolResult::json(['sections' => $out, 'note' => 'Sections without rules inherit from "component" (Proclaim\'s Options → Permissions).']);
		}

		if (!\in_array($section, $sections, true)) {
			throw new \InvalidArgumentException('Unknown section "' . $section . '". Proclaim\'s sections: ' . implode(', ', $sections) . '.');
		}

		$only = (int) ($arguments['group_id'] ?? 0);

		if ($only > 0 && !isset($groups[$only])) {
			throw new \InvalidArgumentException('No user group with id ' . $only . '.');
		}

		$actions = $this->permActions($section);
		$stored  = $this->permStoredRules($section);
		$rows    = [];

		foreach ($groups as $gid => [$title, $parent]) {
			if ($only > 0 && $gid !== $only) {
				continue;
			}

			$cells = [];
			// A Super User group may do everything, whatever the rules say (Access::check()).
			$super = (bool) \Joomla\CMS\Access\Access::checkGroup($gid, 'core.admin');

			foreach (array_keys($actions) as $action) {
				$cells[$action] = [
					'setting'   => $this->permSetting($stored, $action, $gid),
					'effective' => $super || $this->permEffective($gid, $action, $section) ? 'allowed' : 'denied',
				];
			}

			$rows[] = ['group_id' => $gid, 'group' => $title, 'parent_id' => $parent, 'super_user' => $super, 'actions' => $cells];
		}

		return ToolResult::json([
			'section' => $section,
			'asset'   => $this->permAssetName($section),
			'actions' => $actions,
			'groups'  => $rows,
		]);
	}
}
