<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\DeleteRecordBase;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Proclaim 10.7.9 deletes the playlist row but not its #__bsms_playlist_items
 * (nothing in Proclaim removes them), which leaves video rows pointing at a
 * playlist that no longer exists. They are removed here once the playlist is
 * really gone.
 */
final class DeletePlaylistTool extends DeleteRecordBase
{
	public function getName(): string { return 'delete_proclaim_playlist'; }

	protected function type(): string { return 'playlist'; }

	protected function extraDescription(): string
	{
		return ' Its video list in Proclaim goes with it; nothing is deleted on the platform.';
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$result = parent::run($arguments, $actor);
		$id     = (int) ($arguments['id'] ?? 0);

		if (!$result->isError && $id > 0 && $this->pcRow('#__bsms_playlists', $id) === null) {
			$this->db->setQuery(
				$this->db->getQuery(true)
					->delete($this->db->quoteName('#__bsms_playlist_items'))
					->where($this->db->quoteName('playlist_id') . ' = :id')
					->bind(':id', $id, ParameterType::INTEGER)
			)->execute();
		}

		return $result;
	}
}
