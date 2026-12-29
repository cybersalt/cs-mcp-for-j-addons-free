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

final class ListSmartTagsTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'list_code_snippet_smart_tags'; }

	public function getDescription(): string
	{
		return 'Lists the smart tags Code Snippets fills in with both editions, such as {tcs date} or {tcs user.name}: they work in the code of a snippet and in the pages of the site. Says which ones the account this AI app acts for can use in a snippet. What only Pro fills in is in list_code_snippet_pro_smart_tags of MCP for Code Snippets Pro.';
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
		$names = $this->csTagNames(false);
		$mine  = $this->csActorIsSuper() ? $names : array_values(array_intersect($names, self::$csSafeTags));

		return ToolResult::json([
			'you_can_use'      => array_map(static fn ($t) => '{tcs ' . $t . '}', $mine),
			'super_users_only' => array_map(static fn ($t) => '{tcs ' . $t . '}', array_values(array_diff($names, $mine))),
			'snippets'         => '{tcs snippet.alias} puts another snippet with a shortcode in that place.',
			'with_a_name'      => '{tcs querystring.NAME} takes the name of what to show, and puts text from the address of the page on it.',
			'where'            => 'In snippets with a shortcode, in site_header, and in articles and modules. At site_body and site_footer Code Snippets (tested with 1.0.2) fills them in only in html and text snippets with run_content_plugins on; otherwise, and in the administrator, they show as typed.',
		]);
	}
}
