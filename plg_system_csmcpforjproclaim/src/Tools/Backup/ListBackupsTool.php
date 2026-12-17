<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Backup;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\MaintenanceSupport;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * Backup & Restore → "Restore from a backup on the server": the files in
 * media/com_proclaim/backup (CwmbackupView lists them the same way).
 */
final class ListBackupsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;
	use BackupSupport;

	public function getName(): string { return 'list_proclaim_backups'; }

	public function getDescription(): string
	{
		return 'List the Proclaim backups stored on the server (Proclaim\'s backup folder): file name, [site root] path, size, '
			. 'date, and Proclaim\'s "Files to keep" setting (older ones are deleted when a new backup is made). Use a name with '
			. 'restore_proclaim_backup; make a new one with create_proclaim_backup. Super Users only.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// Backup & Restore is reached from the Admin Center (global core.admin).
		$this->pcRequireSuperUser($actor, 'Listing Proclaim backups');

		$items = [];

		foreach ($this->bkFiles() as $name => $file) {
			// Since 10.7.10 names end in a random part: ..._v10.7.16_<16 hex>.sql(.zip).
			preg_match('/_v(\d+\.\d+\.\d+)(?:_[0-9a-f]+)?\.sql/i', $name, $m);

			$items[] = [
				'file'             => $name,
				'path'             => $this->mtRelative($file['path']),
				'size_bytes'       => $file['size'],
				'modified'         => $file['modified'],
				'compressed'       => str_ends_with(strtolower($name), '.zip'),
				'proclaim_version' => $m[1] ?? null,
			];
		}

		return ToolResult::json([
			'folder'        => '[site root]/media/com_proclaim/backup',
			'count'         => \count($items),
			'files_to_keep' => $this->bkKeep(),
			'backups'       => $items,
		]);
	}
}
