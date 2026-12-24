<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class CreatePopupTool extends EngageboxToolBase
{
	public function getName(): string { return 'create_engagebox_popup'; }

	public function getDescription(): string
	{
		return 'Creates an EngageBox popup with your own HTML. It starts unpublished, on all pages, opening on page load; every setting left out gets EngageBox\'s own default (500px wide, centred, fade). '
			. 'Say where it shows with set_engagebox_display_conditions, then publish it with set_engagebox_popup_state, or send state "published". HTML follows the account\'s Joomla text filters; without raw HTML the name is plain text as well: \' is stored as ’, and double quotes, backslashes, backticks and ${ are refused.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		$fields = $this->ebBaseFields();

		return $this->ebSchema([
			'state' => ['type' => 'string', 'enum' => ['unpublished', 'published'], 'description' => 'Default unpublished. published needs the Edit State permission.'],
		] + $this->ebFieldsSchema($fields) + ['confirm' => $this->ebAskSchema()], ['name']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.create');
		$state = $this->ebEnum($arguments['state'] ?? 'unpublished', 'state', ['unpublished', 'published']);
		if ($state === 'published') {
			$this->ebRequire($actor, 'core.edit.state');
		}
		$row = $this->ebNewRow();
		$this->ebApplyFields($arguments, $this->ebBaseFields(), $row, $row['params']);
		$row['published'] = $state === 'published' ? 1 : 0;
		$row              = $this->ebSave($arguments, $row);

		return ToolResult::json(['ok' => true, 'popup' => $this->ebSummary($row, 0)] + $this->ebAdvice($row));
	}

	public function getSettingsArguments(): array { return array_keys($this->ebBaseFields()); }
}
