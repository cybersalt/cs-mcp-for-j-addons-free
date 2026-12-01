<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmmediafilesHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\DeleteRecordBase;
use Joomla\CMS\User\User;

/**
 * CwmmediafileTable::delete(): the physical file on a delete-enabled server
 * (unless delete_physical_files=0), an upcoming live broadcast the record
 * created, its local caption files and its playlist links. Proclaim's list
 * screen asks first (CwmmediafilesController::checkDeleteFiles()); so does this.
 */
final class DeleteMediaFileTool extends DeleteRecordBase
{
	use MediaFileSupportTrait;

	public function getName(): string { return 'delete_proclaim_media_file'; }

	protected function type(): string { return 'mediafile'; }

	protected function extraDescription(): string
	{
		return ' Proclaim also deletes its local caption files, its playlist links and an upcoming live broadcast it '
			. 'created. On a server set to delete files, the physical file goes too unless delete_physical_files is false: '
			. 'the tool refuses and names the file until you say which, as Proclaim\'s delete dialog does. The result says '
			. 'whether a local file is still on disk afterwards (the server addon deletes on a best-effort basis).';
	}

	public function getInputSchema(): array
	{
		$schema = parent::getInputSchema();
		$schema['properties']['delete_physical_files'] = ['type' => 'boolean', 'description' => 'Required when the file is on a delete-enabled server: true deletes it from the server too, false keeps it.'];

		return $schema;
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$id    = (int) ($arguments['id'] ?? 0);
		$files = [];

		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$row = $id > 0 ? $this->pcRow('#__bsms_mediafiles', $id) : null;

		// The base repeats these; here they keep the file list from anyone who could not delete the record.
		if ($row !== null) {
			$this->pcRequireCampusAccess($actor, $row, 'Media file ' . $id);
			$this->pcRequireDelete($actor, 'mediafile', '#__bsms_mediafiles', $id, 'media file');
			$files = CwmmediafilesHelper::findFilesForDelete($this->db, [$id], 'id');

			if ($files !== [] && !\is_bool($arguments['delete_physical_files'] ?? null)) {
				throw new \InvalidArgumentException('Media file ' . $id . ' is on a server set to delete files: '
					. json_encode($files, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
					. '. Pass delete_physical_files: true to delete it from the server too, or false to keep it. Nothing was deleted.');
			}

			if (($arguments['delete_physical_files'] ?? false) === true) {
				foreach ($files as $file) {
					$this->mfRequireSafeFilename((string) ($file['filename'] ?? ''), 'The stored file', true);
				}
			}
		}

		$this->app()->getInput()->set('delete_physical_files', ($arguments['delete_physical_files'] ?? true) ? 1 : 0);

		$result = parent::run($arguments, $actor);
		$data   = $result->isError ? null : json_decode((string) ($result->content[0]['text'] ?? ''), true);

		if (!\is_array($data)) {
			return $result;
		}

		$data['physical_files']                   = $this->mfMarkStillOnDisk($files);
		$data['physical_file_deletion_requested'] = $files !== [] && ($arguments['delete_physical_files'] ?? false) === true;

		return ToolResult::json($data);
	}
}
