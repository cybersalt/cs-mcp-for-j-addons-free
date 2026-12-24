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

final class SetOptionsTool extends AcfToolBase
{
	public function getName(): string { return 'set_acf_options'; }

	public function getDescription(): string
	{
		return 'Changes the settings Advanced Custom Fields keeps in its plugins: map keys, OpenAI and download key, video previews while editing, and the screen widths for tablet and mobile. The framework keys and widths count for every Tassos extension on the site. Only what you send changes. Needs Access Administration Interface and Edit on Plugins, and confirm: true to replace or remove a key that is set.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema($this->acfPluginOptionsSchema($this->acfFreeOptions()) + ['confirm' => $this->acfConfirmSchema('which key would go')]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return $this->acfWritePluginOptions($arguments, $this->acfFreeOptions());
	}

	protected function acfNeedsEnabled(): bool { return false; }

	/** The plugin options screen. */
	protected function acfGate(User $actor): void
	{
		$this->acfRequirePlugins($actor, 'core.edit');
	}
}
