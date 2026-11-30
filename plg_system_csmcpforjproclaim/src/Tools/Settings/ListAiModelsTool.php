<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Settings;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmaiHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\ProclaimAdminTrait;
use Joomla\CMS\User\User;

/**
 * The Administration screen's "load models" button for the AI settings
 * (CwmadminController::fetchAiModelsXHR() → CwmaiHelper::fetchAvailableModels()).
 * Asks the AI provider which models the key can use. Super User, as
 * CwmadminController::execute() asks global core.admin.
 */
final class ListAiModelsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'list_proclaim_ai_models'; }

	public function getDescription(): string
	{
		return 'Ask the AI provider (claude, openai or gemini) which models Proclaim can use with its API key, as the "load models" '
			. 'button in Administration → AI does. Uses the stored provider and key unless you pass them (to check a key before '
			. 'saving it with update_proclaim_settings). The key is never returned. Calls the provider\'s API. Super Users only. '
			. 'Set the model with update_proclaim_settings {"ai_model": "..."}.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'provider' => ['type' => 'string', 'enum' => ['claude', 'openai', 'gemini'], 'description' => 'Default: the stored ai_provider.'],
				'api_key'  => ['type' => 'string', 'description' => 'Default: the stored ai_api_key.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'Listing AI models');

		$params   = $this->pcAdminParams();
		$provider = (string) ($arguments['provider'] ?? $params->get('ai_provider', 'claude'));
		$key      = trim((string) ($arguments['api_key'] ?? $params->get('ai_api_key', '')));

		if (!\in_array($provider, ['claude', 'openai', 'gemini'], true)) {
			throw new \InvalidArgumentException('provider must be claude, openai or gemini.');
		}

		if ($key === '') {
			throw new \InvalidArgumentException('No AI API key is stored. Pass api_key, or save one with update_proclaim_settings {"ai_api_key": "..."}.');
		}

		try {
			$models = CwmaiHelper::fetchAvailableModels($provider, $key);
		} catch (\Throwable $e) {
			// The provider's message never contains the key, but be sure.
			throw new \RuntimeException(str_replace($key, '[key]', $e->getMessage()));
		}

		return ToolResult::json([
			'provider'      => $provider,
			'key_source'    => \array_key_exists('api_key', $arguments) ? 'argument' : 'stored setting',
			'current_model' => (string) $params->get('ai_model', ''),
			'models'        => $models,
		]);
	}
}
