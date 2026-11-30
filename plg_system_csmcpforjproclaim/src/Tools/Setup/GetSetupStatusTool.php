<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmlocationHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmsetupwizardHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\ProclaimAdminTrait;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * Where a site is in Proclaim's first-run steps: the licence gate
 * (Dispatcher), the Setup Wizard and its checklist (CwmsetupwizardHelper /
 * CwmsetupwizardModel::getCurrentState()) and the Location Access Wizard
 * (CwmlocationwizardModel). core.admin on Proclaim, like the wizards' controllers
 * (the location wizard's apply asks Super User; reading it does not).
 */
final class GetSetupStatusTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'get_proclaim_setup_status'; }

	public function getDescription(): string
	{
		return 'Where Proclaim\'s first-run setup stands: whether the licence was acknowledged (Proclaim\'s admin is locked '
			. 'until it is), the Setup Wizard (done or not, current choices, the three ministry styles), the getting-started '
			. 'checklist with each step done or not, and the Location (campus) Access Wizard (scenario, locations, which user '
			. 'groups see which campus, permission presets). Needs Configure ACL & Options (core.admin) on Proclaim. Next: '
			. 'accept_proclaim_license, apply_proclaim_setup_wizard, dismiss_proclaim_setup_wizard, '
			. 'dismiss_proclaim_setup_checklist, apply_proclaim_location_wizard, dismiss_proclaim_location_wizard.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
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
		$this->pcRequireAdmin($actor, 'Proclaim\'s setup status');

		$admin = $this->pcAdminParams();
		$comp  = $this->pcComponentParams();

		$presets = [];

		foreach (CwmsetupwizardHelper::PRESETS as $key => $preset) {
			$presets[$key] = [
				'label'       => Text::_($preset['label']),
				'description' => trim(strip_tags(Text::_($preset['description']))),
				'simple_mode' => (bool) $preset['simple_mode'],
				'servers'     => $preset['servers'],
			];
		}

		$checklist = [];

		foreach (CwmsetupwizardHelper::getChecklistItems() as $item) {
			$checklist[] = [
				'key'  => $item['key'],
				'step' => Text::_($item['label']),
				'done' => (bool) $item['done'],
				'link' => !empty($item['external'])
					? rtrim(\Joomla\CMS\Uri\Uri::root(), '/') . '/' . ltrim((string) $item['link'], '/')
					: $this->pcAdminUrl((string) $item['link']),
			];
		}

		$wizard = $this->pcModel('Cwmsetupwizard')->getCurrentState();
		$loc    = $this->pcModel('Cwmlocationwizard');
		$detect = $loc->getDetectionInfo();
		$groups = [];

		foreach ($loc->getGroups() as $group) {
			$groups[(int) $group->id] = (string) $group->title;
		}

		$mapping = [];

		foreach ($loc->getCurrentMapping() as $locationId => $groupIds) {
			$mapping[] = [
				'location_id' => (int) $locationId,
				'groups'      => array_map(static fn ($g): array => ['id' => (int) $g, 'title' => $groups[(int) $g] ?? '?'], (array) $groupIds),
			];
		}

		$presetsByGroup = [];

		foreach ($loc->getCurrentPermissions() as $gid => $preset) {
			$presetsByGroup[] = ['group_id' => (int) $gid, 'group' => $groups[(int) $gid] ?? '?', 'preset' => $preset];
		}

		return ToolResult::json([
			'license' => [
				'accepted' => (string) $comp->get('license_accepted', '0') === '1',
				'note'     => 'Until it is acknowledged, every Proclaim admin screen redirects to the licence page (accept_proclaim_license).',
			],
			'setup_wizard' => [
				'complete'      => CwmsetupwizardHelper::wizardComplete(),
				'shows_on_open' => CwmsetupwizardHelper::shouldShowWizard(),
				'current'       => $wizard,
				'ministry_styles' => $presets,
			],
			'checklist' => [
				'shown'     => CwmsetupwizardHelper::shouldShowChecklist(),
				'dismissed' => (int) $admin->get('setup_checklist_dismissed', 0) === 1,
				'steps'     => $checklist,
			],
			'location_wizard' => [
				'campus_filtering'      => CwmlocationHelper::isEnabled(),
				'dismissed'             => (int) $comp->get('location_system_dismissed', 0) === 1,
				'scenario'              => $detect['scenario'] ?? null,
				'scenario_description'  => isset($detect['description_key']) ? trim(strip_tags(Text::_($detect['description_key']))) : null,
				'published_locations'   => $detect['locations'] ?? null,
				'messages_with_location' => $detect['messages_with_location'] ?? null,
				'locations'             => array_map(
					static fn ($l): array => ['id' => (int) $l->id, 'title' => (string) $l->location_text, 'published' => (int) $l->published, 'access' => (int) $l->access],
					$loc->getLocations()
				),
				'mapping'               => $mapping,
				'group_permission_presets' => $presetsByGroup,
			],
		]);
	}
}
