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

final class DeleteLogEntriesTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.delete', 'core.admin'];

	public function getName(): string { return 'delete_failedlogins_log_entries'; }

	public function getDescription(): string
	{
		return 'Delete chosen entries of the Failed Login Attempts log, for good. Needs confirm: true. The entries are the record of who tried to sign in, and automatic lockout (Pro) counts them. Blocks stay.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'minItems' => 1, 'maxItems' => 500, 'description' => 'Ids from list_failedlogins_log.'],
			'confirm' => ['type' => 'boolean', 'description' => 'true to delete them.'],
		], ['ids']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$ids = $this->flIds($arguments);
		$db  = $this->db;
		$in  = $db->quoteName('id') . ' IN (' . implode(',', $ids) . ')';
		$deleted = $this->flAtomic(function () use ($db, $ids, $in, $arguments): int {
			$there = array_map('intval', $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName(self::LOG) . ' WHERE ' . $in . ' FOR UPDATE')->loadColumn() ?: []);
			$gone  = array_values(array_diff($ids, $there));
			if ($gone !== []) {
				throw $this->flBad('There is no log entry with id ' . implode(', ', array_slice($gone, 0, 10)) . '.');
			}
			$failed = $this->flCount(self::LOG, [$in, $this->flFailedSql()]);
			$this->flNeedConfirm($arguments, ['This deletes ' . count($ids) . ' log entries for good, ' . $failed . ' of them failed attempts.']);
			$db->setQuery($this->flQuery()->delete($db->quoteName(self::LOG))->where($in))->execute();
			$count = $db->getAffectedRows();
			if ($this->flCount(self::LOG, [$in]) !== 0) {
				throw new \RuntimeException('the database kept an entry. Nothing was changed.');
			}

			return $count;
		});

		return ToolResult::json(['ok' => true, 'deleted' => $deleted, 'left_in_log' => $this->flCount(self::LOG)]);
	}
}
