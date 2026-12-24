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

final class SetOptionsTool extends JlogsToolBase
{
	protected const NEEDS = ['core.admin'];
	protected const HINT  = 'overwrite';

	public function getName(): string { return 'set_jlogs_options'; }

	public function getDescription(): string
	{
		return 'Change which columns the list of JLogs shows in the administrator, and the order of the files. What you leave out stays as it is. Needs the permission to configure JLogs.';
	}

	public function getInputSchema(): array
	{
		return $this->jlSchema(array_map(static fn ($text) => ['type' => 'boolean', 'description' => $text], self::COLUMNS)
			+ ['sorting' => ['type' => 'string', 'enum' => self::ORDERS, 'description' => 'The order of the files. list_jlogs_files follows it too.']]);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$changes = [];
		foreach (array_keys(self::COLUMNS) as $key) {
			if (($value = $this->jlBool($arguments, $key)) !== null) {
				$changes[$key] = $value ? '1' : '0';
			}
		}
		if (($order = $this->jlChoice($arguments, 'sorting', self::ORDERS)) !== null) {
			$changes['sorting'] = $order;
		}
		if ($changes === []) {
			throw $this->jlBad('Give at least one option to change: ' . implode(', ', [...array_keys(self::COLUMNS), 'sorting']) . '.');
		}
		$before = $this->jlOptions();
		$this->jlSaveOptions($changes);
		$after = $this->jlOptions();
		// Only what is different now, not everything that was sent.
		$changed = array_values(array_filter(array_keys($changes), static fn ($key) => $before[$key] !== $after[$key]));

		return ToolResult::json(['ok' => true, 'changed' => $changed, 'options' => $after]);
	}
}
