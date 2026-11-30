<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\ListRecordsBase;
use Joomla\CMS\User\User;

final class ListPlaylistsTool extends ListRecordsBase
{
	public function getName(): string { return 'list_proclaim_playlists'; }

	protected function type(): string { return 'playlist'; }

	protected function extraDescription(): string
	{
		return ' Filter by server_id or series_id (the filters Proclaim\'s REST API offers).';
	}

	protected function extraProperties(): array
	{
		return [
			'server_id' => ['type' => 'integer', 'description' => 'Only playlists of this server.'],
			'series_id' => ['type' => 'integer', 'description' => 'Only playlists linked to this series.'],
		];
	}

	protected function applyExtraFilters(object $model, array $arguments, User $actor): void
	{
		if (!empty($arguments['server_id'])) {
			$model->setState('filter.server_id', (int) $arguments['server_id']);
		}

		if (isset($arguments['series_id'])) {
			$model->setState('filter.series_id', (int) $arguments['series_id']);
		}

		// CwmplaylistsModel reads filter.published as one number (or '' for
		// published + unpublished); the list of states the base sets for users
		// without Access Administration Interface would filter nothing.
		$published = $model->getState('filter.published');

		if (\is_array($published)) {
			$model->setState('filter.published', \in_array(2, $published, true) && !\in_array(1, $published, true) ? '2' : '1');
		}
	}
}
