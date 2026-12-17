<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * The read-only server add-on actions behind CwmserverController::addonAjax()
 * (CWMAddon::getAjaxActions(), dispatched by CWMAddon::handleAjaxAction()):
 * browsing a channel's videos, playlists, live and upcoming streams, folders
 * and projects, a video's live status or metadata, a YouTube video's chapters
 * and caption tracks. Proclaim asks core.manage for addonAjax and, since
 * 10.7.16, the permission each action declares (svRequireActionScope()); the
 * server's (or media file's) campus is checked too. The writing actions have their own
 * tools: testApi → test_proclaim_server_connection, fetchStats →
 * sync_proclaim_platform_stats, disconnectOAuth → disconnect_proclaim_youtube,
 * downloadCaption → download_proclaim_youtube_caption.
 */
final class QueryServerPlatformTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ServerToolTrait;

	/** Action => the request keys it reads. */
	private const ACTIONS = [
		'fetchChannelVideos'       => ['page_token', 'max_results'],
		'searchChannelVideos'      => ['query', 'page_token', 'max_results', 'phrase_match', 'scope_channel'],
		'fetchChannelPlaylists'    => [],
		'fetchPlaylistVideos'      => ['playlist_id', 'page_token', 'max_results'],
		'fetchRemotePlaylists'     => [],
		'fetchRemotePlaylistItems' => ['playlist_id', 'page_token', 'max_results'],
		'fetchLiveVideos'          => ['event_type', 'page_token', 'max_results'],
		'fetchUpcoming'            => [],
		'getVideoStatus'           => ['video_id'],
		'getMetadata'              => ['video_id', 'media_hash'],
		'fetchVideos'              => ['query', 'folder_id', 'project_id', 'name', 'page'],
		'fetchFolders'             => [],
		'fetchProjects'            => [],
		'importChapters'           => ['media_id'],
		'listCaptions'             => ['media_id'],
	];

	/** Actions that work on one media file (the server is the media file's). */
	private const MEDIA_ACTIONS = ['importChapters', 'listCaptions'];

	public function getName(): string { return 'query_proclaim_server_platform'; }

	public function getDescription(): string
	{
		return 'Ask a server\'s platform for data through Proclaim\'s server add-on, as the pickers on Proclaim\'s forms do. YouTube: '
			. 'fetchChannelVideos, searchChannelVideos (query; costs 100 quota units), fetchChannelPlaylists, fetchPlaylistVideos / '
			. 'fetchRemotePlaylistItems (playlist_id), fetchRemotePlaylists, fetchLiveVideos (event_type live|upcoming|completed), '
			. 'fetchUpcoming, getVideoStatus (video_id), importChapters and listCaptions (media_id: reads that media file\'s video; '
			. 'importChapters returns the chapters parsed from its YouTube description without saving them; listCaptions needs OAuth). '
			. 'Vimeo: fetchVideos (query, folder_id, page), fetchFolders, fetchRemotePlaylists, fetchRemotePlaylistItems, getMetadata '
			. '(video_id). Wistia: fetchVideos (project_id, name, page), fetchProjects, getMetadata (media_hash). Resi: getMetadata '
			. '(video_id). get_proclaim_server lists a server\'s actions (platform_actions). Returns the add-on\'s answer (success, items, '
			. 'next page token or error). Reads only; contacts the platform and spends YouTube quota.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'action'        => ['type' => 'string', 'enum' => array_keys(self::ACTIONS)],
				'server_id'     => ['type' => 'integer', 'description' => 'Server id (not needed for importChapters/listCaptions).'],
				'media_id'      => ['type' => 'integer', 'description' => 'Media file id, for importChapters and listCaptions.'],
				'query'         => ['type' => 'string'],
				'playlist_id'   => ['type' => 'string', 'description' => 'Remote playlist id.'],
				'video_id'      => ['type' => 'string', 'description' => 'Remote video id.'],
				'media_hash'    => ['type' => 'string', 'description' => 'Wistia media hash.'],
				'folder_id'     => ['type' => 'string', 'description' => 'Vimeo folder id.'],
				'project_id'    => ['type' => 'integer', 'description' => 'Wistia project id.'],
				'name'          => ['type' => 'string', 'description' => 'Wistia name filter.'],
				'event_type'    => ['type' => 'string', 'enum' => ['live', 'upcoming', 'completed']],
				'page_token'    => ['type' => 'string'],
				'page'          => ['type' => 'integer', 'minimum' => 1],
				'max_results'   => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
				'phrase_match'  => ['type' => 'boolean', 'description' => 'searchChannelVideos: exact phrase.'],
				'scope_channel' => ['type' => 'boolean', 'description' => 'searchChannelVideos: only this server\'s channel (default true).'],
			],
			'required'             => ['action'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		// Not read-only: each call is counted against the server's daily YouTube API quota (CwmyoutubeQuota::recordUsage).
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$action = (string) ($arguments['action'] ?? '');

		if (!isset(self::ACTIONS[$action])) {
			throw new \InvalidArgumentException('action must be one of: ' . implode(', ', array_keys(self::ACTIONS)) . '.');
		}

		$serverId = (int) ($arguments['server_id'] ?? 0);
		$input    = [];

		if (\in_array($action, self::MEDIA_ACTIONS, true)) {
			$mediaId = $this->requirePositiveInt($arguments, 'media_id');
			$media   = $this->pcRow('#__bsms_mediafiles', $mediaId);

			if ($media === null) {
				throw new \InvalidArgumentException('No Proclaim media file with id ' . $mediaId . '.');
			}

			$this->pcRequireCampusAccess($actor, $media, 'Media file ' . $mediaId);

			if ($serverId > 0 && $serverId !== (int) $media['server_id']) {
				throw new \InvalidArgumentException('Media file ' . $mediaId . ' is on server ' . (int) $media['server_id'] . ', not ' . $serverId . '. Leave server_id out.');
			}

			$serverId         = (int) $media['server_id'];
			$input['media_id'] = $mediaId;
		} elseif ($serverId <= 0) {
			throw new \InvalidArgumentException('server_id is required for ' . $action . '.');
		}

		$row   = $this->svServerRow($serverId, $actor);
		$type  = strtolower((string) $row['type']);
		$addon = $this->svAddon($type);

		if ($addon === null || !\in_array($action, $addon->getAjaxActions(), true)) {
			$offered = $addon !== null ? array_values(array_intersect($addon->getAjaxActions(), array_keys(self::ACTIONS))) : [];

			throw new \InvalidArgumentException('A ' . $type . ' server does not offer ' . $action . '. '
				. ($offered !== [] ? 'It offers: ' . implode(', ', $offered) . '.' : 'It has no platform actions.'));
		}

		$this->svRequireActionScope($actor, $addon, $action, $row, isset($input['media_id']) ? ($media ?? null) : null);

		$input['server_id'] = $serverId;

		foreach (self::ACTIONS[$action] as $key) {
			if (\array_key_exists($key, $arguments) && $key !== 'media_id') {
				$value       = $arguments[$key];
				$input[$key] = \is_bool($value) ? (int) $value : $value;
			}
		}

		if (isset($input['max_results'])) {
			$input['max_results'] = max(1, min(50, (int) $input['max_results']));
		}

		$result = $this->svRunAction($addon, $action, $input);

		return ToolResult::json(['server_id' => $serverId, 'type' => $type, 'action' => $action, 'success' => !empty($result['success'])] + $result, empty($result['success']) && isset($result['error']) && \count($result) <= 2);
	}
}
