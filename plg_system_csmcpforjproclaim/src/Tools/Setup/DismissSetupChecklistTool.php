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

/** The control panel checklist's dismiss link (CwmsetupwizardController::dismissChecklist()). core.admin on Proclaim. */
final class DismissSetupChecklistTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'dismiss_proclaim_setup_checklist'; }

	public function getDescription(): string
	{
		return 'Hide the getting-started checklist Proclaim\'s control panel shows after the Setup Wizard, as its dismiss link '
			. 'does. Proclaim has no way to bring it back. See its steps first with get_proclaim_setup_status. Needs Configure '
			. 'ACL & Options (core.admin) on Proclaim. Logged in Joomla\'s action log.';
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
		$this->pcRequireAdmin($actor, 'Dismissing the setup checklist');

		if ((int) $this->pcAdminParams()->get('setup_checklist_dismissed', 0) === 1) {
			return ToolResult::json(['ok' => true, 'changed' => false, 'checklist_dismissed' => true]);
		}

		$this->pcModel('Cwmsetupwizard')->dismissChecklist();

		if ((int) $this->pcAdminParams()->get('setup_checklist_dismissed', 0) !== 1) {
			throw new \RuntimeException('Proclaim did not record the checklist as dismissed. Nothing changed.');
		}

		$this->pcAdminLog('Setup checklist dismissed', 'setup wizard', 'index.php?option=com_proclaim&view=cwmcpanel');

		return ToolResult::json(['ok' => true, 'changed' => true, 'checklist_dismissed' => true]);
	}
}
