<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Options;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjacffree\Tools\AcfToolBase;
use Joomla\CMS\User\User;

final class GetOptionsTool extends AcfToolBase
{
	public function getName(): string { return 'get_acf_options'; }

	public function getDescription(): string
	{
		return 'Reads the settings Advanced Custom Fields keeps in its plugins: whether map, OpenAI and download keys are set (never the keys themselves), video previews while editing, and the screen widths for tablet and mobile. Needs Access Administration Interface and Edit on Plugins.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema([]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return ToolResult::json(['options' => $this->acfReadPluginOptions($this->acfFreeOptions())]);
	}

	protected function acfNeedsEnabled(): bool { return false; }

	/** The plugin options screen. */
	protected function acfGate(User $actor): void
	{
		$this->acfRequirePlugins($actor, 'core.edit');
	}
}
