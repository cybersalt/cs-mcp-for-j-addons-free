<?php
/**
 * @package     MCP for Failed Login Attempts
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class GetSettingsTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.admin'];

	public function getName(): string { return 'get_failedlogins_settings'; }

	public function getDescription(): string
	{
		return 'The options of Failed Login Attempts as they apply now: which sign-ins are watched, what is logged, whether typed passwords are being logged, email notices, removal of old entries, and the page blocked visitors see. Needs the component\'s Configure permission.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema(['include_personal_data' => ['type' => 'boolean', 'description' => 'true to show the email address the notices go to.']]);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return ToolResult::json($this->flSettingsView($this->flBool($arguments, 'include_personal_data') === true)
			+ ['note' => 'never_saved: options that work with their built-in value. The options of the Pro edition, also the secret key for the administrator (only set or not set), are in get_failedlogins_pro_settings.']);
	}
}
