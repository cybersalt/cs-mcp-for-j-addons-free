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

/** The Setup Wizard's "Skip" (CwmsetupwizardController::dismiss() → CwmsetupwizardModel::dismiss()). core.admin on Proclaim. */
final class DismissSetupWizardTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'dismiss_proclaim_setup_wizard'; }

	public function getDescription(): string
	{
		return 'Skip Proclaim\'s Setup Wizard, as its Skip button does: the wizard is marked complete and stops opening by '
			. 'itself (it can still be run from the control panel, or with apply_proclaim_setup_wizard). Nothing else changes. '
			. 'Needs Configure ACL & Options (core.admin) on Proclaim. Logged in Joomla\'s action log.';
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
		$this->pcRequireAdmin($actor, 'Skipping the Setup Wizard');

		if ((int) $this->pcAdminParams()->get('setup_wizard_complete', 0) === 1) {
			return ToolResult::json(['ok' => true, 'changed' => false, 'setup_wizard_complete' => true]);
		}

		$this->pcModel('Cwmsetupwizard')->dismiss();

		if ((int) $this->pcAdminParams()->get('setup_wizard_complete', 0) !== 1) {
			throw new \RuntimeException('Proclaim did not mark the Setup Wizard complete. Nothing changed.');
		}

		$this->pcAdminLog('Setup Wizard skipped', 'setup wizard', 'index.php?option=com_proclaim&view=cwmsetupwizard');

		return ToolResult::json(['ok' => true, 'changed' => true, 'setup_wizard_complete' => true]);
	}
}
