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
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Playlist specifics: the form's default_settings field group (defaults given
 * to videos the sync imports), the playlist-capable server rule of the form's
 * server field (ServerList capability="playlists"), and the playlist's items
 * (#__bsms_playlist_items, what CwmplaylistSyncHelper reconciles).
 */
trait PlaylistToolTrait
{
	/** The form names default_settings.* fields; the caller passes default_settings as one object. */
	protected function formFieldNames(object $model): array
	{
		$names   = parent::formFieldNames($model);
		$names[] = 'default_settings';

		return $names;
	}

	/** default_settings is a patch on the stored JSON, like params. */
	protected function preprocessData(array $data, ?array $row, User $actor): array
	{
		// params is NOT NULL without a default and the form has no params field,
		// so a new row needs one (strict SQL mode refuses the INSERT otherwise).
		if ($row === null && !\array_key_exists('params', $data)) {
			$data['params'] = [];
		}

		if (\array_key_exists('default_settings', $data)) {
			$value = $data['default_settings'];

			if (\is_array($value)) {
				$data['default_settings'] = $this->mergeJsonPatch($row['default_settings'] ?? '', $value);
			} elseif ($value === null) {
				// A playlist saved without default settings stores NULL; an update that leaves them out keeps none.
				$data['default_settings'] = [];
			} elseif (\is_string($value)) {
				$decoded                  = $value !== '' ? json_decode($value, true) : [];
				$data['default_settings'] = \is_array($decoded) ? $decoded : [];
			} else {
				throw new \InvalidArgumentException('default_settings must be an object (default_published, default_teacher_id, default_description). Nothing was saved.');
			}
		}

		return $data;
	}

	protected function checkData(array $data, ?array $row, User $actor): void
	{
		$serverId = (int) ($data['server_id'] ?? 0);

		if ($serverId <= 0 || ($row !== null && $serverId === (int) $row['server_id'])) {
			return;
		}

		$server = $this->pcRow('#__bsms_servers', $serverId);

		try {
			$capable = $server !== null && CWMAddon::getInstance((string) $server['type'])->supportsPlaylists();
		} catch (\Throwable) {
			$capable = false;
		}

		if (!$capable) {
			throw new \InvalidArgumentException('server_id ' . $serverId . ' is not a server that can hold playlists (YouTube and Vimeo can). Nothing was saved.');
		}

		$this->pcRequireCampusAccess($actor, $server, 'Server ' . $serverId);
	}

	protected function afterValidate(array $valid, array $data, ?array $row, User $actor): array
	{
		if (\is_array($data['default_settings'] ?? null)) {
			$valid['default_settings'] = array_replace($data['default_settings'], \is_array($valid['default_settings'] ?? null) ? $valid['default_settings'] : []);
		}

		return $valid;
	}

	protected function plDecorate(array $shape, array $row): array
	{
		$id = (int) $row['id'];

		if (isset($shape['default_settings']) && \is_string($shape['default_settings'])) {
			$decoded                   = json_decode($shape['default_settings'], true);
			$shape['default_settings'] = \is_array($decoded) ? $decoded : [];
		}

		$server = (int) $row['server_id'] > 0 ? $this->pcRow('#__bsms_servers', (int) $row['server_id']) : null;

		$shape['server'] = $server !== null ? ['id' => (int) $server['id'], 'name' => (string) $server['server_name'], 'type' => (string) $server['type']] : null;

		if ((int) ($row['series_id'] ?? 0) > 0) {
			$series          = $this->pcRow('#__bsms_series', (int) $row['series_id']);
			$shape['series'] = $series !== null ? ['id' => (int) $series['id'], 'title' => (string) $series['series_text']] : null;
		}

		$items = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName(['remote_video_id', 'title', 'mediafile_id', 'position', 'source']))
				->from($this->db->quoteName('#__bsms_playlist_items'))
				->where($this->db->quoteName('playlist_id') . ' = :id')
				->bind(':id', $id, ParameterType::INTEGER)
				->order($this->db->quoteName('position'))
		)->loadAssocList() ?: [];

		$shape['item_count']      = \count($items);
		$shape['items_unmatched'] = \count(array_filter($items, static fn (array $i): bool => empty($i['mediafile_id'])));
		$shape['items']           = array_map(static fn (array $i): array => [
			'remote_video_id' => (string) $i['remote_video_id'],
			'title'           => (string) $i['title'],
			'mediafile_id'    => $i['mediafile_id'] !== null ? (int) $i['mediafile_id'] : null,
			'position'        => (int) $i['position'],
			'source'          => (string) $i['source'],
		], \array_slice($items, 0, 200));

		return $shape;
	}
}
