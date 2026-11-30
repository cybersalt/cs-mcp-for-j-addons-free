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
 * The Location Access Wizard's dismiss (CwmlocationwizardController::dismiss()
 * → CwmlocationwizardModel::dismiss()). Super User, as that controller asks
 * global core.admin.
 */
final class DismissLocationWizardTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'dismiss_proclaim_location_wizard'; }

	public function getDescription(): string
	{
		return 'Dismiss Proclaim\'s Location (campus) Access Wizard without mapping campuses to user groups, as its dismiss '
			. 'button does (it stops prompting; campus filtering is not changed). Applying the wizard later '
			. '(apply_proclaim_location_wizard) clears this. Super Users only, like Proclaim. Logged in Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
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
		$this->pcRequireSuperUser($actor, 'Dismissing the Location Access Wizard');

		if ((int) $this->pcComponentParams()->get('location_system_dismissed', 0) === 1) {
			return ToolResult::json(['ok' => true, 'changed' => false, 'location_wizard_dismissed' => true]);
		}

		$this->pcModel('Cwmlocationwizard')->dismiss();

		if ((int) $this->pcComponentParams()->get('location_system_dismissed', 0) !== 1) {
			throw new \RuntimeException('Proclaim did not record the Location Access Wizard as dismissed. Nothing changed.');
		}

		$this->pcAdminLog('Location Access Wizard dismissed', 'location wizard', 'index.php?option=com_proclaim&view=cwmlocationwizard');

		return ToolResult::json(['ok' => true, 'changed' => true, 'location_wizard_dismissed' => true]);
	}
}
