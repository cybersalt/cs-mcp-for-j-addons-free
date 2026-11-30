<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Addons\CWMAddon;
use CWM\Component\Proclaim\Administrator\Helper\CwmplaylistSyncHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\ServerToolTrait;
use Joomla\CMS\User\User;

/**
 * CwmplaylistsController::import(): CwmplaylistSyncHelper::import($serverId),
 * which creates or refreshes a Proclaim playlist per channel playlist and links
 * its videos to the media files that already hold them. The controller asks
 * core.create on com_proclaim. It writes no action-log entry; one per playlist
 * created or changed is written here.
 */
final class ImportPlaylistTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ServerToolTrait;

	public function getName(): string { return 'import_proclaim_playlist'; }

	public function getDescription(): string
	{
		return 'Import the playlists of a YouTube (or other playlist-capable) server\'s channel into Proclaim, as the Playlists screen\'s '
			. '"Import from YouTube" button does: each channel playlist becomes (or refreshes) a Proclaim playlist, and its videos are linked '
			. 'to the media files that already hold them (nothing new is created in the media library). A playlist edited locally since the '
			. 'last sync keeps the local title/description and is reported as a conflict; playlists with sync off are skipped. server_id for '
			. 'one server, or leave it out for every published playlist-capable server. Returns created, updated, matched and unmatched '
			. 'counts, conflicts and errors. Needs Create on Proclaim. Contacts the platform and spends YouTube quota.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['server_id' => ['type' => 'integer', 'description' => 'One server; omit for all playlist-capable servers.']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		if (!$actor->authorise('core.create', 'com_proclaim')) {
			throw new \RuntimeException('Permission denied: importing playlists needs Create on Proclaim (Options → Permissions), as Proclaim\'s import button does.');
		}

		$serverId = (int) ($arguments['server_id'] ?? 0);

		if ($serverId > 0) {
			$row = $this->svServerRow($serverId, $actor);

			if (!($this->svAddon((string) $row['type'])?->supportsPlaylists())) {
				throw new \InvalidArgumentException('A ' . $row['type'] . ' server cannot hold playlists. Playlist-capable servers: '
					. implode(', ', array_map(static fn (array $s): string => $s['id'] . ' (' . $s['type'] . ')', CWMAddon::getPlaylistCapableServers())) . '.');
			}
		}

		$before = $this->plSnapshot();
		$stats  = $this->runSync($serverId);

		$this->logChanges($before, $this->plSnapshot());

		return ToolResult::json([
			'ok'                => $stats['errors'] === [],
			'servers'           => $stats['servers'],
			'playlists_created' => $stats['playlistsCreated'],
			'playlists_updated' => $stats['playlistsUpdated'],
			'playlists_skipped' => $stats['playlistsSkipped'],
			'videos_matched'    => $stats['itemsMatched'],
			'videos_unmatched'  => $stats['itemsUnmatched'],
			'conflicts'         => $stats['conflicts'],
			'errors'            => $stats['errors'],
			'next'              => 'list_proclaim_playlists shows them; get_proclaim_playlist shows a playlist\'s videos.',
		]);
	}

	/** CwmplaylistSyncHelper::import() with vendor output kept out of the JSON answer. */
	private function runSync(int $serverId): array
	{
		$level = ob_get_level();
		ob_start();

		try {
			return $this->svScrub(CwmplaylistSyncHelper::import($serverId));
		} catch (\Throwable $e) {
			// Google's client puts the API key in the URL it quotes.
			throw new \RuntimeException('The playlist import failed: ' . $this->svScrub($e->getMessage()));
		} finally {
			while (ob_get_level() > $level) {
				ob_end_clean();
			}
		}
	}

	/** id => [title, last_sync, modified] of every playlist. */
	private function plSnapshot(): array
	{
		$rows = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName(['id', 'title', 'last_sync', 'modified']))
				->from($this->db->quoteName('#__bsms_playlists'))
		)->loadAssocList('id') ?: [];

		return $rows;
	}

	private function logChanges(array $before, array $after): void
	{
		foreach ($after as $id => $row) {
			if (!isset($before[$id])) {
				$this->pcLog('ADDED', (string) $row['title'], 'playlist', (int) $id);
			} elseif ($before[$id] !== $row) {
				$this->pcLog('UPDATED', (string) $row['title'], 'playlist', (int) $id);
			}
		}
	}
}
