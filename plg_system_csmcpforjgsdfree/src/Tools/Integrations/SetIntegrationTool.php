<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Integrations;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\GsdToolBase;
use Joomla\CMS\User\User;

final class SetIntegrationTool extends GsdToolBase
{
	public function getName(): string { return 'set_gsd_integration'; }

	public function getDescription(): string
	{
		return 'Switches the Joomla Content integration of Google Structured Data on or off, or changes its settings. Off means no article gets markup. Needs the Edit State or Edit permission on Plugins, as it is one. '
			. 'Switching it on asks for confirm: true when that makes contact details public. Other integrations are in set_gsd_pro_integration of the Pro add-on.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->gsSchema([
			'on'                 => ['type' => 'boolean', 'description' => 'Switch the integration on or off.'],
			'fastedit'           => ['type' => 'boolean', 'description' => 'Show the Google Structured Data tab in the article editor.'],
			'load_custom_fields' => ['type' => 'boolean', 'description' => 'Offer the custom fields of articles as sources.'],
			'preparecontent'     => ['type' => 'boolean', 'description' => 'Run content plugins (shortcodes) on article texts before they go into the markup.'],
			'confirm'            => $this->gsConfirmSchema('what switching it on would make public'),
		]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		if (array_diff_key($arguments, ['confirm' => 1]) === []) {
			$this->gsBad('Say what to change.');
		}

		return $this->gsSetIntegration('content', array_diff_key($arguments, ['on' => 1, 'confirm' => 1]), $arguments['on'] ?? null, $actor, $arguments);
	}
}
