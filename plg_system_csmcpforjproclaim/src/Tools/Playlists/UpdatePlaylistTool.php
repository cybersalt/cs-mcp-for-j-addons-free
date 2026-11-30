<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\UpdateRecordBase;
use Joomla\CMS\User\User;

final class UpdatePlaylistTool extends UpdateRecordBase
{
	use PlaylistToolTrait;

	public function getName(): string { return 'update_proclaim_playlist'; }

	protected function type(): string { return 'playlist'; }

	protected function extraDescription(): string
	{
		return ' default_settings is a patch like params. A title or description edited here is kept by later syncs, and sent to the platform '
			. 'by push_proclaim_playlist when writeback_enabled is on. Nothing changes on the platform on save.';
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->plDecorate(parent::decorateItem($shape, $row, $actor), $row);
	}
}
