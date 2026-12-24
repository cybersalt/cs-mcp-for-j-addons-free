<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class UpdateRedirectTool extends Fix404ToolBase
{
	protected const NEEDS = ['core.edit'];
	protected const HINT  = 'overwrite';

	public function getName(): string { return 'update_fix404_redirect'; }

	public function getDescription(): string
	{
		return 'Change a redirect of Fix 404 Error Links. What you leave out stays as it is. Same checks as create_fix404_redirect; dry_run: true checks without saving.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema(['id' => ['type' => 'integer']] + $this->fxRuleProperties(false, true), ['id']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return $this->fxAnswer($this->fxUpdate($arguments, false));
	}
}
