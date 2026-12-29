<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\CodesnippetsToolBase;
use Joomla\CMS\User\User;

final class GetSnippetTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'get_code_snippet'; }

	public function getDescription(): string
	{
		return 'Reads one code snippet: settings, display conditions, who gets it, last error, which other snippets call it, where its shortcode stands, and the code. Read it before you change it: Code Snippets keeps no old versions. '
			. 'The code is shown to accounts that may edit the snippet, PHP code to Super Users only. Code can hold keys and tracking ids; do not repeat them without need.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema(['id' => ['type' => 'integer', 'description' => 'Snippet id.']], ['id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return ToolResult::json($this->csFull($this->csRow($this->csInt($arguments['id'], 'id', 1)), $actor));
	}
}
