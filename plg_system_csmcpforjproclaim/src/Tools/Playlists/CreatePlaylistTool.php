<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\CreateRecordBase;
use Joomla\CMS\User\User;

final class CreatePlaylistTool extends CreateRecordBase
{
	use PlaylistToolTrait;

	public function getName(): string { return 'create_proclaim_playlist'; }

	protected function type(): string { return 'playlist'; }

	protected function extraDescription(): string
	{
		return ' server_id must be a server that can hold playlists (YouTube, Vimeo). default_settings is an object of defaults for videos the '
			. 'sync imports (default_published, default_teacher_id, default_description). Saving changes nothing on the platform; '
			. 'import_proclaim_playlist pulls the channel\'s playlists, push_proclaim_playlist sends local changes.';
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->plDecorate(parent::decorateItem($shape, $row, $actor), $row);
	}
}
