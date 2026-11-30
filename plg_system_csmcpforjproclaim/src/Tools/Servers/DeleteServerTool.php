<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\DeleteRecordBase;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

final class DeleteServerTool extends DeleteRecordBase
{
	public function getName(): string { return 'delete_proclaim_server'; }

	protected function type(): string { return 'server'; }

	protected function extraDescription(): string
	{
		return ' Refused while media files still use the server: move them first (update_proclaim_media_file, or migrate_proclaim_legacy_servers for a legacy server).';
	}

	/**
	 * CwmserverModel::save() refuses to unpublish or trash a server its media
	 * files still use (JBS_SVR_CAN_NOT_DELETE); deleting it would leave them
	 * pointing at nothing, so the same rule applies here.
	 */
	protected function beforeDelete(array $row, User $actor): void
	{
		$id    = (int) $row['id'];
		$count = (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select('COUNT(*)')
				->from($this->db->quoteName('#__bsms_mediafiles'))
				->where($this->db->quoteName('server_id') . ' = :id')
				->bind(':id', $id, ParameterType::INTEGER)
		)->loadResult();

		if ($count > 0) {
			throw new \RuntimeException('Server ' . $id . ' is still used by ' . $count . ' media file(s). Move them to another server first '
				. '(list_proclaim_media_files, then update_proclaim_media_file with a new server_id). Nothing was deleted.');
		}
	}
}
