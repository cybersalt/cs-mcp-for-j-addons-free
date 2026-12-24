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

final class ListLogTool extends FailedloginsToolBase
{
	public function getName(): string { return 'list_failedlogins_log'; }

	public function getDescription(): string
	{
		return 'The sign-in attempts Failed Login Attempts logged, newest first: time, result (wrong password, no such user, signed in and so on) and side (site or administrator). IP address, user name and account name only with include_personal_data: true; a user name that no account has is withheld then too, because it can be a password typed in the wrong box. Passwords that were typed are never returned, also when the extension stores them.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema($this->flLogFilterSchema() + [
			'oldest_first'          => ['type' => 'boolean', 'description' => 'true to start with the oldest entries.'],
			'include_personal_data' => ['type' => 'boolean', 'description' => 'true to show IP addresses and names.'],
			'limit'                 => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Default 30.'],
			'offset'                => ['type' => 'integer', 'minimum' => 0],
		]);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$personal = $this->flBool($arguments, 'include_personal_data') === true;
		$where    = $this->flLogFilter($arguments, $personal);
		[$limit, $offset] = $this->flPage($arguments);
		$rows  = $this->flLogRows($where, $limit, $offset, $this->flBool($arguments, 'oldest_first') === true);
		$shown = $this->flLogView($rows, $personal);
		$out   = ['total' => $this->flCount(self::LOG, $where), 'offset' => $offset, 'entries' => $shown,
			'note' => $personal ? self::LOG_NOTE : 'Times are in the site\'s time zone. include_personal_data: true shows IP addresses and names.'];
		if (($why = $this->flWithheldNote($shown)) !== null) {
			$out['withheld'] = $why;
		}

		return ToolResult::json($out);
	}
}
