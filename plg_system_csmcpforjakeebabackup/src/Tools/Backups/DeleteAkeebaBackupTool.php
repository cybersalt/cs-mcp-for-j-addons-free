<?php
/**
 * @package     MCP for Akeeba Backup Core
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjakeebabackup\Tools\Backups;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjakeebabackup\Helper\AkeebaEngineBootstrap;
use Cybersalt\Plugin\System\Csmcpforjakeebabackup\Tools\AkeebaAccessTrait;
use Joomla\CMS\User\User;

/**
 * Two modes:
 *  - files_only=true (default false) → keep the backup record, unlink the
 *    on-disk archive (StatisticModel::deleteFiles).
 *  - files_only=false → delete record + archive (StatisticModel::delete).
 *
 * Akeeba protects "frozen" records — its model throws FrozenRecordError when
 * you try to delete one. We surface that as a clean error message instead of
 * letting the throw propagate.
 */
final class DeleteAkeebaBackupTool extends AbstractTool
{
	use AkeebaAccessTrait;

	public function getName(): string { return 'delete_akeeba_backup'; }

	public function getDescription(): string
	{
		return 'Delete one Akeeba Backup. Default behaviour deletes BOTH the record + the '
			. 'archive files. Pass files_only=true to keep the record (marked filesexist=0, '
			. 'as Akeeba\'s Manage screen does) and just unlink the archive — useful for pruning disk after '
			. 'you\'ve copied the archive off-site. Frozen records are refused (set frozen=0 '
			. 'in the admin first if you really want to delete a frozen backup).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'backup_id'  => ['type' => 'integer', 'minimum' => 1, 'description' => 'The backup record id.'],
				'files_only' => ['type' => 'boolean', 'description' => 'If true, delete only the archive files and keep the record. Default false.'],
			],
			'required'             => ['backup_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$component = AkeebaEngineBootstrap::boot();

		if ($refusal = $this->akeebaRefusal($actor, 'akeebabackup.download')) {
			return $refusal;
		}

		$id        = $this->requirePositiveInt($arguments, 'backup_id');
		$filesOnly = (bool) ($arguments['files_only'] ?? false);

		/** @var \Akeeba\Component\AkeebaBackup\Administrator\Model\StatisticModel $model */
		$model = $component->getMVCFactory()->createModel('Statistic', 'Administrator', ['ignore_request' => true]);

		// Akeeba's delete()/deleteFiles() take a reference to an array of ids,
		// matching Joomla's MVC delete signature. Pass single-item array.
		$ids = [$id];

		try {
			$ok = $filesOnly ? $model->deleteFiles($ids) : $model->delete($ids);
		} catch (\RuntimeException $e) {
			// FrozenRecordError extends RuntimeException; any other runtime
			// error coming out of the model (file-permission failures, etc.)
			// also lands here. Surface the message, minus SQL and server paths.
			return ToolResult::error('Akeeba refused to delete backup ' . $id . ': ' . $this->akeebaSafeMessage($e));
		}

		if (!$ok) {
			return ToolResult::error('Akeeba returned false for backup ' . $id . ' delete (no further detail available).');
		}

		// deleteFiles() removes the archive but leaves the record saying the files
		// are on the server; Akeeba's Manage screen corrects that only the next time
		// it lists backups. Mark it now, as that screen does.
		if ($filesOnly) {
			\Akeeba\Engine\Platform::getInstance()->invalidate_backup_records([$id]);
		}

		return ToolResult::json([
			'backup_id'   => $id,
			'files_only'  => $filesOnly,
			'deleted'     => true,
		]);
	}
}
