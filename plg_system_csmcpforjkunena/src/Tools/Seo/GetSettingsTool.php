<?php
/**
 * @package     MCP for CS Kunena SEO
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Seo;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class GetSettingsTool extends AbstractTool
{
	use KunenaSeoSupportTrait;

	public function getName(): string { return 'get_kunena_seo_settings'; }

	public function getDescription(): string
	{
		return 'Every CS Kunena SEO setting with its current value, whether it is still the default, its label and its '
			. 'group (canonical, structured data, descriptions and sharing). include_schema adds each setting\'s type, '
			. 'default, allowed values, limits and help text, for set_kunena_seo_settings.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'include_schema' => ['type' => 'boolean', 'description' => 'Add each setting\'s type, default, allowed values, limits and help text.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->ksRequireManage($actor);

		$this->refuseUnknownArguments($arguments);

		if ($error = $this->ksCheck()) {
			return $error;
		}

		return ToolResult::json([
			'ok'       => true,
			'settings' => $this->ksSettingsView($this->ksStoredParams(), $this->ksSchema(), !empty($arguments['include_schema'])),
		]);
	}
}
