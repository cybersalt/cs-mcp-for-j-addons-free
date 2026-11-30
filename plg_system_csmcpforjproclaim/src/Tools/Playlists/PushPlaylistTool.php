<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmplaylistSyncHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\ServerToolTrait;
use Joomla\CMS\User\User;

/**
 * CwmplaylistsController::pushpreview() / push() (runPush()):
 * CwmplaylistSyncHelper::import($serverId, false, true, $dryRun). Only
 * playlists with write-back on are pushed. The controller asks core.edit on
 * com_proclaim. Both runs first refresh the already-imported playlists from
 * the platform (discoverNew = false), so even the preview updates local rows;
 * only the push writes to the platform.
 */
final class PushPlaylistTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ServerToolTrait;

	public function getName(): string { return 'push_proclaim_playlist'; }

	public function getDescription(): string
	{
		return 'Send local playlist changes back to YouTube (or another platform with playlist write-back), as the Playlists screen\'s '
			. 'Push buttons do. Only playlists with writeback_enabled are pushed: a title or description edited in Proclaim, videos the '
			. 'playlist\'s series says belong in it (added), and videos that no longer belong (removed from the platform playlist). Without '
			. 'confirm (the default) it is Proclaim\'s preview: it lists what would be pushed without writing to the platform (it still '
			. 'refreshes the imported playlists from the platform, as Proclaim\'s preview does). With confirm: true it pushes. Needs Edit on '
			. 'Proclaim, YouTube OAuth on the server, and spends quota (50 units per change). server_id for one server, or all.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'server_id' => ['type' => 'integer', 'description' => 'One server; omit for all playlist-capable servers.'],
				'confirm'   => ['type' => 'boolean', 'description' => 'true pushes to the platform; otherwise preview.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		if (!$actor->authorise('core.edit', 'com_proclaim')) {
			throw new \RuntimeException('Permission denied: pushing playlists needs Edit on Proclaim (Options → Permissions), as Proclaim\'s push buttons do.');
		}

		$serverId = (int) ($arguments['server_id'] ?? 0);

		if ($serverId > 0) {
			$row = $this->svServerRow($serverId, $actor);

			if (!($this->svAddon((string) $row['type'])?->supportsPlaylists())) {
				throw new \InvalidArgumentException('A ' . $row['type'] . ' server cannot hold playlists.');
			}
		}

		$dryRun = ($arguments['confirm'] ?? false) !== true;
		$before = $this->snapshot();
		$level  = ob_get_level();
		ob_start();

		try {
			$stats = $this->svScrub(CwmplaylistSyncHelper::import($serverId, false, true, $dryRun));
		} catch (\Throwable $e) {
			// Google's client puts the API key in the URL it quotes.
			throw new \RuntimeException('The playlist ' . ($dryRun ? 'preview' : 'push') . ' failed: ' . $this->svScrub($e->getMessage()));
		} finally {
			while (ob_get_level() > $level) {
				ob_end_clean();
			}
		}

		foreach ($this->snapshot() as $id => $row) {
			if (isset($before[$id]) && $before[$id] !== $row) {
				$this->pcLog('UPDATED', (string) $row['title'], 'playlist', (int) $id);
			}
		}

		$out = [
			'preview'    => $dryRun,
			'servers'    => $stats['servers'],
			'refreshed'  => ['playlists_updated' => $stats['playlistsUpdated'], 'playlists_skipped' => $stats['playlistsSkipped']],
			'conflicts'  => $stats['conflicts'],
			'errors'     => array_merge($stats['pushErrors'], $stats['errors']),
		];

		if ($dryRun) {
			$out['would_push'] = [
				'titles'          => $stats['titlesWouldPush'],
				'descriptions'    => $stats['descriptionsWouldPush'],
				'videos_to_add'   => $stats['membershipsWouldPush'],
				'videos_to_remove'=> $stats['membershipsWouldRemove'],
			];
			$out['next'] = 'Call again with confirm: true to push these to the platform.';
		} else {
			$out['pushed'] = [
				'titles'         => $stats['titlesPushed'],
				'descriptions'   => $stats['descriptionsPushed'],
				'videos_added'   => $stats['membershipsPushed'],
				'videos_removed' => $stats['membershipsRemoved'],
			];
		}

		return ToolResult::json(['ok' => $out['errors'] === []] + $out);
	}

	private function snapshot(): array
	{
		return $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName(['id', 'title', 'description', 'last_sync', 'modified']))
				->from($this->db->quoteName('#__bsms_playlists'))
		)->loadAssocList('id') ?: [];
	}
}
