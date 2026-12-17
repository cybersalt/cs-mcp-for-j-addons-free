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
 * The "Set up AI Assist" prompt's dismiss link (Proclaim 10.7.16,
 * CwmsetupwizardController::dismissAi() → CwmsetupwizardModel::dismissAiPrompt()):
 * hides the prompt without changing any setting. core.admin on Proclaim.
 */
final class DismissAiSetupPromptTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'dismiss_proclaim_ai_setup_prompt'; }

	public function getDescription(): string
	{
		return 'Hide the "Set up AI Assist" prompt on Proclaim\'s control panel without changing any setting, as the prompt\'s '
			. 'dismiss link does (Proclaim 10.7.16 or later). AI Assist can still be set up with apply_proclaim_ai_setup. Needs '
			. 'Configure ACL & Options (core.admin) on Proclaim. Logged in Joomla\'s action log.';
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
		$this->pcRequireAdmin($actor, 'Dismissing the AI Assist prompt');

		$model = $this->pcModel('Cwmsetupwizard');

		if (!method_exists($model, 'dismissAiPrompt')) {
			throw new \RuntimeException('This Proclaim has no "Set up AI Assist" prompt (it came with 10.7.16).');
		}

		if ((int) $this->pcAdminParams()->get('ai_setup_prompted', 0) === 1) {
			return ToolResult::json(['ok' => true, 'changed' => false, 'prompt_done' => true]);
		}

		$model->dismissAiPrompt();

		if ((int) $this->pcAdminParams()->get('ai_setup_prompted', 0) !== 1) {
			throw new \RuntimeException('Proclaim did not record the dismissal. Nothing changed.');
		}

		$this->pcAdminLog('AI Assist prompt dismissed', 'AI Assist settings');

		return ToolResult::json(['ok' => true, 'changed' => true, 'prompt_done' => true]);
	}
}
