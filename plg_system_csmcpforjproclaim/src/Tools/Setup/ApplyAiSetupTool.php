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
 * "Set up AI Assist" (Proclaim 10.7.16): the AI step of the Setup Wizard on its
 * own, as the control panel's prompt opens it after an update
 * (CwmsetupwizardController::applyAi() → CwmsetupwizardModel::applyAi()).
 * Saves the provider, voice, key, faith tradition and other sources and marks
 * the prompt done. Proclaim asks core.admin on Proclaim; the key itself is
 * for Super Users here, as in update_proclaim_settings.
 */
final class ApplyAiSetupTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;
	use AiSetupTrait;

	public function getName(): string { return 'apply_proclaim_ai_setup'; }

	public function getDescription(): string
	{
		return 'Set up Proclaim\'s AI Assist as the "Set up AI Assist" step does (Proclaim 10.7.16 or later): provider, writing '
			. 'voice, API key, the church\'s faith tradition and the other sources it may cite. Fields left out keep their stored '
			. 'values. Saving also marks the control panel\'s "Set up AI Assist" prompt done. dry_run: true shows what would be '
			. 'saved; confirm: true saves. The beliefs, own instructions and study text length are in update_proclaim_settings '
			. '(ai_beliefs, ai_instructions, ai_length). Needs Configure ACL & Options (core.admin) on Proclaim; the API key '
			. 'needs a Super User. Logged in Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => $this->aiSchema() + [
				'dry_run' => ['type' => 'boolean', 'description' => 'Show what would be saved without saving.'],
				'confirm' => ['type' => 'boolean', 'description' => 'Required to save.'],
			],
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
		$this->pcRequireAdmin($actor, 'Setting up AI Assist');

		$model = $this->pcModel('Cwmsetupwizard');

		if (!method_exists($model, 'applyAi')) {
			throw new \RuntimeException('The AI Assist setup step needs Proclaim 10.7.16 or later. On this Proclaim, set ai_provider, ai_voice and ai_api_key with update_proclaim_settings.');
		}

		$stored = $this->pcAdminParams();
		$ai     = $this->aiSanitize($arguments, $stored, $actor);

		if (!empty($arguments['dry_run'])) {
			return ToolResult::json([
				'dry_run'  => true,
				'would_save' => $this->aiShown($ai, $stored),
				'prompt_pending' => \CWM\Component\Proclaim\Administrator\Helper\CwmsetupwizardHelper::aiPromptNeeded($stored),
				'next'     => 'Call again with confirm: true to save.',
			]);
		}

		$this->pcRequireConfirm($arguments, 'Setting up AI Assist changes Proclaim\'s AI settings.');

		$summary = (array) $model->applyAi($ai);
		$after   = $this->pcAdminParams();

		if ((int) $after->get('ai_setup_prompted', 0) !== 1 || (string) $after->get('ai_provider', '') !== $ai['ai_provider']) {
			throw new \RuntimeException('Proclaim did not save the AI settings as sent. Check get_proclaim_settings.');
		}

		$this->pcAdminLog('AI Assist set up', 'AI Assist settings', 'index.php?option=com_proclaim&view=cwmsetupwizard&layout=ai');

		return ToolResult::json([
			'ok'      => true,
			'saved'   => [
				'ai_provider'  => (string) ($summary['provider'] ?? $ai['ai_provider']),
				'ai_voice'     => (string) ($summary['voice'] ?? $ai['ai_voice']),
				'ai_key_set'   => (bool) ($summary['key_set'] ?? false),
				'ai_tradition' => (string) ($summary['tradition'] ?? ''),
				'ai_sources'   => (string) ($summary['sources'] ?? ''),
			],
			'prompt_done' => true,
			'next'    => ($summary['key_set'] ?? false) ? 'Check the key and pick a model with list_proclaim_ai_models.' : 'AI Assist needs an API key before it works (a Super User can pass ai_api_key).',
		]);
	}
}
