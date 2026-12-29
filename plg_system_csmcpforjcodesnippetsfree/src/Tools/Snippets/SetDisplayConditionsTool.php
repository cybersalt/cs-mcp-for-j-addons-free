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

final class SetDisplayConditionsTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'set_code_snippet_display_conditions'; }

	public function getDescription(): string
	{
		return 'Says on which pages a code snippet runs: on every page, or by menu item, page address, home page, date and time of day, the display conditions of the free edition. Replaces the snippet\'s conditions as a whole, also the ones only Code Snippets Pro has (user group, device, country and so on), which this tool cannot set back; the answer names what was removed. '
			. 'Example: {"id": 3, "show": "conditions", "groups": [{"match": "all", "rules": [{"type": "Joomla/Menu", "operator": "includes", "value": [101]}, {"type": "URL", "operator": "not_includes", "value": ["/checkout"]}]}]}. Dates and times are in the site\'s time zone. For a published snippet it needs confirm: true.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([
			'id'      => ['type' => 'integer', 'description' => 'Snippet id.'],
			'show'    => ['type' => 'string', 'enum' => ['all_pages', 'conditions'], 'description' => 'all_pages takes the conditions away; conditions needs groups.'],
			'groups'  => $this->csGroupsSchema('With show conditions. Types: Joomla/Menu (value: menu item ids; params inc_children 0, 1 or 2, noitem), URL (value: list of texts in the address; params regex), Homepage, Date/Date (params publish_up, publish_down as YYYY-MM-DD HH:MM), Date/Time (params publish_up, publish_down as HH:MM).'),
			'confirm' => $this->csAskSchema(),
		], ['id', 'show']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequire($actor, 'core.edit');
		$row = $this->csRow($this->csInt($arguments['id'], 'id', 1));
		$this->csRequire($actor, 'core.edit', $row);
		$this->csCheckedOut($row);

		return $this->csSetConditions($row, $arguments, self::$csFreeConditions);
	}

	/** Shown in MCP4J's call log; the code never is. */
	public function getSettingsArguments(): array { return ['id', 'show', 'groups']; }
}
