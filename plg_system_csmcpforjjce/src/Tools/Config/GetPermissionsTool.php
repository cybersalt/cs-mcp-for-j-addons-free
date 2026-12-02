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
use Joomla\CMS\Access\Access;
use Joomla\CMS\User\User;

/**
 * JCE's Permissions tab: every group against every action com_jce declares.
 */
final class GetPermissionsTool extends AbstractTool
{
	use JceBootTrait;
	use JceSettingsTrait;

	public function getName(): string { return 'get_jce_permissions'; }

	public function getDescription(): string
	{
		return 'Show JCE\'s Permissions tab: for every user group, each JCE permission (Configure ACL & '
			. 'Options, Access Component, Editor Global Configuration, Editor Profiles, File Browser, Mediabox) '
			. 'as set on JCE itself (allowed, denied or inherited) and what it works out to once Joomla\'s '
			. 'inheritance is applied. Use before set_jce_permission. Needs JCE\'s Access Component and '
			. 'Configure ACL & Options, as JCE\'s Permissions tab does. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'group_id' => ['type' => 'integer', 'description' => 'Only this user group. Omit for every group.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'read'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->jceRequireRights($actor, ['core.manage', 'core.admin']);

		if ($this->jceAdminBase() === null) {
			return $this->jceNotInstalledError();
		}

		$actions = $this->jceAclActions();
		$rules   = $this->jceAssetRules();
		$onlyId  = isset($arguments['group_id']) ? (int) $arguments['group_id'] : null;

		$query = $this->db->getQuery(true)
			->select($this->db->quoteName(['id', 'title', 'parent_id']))
			->from($this->db->quoteName('#__usergroups'))
			->order($this->db->quoteName('lft') . ' ASC');

		if ($onlyId !== null) {
			$query->where($this->db->quoteName('id') . ' = ' . $onlyId);
		}

		$groups = [];

		Access::clearStatics();

		foreach ($this->db->setQuery($query)->loadAssocList() ?: [] as $group) {
			$id     = (int) $group['id'];
			$rights = [];

			foreach ($actions as $action => $label) {
				$explicit = $rules[$action][$id] ?? null;

				$rights[$action] = [
					'set_on_jce' => $explicit === null ? 'inherited' : ((int) $explicit === 1 ? 'allowed' : 'denied'),
					'resolved'   => (bool) Access::checkGroup($id, $action, 'com_jce') ? 'allowed' : 'not allowed',
				];
			}

			$groups[] = ['group_id' => $id, 'title' => (string) $group['title'], 'parent_id' => (int) $group['parent_id'], 'permissions' => $rights];
		}

		if ($onlyId !== null && $groups === []) {
			return ToolResult::json(['ok' => false, 'error' => 'No user group with id ' . $onlyId . '.'], true);
		}

		return ToolResult::json([
			'ok'      => true,
			'actions' => $actions,
			'groups'  => $groups,
			'note'    => 'Super Users pass every check whatever is set here. "Inherited" means the group gets '
				. 'whatever its parent group, or Joomla\'s Global Configuration, says. Change one cell with '
				. 'set_jce_permission.',
		]);
	}
}
