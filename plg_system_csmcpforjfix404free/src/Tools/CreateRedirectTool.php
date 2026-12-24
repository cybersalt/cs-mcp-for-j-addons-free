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

final class CreateRedirectTool extends Fix404ToolBase
{
	protected const NEEDS = ['core.create'];

	public function getName(): string { return 'create_fix404_redirect'; }

	public function getDescription(): string
	{
		return 'Add a redirect to Fix 404 Error Links: send an old or missing address to a page of the site or to another site, or answer it with a 404. Give source, or error_log_id to fix a logged missing page. Refuses invalid patterns, duplicates and redirects found to go round in circles or to make more than 20 in a row; asks for confirm when the home page or a page in a menu would be taken. Without the Edit State permission it is saved as unpublished. It runs after the redirects that are there already. dry_run: true checks without saving. Can use the features of the free edition; menu item targets, partial matches and other codes are in create_fix404_advanced_redirect.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema($this->fxRuleProperties(false, false) + $this->fxCreateProperties());
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return $this->fxAnswer($this->fxCreate($arguments, false));
	}
}
