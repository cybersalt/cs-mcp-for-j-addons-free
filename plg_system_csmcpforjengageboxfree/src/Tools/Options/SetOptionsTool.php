<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Options;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class SetOptionsTool extends EngageboxToolBase
{
	public function getName(): string { return 'set_engagebox_options'; }

	public function getDescription(): string
	{
		return 'Changes EngageBox\'s own Options. Only what you send changes. Keeping statistics for fewer days deletes older ones, and usage_tracking sends data to EngageBox\'s maker, so lowering the one or switching on the other needs confirm: true. So does a change that leaves visitors no way to close a popup. Needs the permission to configure EngageBox.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema($this->ebOptionsSchema($this->ebFreeOptions()) + ['confirm' => $this->ebConfirmSchema('what lowering keep_statistics_days deletes, usage_tracking sends, or which popups visitors could not close any more')]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequireOptions($actor);

		return $this->ebWriteOptions($arguments, $this->ebFreeOptions());
	}

	public function getSettingsArguments(): array { return array_keys($this->ebFreeOptions()); }
}
