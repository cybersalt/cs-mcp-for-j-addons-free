<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\ProclaimAdminTrait;
use Joomla\CMS\User\User;

/**
 * The Location (campus) Access Wizard's finish step: CwmlocationwizardController::apply()
 * cleans the mapping and permission presets and CwmlocationwizardModel::applyWizard()
 * stores them. Super User, as that controller asks global core.admin.
 */
final class ApplyLocationWizardTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'apply_proclaim_location_wizard'; }

	public function getDescription(): string
	{
		return 'Finish Proclaim\'s Location (campus) Access Wizard: say which user groups see which location (campus), and '
			. 'optionally give groups a permission preset on Proclaim (full: manage, create, edit, edit own, edit state, delete; '
			. 'editor: no edit state or delete; viewer: manage, create, edit own; none: leave as is). This REPLACES the whole '
			. 'location-to-group mapping, turns campus filtering on, and adds the preset permissions to Proclaim\'s Options → '
			. 'Permissions (it never removes any). dry_run: true previews (locations left unmapped); confirm: true applies. '
			. 'Locations and groups: get_proclaim_setup_status. Super Users only, like Proclaim. Logged in Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'mapping'     => [
					'type'        => 'array',
					'description' => 'One entry per location: which user groups may see it.',
					'items'       => [
						'type'       => 'object',
						'properties' => [
							'location_id' => ['type' => 'integer'],
							'group_ids'   => ['type' => 'array', 'items' => ['type' => 'integer']],
						],
						'required'   => ['location_id', 'group_ids'],
					],
				],
				'permissions' => [
					'type'        => 'array',
					'description' => 'Optional permission preset per user group.',
					'items'       => [
						'type'       => 'object',
						'properties' => [
							'group_id' => ['type' => 'integer'],
							'preset'   => ['type' => 'string', 'enum' => ['full', 'editor', 'viewer', 'none']],
						],
						'required'   => ['group_id', 'preset'],
					],
				],
				'dry_run'     => ['type' => 'boolean'],
				'confirm'     => ['type' => 'boolean', 'description' => 'Required to apply.'],
			],
			'required'             => ['mapping'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'Applying the Location Access Wizard');

		$model = $this->pcModel('Cwmlocationwizard');

		$knownLocations = array_map(static fn ($l): int => (int) $l->id, $model->getLocations());
		$knownGroups    = array_map(static fn ($g): int => (int) $g->id, $model->getGroups());

		// CwmlocationwizardController::apply()'s sanitising, plus a refusal for ids that do not exist.
		$mapping = [];

		foreach ((array) ($arguments['mapping'] ?? []) as $i => $entry) {
			$locId = (int) ($entry['location_id'] ?? 0);

			if ($locId <= 0 || !\in_array($locId, $knownLocations, true)) {
				throw new \InvalidArgumentException('mapping[' . $i . ']: no Proclaim location with id ' . $locId . '. Nothing was changed.');
			}

			$groups = array_map('intval', (array) ($entry['group_ids'] ?? []));

			if (($bad = array_diff($groups, $knownGroups)) !== []) {
				throw new \InvalidArgumentException('mapping[' . $i . ']: no user group with id ' . implode(', ', $bad) . '. Nothing was changed.');
			}

			$mapping[(string) $locId] = $groups;
		}

		$permissions = [];

		foreach ((array) ($arguments['permissions'] ?? []) as $i => $entry) {
			$gid    = (int) ($entry['group_id'] ?? 0);
			$preset = (string) ($entry['preset'] ?? '');

			if ($gid <= 0 || !\in_array($gid, $knownGroups, true) || !\in_array($preset, ['full', 'editor', 'viewer', 'none'], true)) {
				throw new \InvalidArgumentException('permissions[' . $i . ']: needs an existing group_id and a preset of full, editor, viewer or none. Nothing was changed.');
			}

			$permissions[$gid] = $preset;
		}

		if (!empty($arguments['dry_run'])) {
			return ToolResult::json([
				'dry_run'         => true,
				'preview'         => $model->getPreviewData($mapping),
				'current_mapping' => $model->getCurrentMapping(),
				'permissions'     => $permissions,
				'next'            => 'Call again with confirm: true to apply (it replaces current_mapping).',
			]);
		}

		$this->pcRequireConfirm($arguments, 'Applying the Location Access Wizard replaces the campus mapping and can add permissions.');

		$model->applyWizard($mapping, $permissions);

		$stored = json_decode((string) $this->pcComponentParams()->get('location_group_mapping', '{}'), true);

		if (!\is_array($stored) || json_encode($stored) !== json_encode($mapping === [] ? [] : $mapping)) {
			throw new \RuntimeException('Proclaim did not store the mapping as given. Check get_proclaim_setup_status.');
		}

		$this->pcAdminLog('Location Access Wizard applied (' . \count($mapping) . ' locations)', 'location wizard',
			'index.php?option=com_proclaim&view=cwmlocationwizard');

		return ToolResult::json([
			'ok'               => true,
			'mapping'          => $mapping,
			'permissions'      => $permissions,
			'campus_filtering' => (int) $this->pcComponentParams()->get('enable_location_filtering', 0) === 1,
		]);
	}
}
