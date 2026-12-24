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

final class GetPopupTool extends EngageboxToolBase
{
	public function getName(): string { return 'get_engagebox_popup'; }

	public function getDescription(): string
	{
		return 'Reads one EngageBox popup with its content, look, trigger, display conditions, CSS and JavaScript, in the same names and values create_engagebox_popup, update_engagebox_popup and set_engagebox_display_conditions take. '
			. 'It also names what EngageBox Pro settings it has and which other popups depend on it. Needs the Edit permission on EngageBox, like the edit screen. A text with PHP code in it is shown to Super Users only.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema(['id' => ['type' => 'integer', 'description' => 'Popup id.']], ['id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.edit');

		return ToolResult::json($this->ebFull($this->ebRow($this->ebInt($arguments['id'], 'id', 1))));
	}
}
