<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Options;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\CodesnippetsToolBase;
use Joomla\CMS\User\User;

final class GetOptionsTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'get_code_snippets_options'; }

	public function getDescription(): string
	{
		return 'Reads Code Snippets\' own Options (System, Global Configuration, Code Snippets): writing error logs and mailing the site\'s address when it switches a snippet off after an error. Needs "Configure Options Only" or "Configure ACL & Options" on Code Snippets.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequireOptions($actor);

		return ToolResult::json(['options' => $this->csReadOptions(), 'safe_mode' => $this->csSafeMode() === '' ? 'off' : 'on']);
	}

	protected function csNeedsEnabled(): bool { return false; }
}
