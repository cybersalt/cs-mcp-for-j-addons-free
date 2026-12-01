<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmmediafilesHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\MediaFileSupportTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\DeleteRecordBase;
use Joomla\CMS\User\User;

/**
 * CwmmessageTable::delete() takes the message's scripture, teacher and topic
 * links, its image folder, and every media file of the message with it; each
 * media file's own delete removes its caption files and, on a server with
 * "delete files" on, the physical file too, unless the request says
 * delete_physical_files=0. Proclaim's list screen asks first
 * (CwmmessagesController::checkDeleteFiles()); so does this tool.
 */
final class DeleteMessageTool extends DeleteRecordBase
{
	use MessageSupportTrait;
	use MediaFileSupportTrait;

	public function getName(): string { return 'delete_proclaim_message'; }

	protected function type(): string { return 'message'; }

	protected function extraDescription(): string
	{
		return ' Proclaim deletes the message\'s media files with it (and their caption files), its scripture, teacher and '
			. 'topic links and its image folder. When a media file sits on a server set to delete files, the physical file '
			. 'is deleted too, unless delete_physical_files is false: the tool refuses and lists those files until you say '
			. 'which, as Proclaim\'s delete dialog does. The result says whether each local file is still on disk afterwards '
			. '(the server addon deletes on a best-effort basis).';
	}

	public function getInputSchema(): array
	{
		$schema = parent::getInputSchema();
		$schema['properties']['delete_physical_files'] = ['type' => 'boolean', 'description' => 'Required when media files are on a delete-enabled server: true deletes those files from the server too, false keeps them.'];

		return $schema;
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$id    = (int) ($arguments['id'] ?? 0);
		$files = [];
		$media = 0;

		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$row = $id > 0 ? $this->pcRow('#__bsms_studies', $id) : null;

		// The base repeats these; here they keep the file list from anyone who could not delete the record.
		if ($row !== null) {
			$this->pcRequireCampusAccess($actor, $row, 'Message ' . $id);
			$this->pcRequireDelete($actor, 'message', '#__bsms_studies', $id, 'message');

			// CwmmessageTable::delete() takes every media file of the message with it, so each needs the same rights.
			$mediaRows = $this->db->setQuery(
				$this->db->getQuery(true)
					->select($this->db->quoteName(['id', 'access']))
					->from($this->db->quoteName('#__bsms_mediafiles'))
					->where($this->db->quoteName('study_id') . ' = ' . $id)
			)->loadAssocList() ?: [];

			foreach ($mediaRows as $mediaRow) {
				$this->pcRequireCampusAccess($actor, $mediaRow, 'Media file ' . (int) $mediaRow['id'] . ' of this message');
				$this->pcRequireDelete($actor, 'mediafile', '#__bsms_mediafiles', (int) $mediaRow['id'], 'media file');
			}

			$files = CwmmediafilesHelper::findFilesForDelete($this->db, [$id], 'study_id');
			$media = (int) $this->db->setQuery(
				$this->db->getQuery(true)
					->select('COUNT(*)')
					->from($this->db->quoteName('#__bsms_mediafiles'))
					->where($this->db->quoteName('study_id') . ' = ' . $id)
			)->loadResult();

			if ($files !== [] && !\is_bool($arguments['delete_physical_files'] ?? null)) {
				throw new \InvalidArgumentException('Message ' . $id . ' has ' . \count($files) . ' media file(s) on a server set to delete files: '
					. json_encode($files, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
					. '. Pass delete_physical_files: true to delete them from the server too, or false to keep them. Nothing was deleted.');
			}

			if (($arguments['delete_physical_files'] ?? false) === true) {
				foreach ($files as $file) {
					$this->mfRequireSafeFilename((string) ($file['filename'] ?? ''), 'A stored media file', true);
				}
			}
		}

		// Read by CwmmediafileTable::deletePhysicalFile() (default 1).
		$this->app()->getInput()->set('delete_physical_files', ($arguments['delete_physical_files'] ?? true) ? 1 : 0);

		$result = parent::run($arguments, $actor);

		return $this->msgWithExtra($result, [
			'media_files_deleted'             => $media,
			'physical_files'                  => $this->mfMarkStillOnDisk($files),
			'physical_file_deletion_requested' => $files !== [] && ($arguments['delete_physical_files'] ?? false) === true,
		]);
	}
}
