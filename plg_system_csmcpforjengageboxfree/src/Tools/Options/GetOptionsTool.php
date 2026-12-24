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

final class GetOptionsTool extends EngageboxToolBase
{
	public function getName(): string { return 'get_engagebox_options'; }

	public function getDescription(): string
	{
		return 'Reads EngageBox\'s own Options (System, Global Configuration, EngageBox): statistics and how long they are kept, loading EngageBox\'s CSS, popups while the site is offline, debug mode. Needs the permission to configure EngageBox.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequireOptions($actor);

		return ToolResult::json(['options' => $this->ebReadOptions($this->ebFreeOptions())]
			+ ($this->ebIsPro() ? ['note' => 'The options only EngageBox Pro has are read with get_engagebox_pro_options of MCP for EngageBox Pro.'] : []));
	}
}
