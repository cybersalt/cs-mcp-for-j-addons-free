<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Logs;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/** Kunena's admin Logs "Clean" (LogsController::clean()): delete entries older than N days. */
final class DeleteLogsTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'delete_kunena_logs'; }

	public function getDescription(): string
	{
		return 'Delete Kunena activity-log entries older than a number of days (Kunena\'s admin Logs "Clean"). dry_run counts them.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['older_than_days' => ['type' => 'integer', 'minimum' => 1], 'dry_run' => ['type' => 'boolean']],
			'required'             => ['older_than_days'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.admin');

		$days   = max(1, (int) ($arguments['older_than_days'] ?? 0));
		$cutoff = time() - $days * 86400;
		$count  = $this->kuCount('kunena_logs', 'time < ' . $cutoff);

		if (!empty($arguments['dry_run'])) {
			return ToolResult::json(['ok' => true, 'dry_run' => true, 'would_delete' => $count]);
		}

		$this->db->setQuery('DELETE FROM ' . $this->db->quoteName('#__kunena_logs') . ' WHERE time < ' . $cutoff)->execute();

		return ToolResult::json(['ok' => true, 'deleted' => $this->db->getAffectedRows(), 'left' => $this->kuCount('kunena_logs')]);
	}
}
