<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\GetRecordBase;
use Joomla\CMS\User\User;

final class GetPlaylistTool extends GetRecordBase
{
	use PlaylistToolTrait;

	public function getName(): string { return 'get_proclaim_playlist'; }

	protected function type(): string { return 'playlist'; }

	protected function extraDescription(): string
	{
		return ', plus its server and series and its videos (remote video id, title, the matching media file or null when the library has '
			. 'none yet, position, whether it came from the platform or a manual assignment). Next: push_proclaim_playlist, import_proclaim_playlist';
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->plDecorate(parent::decorateItem($shape, $row, $actor), $row);
	}
}
