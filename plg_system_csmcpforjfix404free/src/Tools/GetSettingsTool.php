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
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;

final class GetSettingsTool extends Fix404ToolBase
{
	public function getName(): string { return 'get_fix404_settings'; }

	public function getDescription(): string
	{
		return 'The logging and email notice options of Fix 404 Error Links, as the site applies them now, and which were never saved. The Pro options are in get_fix404_pro_settings.';
	}

	public function getInputSchema(): array { return $this->fxSchema([]); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		[$values, $unset] = $this->fxEffective(array_keys(self::FREE_SETTINGS));

		return ToolResult::json([
			'settings'     => $values,
			'meaning'      => self::FREE_SETTINGS,
			'never_saved'  => $unset,
			'mail_sending' => (bool) Factory::getApplication()->get('mailonline', 1) ? 'on' : 'off for the whole site, so no email notices go out',
		] + (array_intersect($unset, ['enable_bot_logging', 'email_notifications_from_bots']) !== []
			? ['note' => 'The options screen shows bot logging and bot emails as on until they are saved; the site treats them as off, as shown here.'] : []));
	}
}
