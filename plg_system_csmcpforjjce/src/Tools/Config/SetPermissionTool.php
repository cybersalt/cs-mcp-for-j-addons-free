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
use Joomla\CMS\Access\Rules;
use Joomla\CMS\User\User;

/**
 * One cell on JCE's Permissions tab.
 *
 * Core MCP for J's set_component_permission can write the same cell, but only
 * for a Super User and without checking the action name. This one follows
 * Joomla's rule for a component's Permissions tab (core.admin on that
 * component) and only takes actions com_jce declares.
 */
final class SetPermissionTool extends AbstractTool
{
	use JceBootTrait;
	use JceSettingsTrait;

	private const VALUES = ['allowed' => 1, 'denied' => 0, 'inherited' => null];

	public function getName(): string { return 'set_jce_permission'; }

	public function getDescription(): string
	{
		return 'Set one cell on JCE\'s Permissions tab: one JCE permission for one user group, to allowed, '
			. 'denied or inherited. Permissions: core.admin (Configure ACL & Options), core.manage (Access '
			. 'Component), jce.config (Editor Global Configuration), jce.profiles (Editor Profiles), jce.browser '
			. '(File Browser), jce.mediabox (Mediabox). This decides what each group can do in JCE\'s own screens '
			. 'and through these tools; which editor a group gets is set on the profiles instead. Returns the '
			. 'cell before and after, and what the group now works out to. dry_run=true shows that without '
			. 'saving. Needs JCE\'s Access Component and Configure ACL & Options, as JCE\'s Permissions tab does. '
			. 'Use get_jce_permissions first.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'group_id' => ['type' => 'integer', 'description' => 'The user group id.'],
				'action'   => ['type' => 'string', 'enum' => ['core.admin', 'core.manage', 'jce.config', 'jce.profiles', 'jce.browser', 'jce.mediabox'], 'description' => 'The JCE permission.'],
				'value'    => ['type' => 'string', 'enum' => array_keys(self::VALUES), 'description' => '"inherited" clears the cell so the parent group decides.'],
				'dry_run'  => ['type' => 'boolean', 'description' => 'true to show the change without saving. Default false.'],
			],
			'required' => ['group_id', 'action', 'value'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->jceRequireRights($actor, ['core.manage', 'core.admin']);

		if ($this->jceAdminBase() === null) {
			return $this->jceNotInstalledError();
		}

		$groupId = $this->requirePositiveInt($arguments, 'group_id');
		$action  = $this->requireString($arguments, 'action');
		$value   = $this->requireString($arguments, 'value');
		$actions = $this->jceAclActions();

		if (!isset($actions[$action])) {
			return $this->refusal('Nothing was saved. JCE has no permission "' . $action . '". It has: ' . implode(', ', array_keys($actions)) . '.');
		}

		if (!\array_key_exists($value, self::VALUES)) {
			return $this->refusal('Nothing was saved. value must be allowed, denied or inherited.');
		}

		$group = $this->jceDescribeGroups([$groupId])[0];

		if (!$group['exists']) {
			return $this->refusal('Nothing was saved. No user group with id ' . $groupId . '.');
		}

		$assetId = (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName('id'))
				->from($this->db->quoteName('#__assets'))
				->where($this->db->quoteName('name') . ' = ' . $this->db->quote('com_jce'))
		)->loadResult();

		if ($assetId < 1) {
			return $this->refusal('Nothing was saved. com_jce has no row in #__assets, so Joomla has nowhere to keep its '
				. 'permissions. Opening JCE\'s Options once and saving creates it.');
		}

		$rules  = $this->jceAssetRules();
		$before = $rules[$action][$groupId] ?? null;
		$after  = self::VALUES[$value];

		if ($after === null) {
			unset($rules[$action][$groupId]);

			if (($rules[$action] ?? null) === []) {
				unset($rules[$action]);
			}
		} else {
			$rules[$action][$groupId] = $after;
		}

		$label    = static fn (?int $v): string => $v === null ? 'inherited' : ($v === 1 ? 'allowed' : 'denied');
		$response = [
			'ok'         => true,
			'group'      => $group,
			'permission' => ['action' => $action, 'label' => $actions[$action]],
			'was'        => $label($before === null ? null : (int) $before),
			'now'        => $value,
			'resolved_before' => $this->jceGroupHasAction($groupId, $action) ? 'allowed' : 'not allowed',
		];

		if ((bool) ($arguments['dry_run'] ?? false)) {
			$response['dry_run'] = true;
			$response['written'] = false;

			return ToolResult::json($response);
		}

		$this->db->setQuery(
			$this->db->getQuery(true)
				->update($this->db->quoteName('#__assets'))
				->set($this->db->quoteName('rules') . ' = ' . $this->db->quote((string) new Rules($rules)))
				->where($this->db->quoteName('id') . ' = ' . $assetId)
		)->execute();

		Access::clearStatics();

		$response['written']        = true;
		$response['resolved_after'] = $this->jceGroupHasAction($groupId, $action) ? 'allowed' : 'not allowed';
		$response['verified']       = ($this->jceAssetRules()[$action][$groupId] ?? null) === $after;
		$response['note']           = 'Super Users pass every JCE check whatever is set here. A user in several '
			. 'groups is allowed when any of them allows it and none denies it.';

		return ToolResult::json($response);
	}

	private function refusal(string $message): ToolResult
	{
		return ToolResult::json(['ok' => false, 'error' => $message], true);
	}
}
