<?php
/**
 * @package     MCP for JLogs
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class GetOptionsTool extends JlogsToolBase
{
	public function getName(): string { return 'get_jlogs_options'; }

	public function getDescription(): string
	{
		return 'The options of JLogs as it applies them: which columns its list shows, the order of the files, and the date format. They change its screen in the administrator, not the log files.';
	}

	public function getInputSchema(): array { return $this->jlSchema([]); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return ToolResult::json($this->jlOptions() + ['note' => 'set_jlogs_options changes the columns and the order. The date format is an option of the Pro edition: set_jlogs_date_format, in the add-on MCP for JLogs Pro.']);
	}
}
