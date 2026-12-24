<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class RefreshTemplatesTool extends EngageboxToolBase
{
	use TemplatesTrait;

	public function getName(): string { return 'refresh_engagebox_templates'; }

	public function getDescription(): string
	{
		return 'Fetches the current list of ready-made popups from templates.tassos.gr, EngageBox\'s own template server, and keeps it on this site, as the refresh button in the library does. Then see list_engagebox_templates.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.create');
		$url  = str_replace('{{PROJECT}}', 'engagebox', (string) \constant('TF_TEMPLATES_GET_URL'));
		$data = $this->tplFetch($url);
		if (!is_array($data['templates'] ?? null) || $data['templates'] === []) {
			return ToolResult::error('The template server answered without a list of templates. The list on this site was left as it is.');
		}
		$this->tplWrite('templates.json', $data);
		$list = $this->tplList();

		return ToolResult::json(['ok' => $list !== null, 'templates' => count($list['templates'] ?? [])]);
	}
}
