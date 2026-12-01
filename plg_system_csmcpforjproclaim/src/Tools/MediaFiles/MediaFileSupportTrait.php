<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmcaptionValidator;
use CWM\Component\Proclaim\Administrator\Helper\CwmplaylistSyncHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmprotectedMove;
use CWM\Component\Proclaim\Administrator\Helper\CwmprotectedStorage;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * What the media file tools share: Proclaim's media-file edit rule, the
 * params write CwmmediafileController::saveChapters() uses, and the caption
 * folder rules of uploadVttXHR() / downloadCaption().
 */
trait MediaFileSupportTrait
{
	/** The caller's own playlist_id, or the current memberships (see mfPreprocess()). */
	private ?array $mfPlaylists = null;

	/** One media file, with Proclaim's campus check (MultiCampusAccessTrait). */
	protected function mfLoad(int $id, User $actor): array
	{
		$row = $this->pcRow('#__bsms_mediafiles', $id);

		if ($row === null) {
			throw new \InvalidArgumentException('No Proclaim media file with id ' . $id . '.');
		}

		$this->pcRequireCampusAccess($actor, $row, 'Media file ' . $id);

		return $row;
	}

	/**
	 * CwmmediafileController::allowEdit(): campus, then core.edit on the
	 * section (or the record's own asset). Media files have no Edit Own there.
	 */
	protected function mfRequireEdit(User $actor, array $row, string $what = 'changing this media file'): void
	{
		if (!$actor->authorise('core.edit', $this->pcSectionAsset('mediafile', '#__bsms_mediafiles', (int) $row['id']))) {
			throw new \RuntimeException('Permission denied: ' . $what . ' needs Edit on Proclaim\'s media file permissions.');
		}
	}

	/**
	 * Write a media file's params the way saveChapters() does (lines 624-653):
	 * the table's bind + check + store, refused while someone else has it
	 * checked out, then one action-log entry titled with the file name.
	 */
	protected function mfStoreParams(int $id, Registry $params, User $actor): void
	{
		$table = $this->pcModel('Cwmmediafile')->getTable();

		if (!$table->load($id)) {
			throw new \InvalidArgumentException('No Proclaim media file with id ' . $id . '.');
		}

		if ($table->isCheckedOut((int) $actor->id)) {
			throw new \RuntimeException('Media file ' . $id . ' is checked out (being edited) by user ' . (int) $table->checked_out
				. '. Ask them to close it, or check it in from Proclaim\'s list screen, then try again. Nothing was changed.');
		}

		if (!$table->bind(['id' => $id, 'params' => $params->toString()]) || !$table->check() || !$table->store()) {
			throw new \RuntimeException('Proclaim could not save media file ' . $id . ': ' . ($table->getError() ?: 'no reason given') . '. Nothing was changed.');
		}

		$this->pcLog('UPDATED', (string) $params->get('filename', '#' . $id), 'mediafile', $id);
	}

	protected function mfParams(array $row): Registry
	{
		return new Registry($row['params'] ?: '{}');
	}

	/**
	 * MediaController::preprocessSaveData(): podcast_id as a list, and the
	 * createdate pre-shifted against the form's user_utc filter so what is sent
	 * is what is stored. Plus: an update that leaves playlist_id out keeps the
	 * file's playlists. CwmmediafileModel::save() reads a missing playlist_id
	 * as "none" and would drop every manual playlist assignment.
	 */
	protected function mfPreprocess(array $data, ?array $row, User $actor): array
	{
		if (isset($data['podcast_id']) && \is_string($data['podcast_id'])) {
			$data['podcast_id'] = $data['podcast_id'] === '' ? [] : explode(',', $data['podcast_id']);
		}

		if (!empty($data['createdate']) && (int) $data['createdate'] > 0) {
			$offset = $actor->getParam('timezone', $this->app()->get('offset'));

			if ($offset) {
				$asUtc = new Date((string) $data['createdate'], 'UTC');
				$asUtc->setTimezone(new \DateTimeZone($offset));
				$data['createdate'] = $asUtc->format('Y-m-d H:i:s', true);
			}
		}

		if ($row === null) {
			// Columns with no default; the form's language list starts with "*".
			if ((string) ($data['language'] ?? '') === '') {
				$data['language'] = '*';
			}

			if (!isset($data['metadata'])) {
				$data['metadata'] = '{}';
			}
		}

		$newName = \is_array($data['params'] ?? null) ? (string) ($data['params']['filename'] ?? '') : '';
		$oldName = $row !== null ? (string) $this->mfParams($row)->get('filename', '') : '';

		if ($newName !== '' && $newName !== $oldName) {
			$this->mfRequireSafeFilename($newName, 'params.filename');
		}

		// Set only by Proclaim's protected-storage move; unprotect moves the file back to it.
		$newPre = \is_array($data['params'] ?? null) ? ($data['params']['preprotect_filename'] ?? null) : null;
		$oldPre = $row !== null ? $this->mfParams($row)->get('preprotect_filename') : null;

		if ($newPre !== null && (string) $newPre !== (string) $oldPre) {
			throw new \InvalidArgumentException('params.preprotect_filename is set by Proclaim when a file is protected and cannot be changed here. '
				. 'Use set_proclaim_media_file_protection to protect or unprotect a file. Nothing was changed.');
		}

		if (\array_key_exists('playlist_id', $data)) {
			$this->mfPlaylists = array_values(array_map('intval', (array) $data['playlist_id']));
		} elseif ($row !== null) {
			$this->mfPlaylists = CwmplaylistSyncHelper::getMediafilePlaylistIds((int) $row['id']);
			$data['playlist_id'] = $this->mfPlaylists;
		} else {
			$this->mfPlaylists = null;
		}

		return $data;
	}

	protected function mfAfterValidate(array $valid): array
	{
		if ($this->mfPlaylists !== null) {
			$valid['playlist_id'] = $this->mfPlaylists;
		}

		return $valid;
	}

	/** Server name/type, message title, file name, protection, chapters, captions, playlists. */
	protected function mfDecorate(array $shape, array $row, User $actor): array
	{
		$db     = $this->db;
		$params = $this->mfParams($row);
		$server = $this->pcRow('#__bsms_servers', (int) $row['server_id']);
		$study  = $this->pcRow('#__bsms_studies', (int) $row['study_id']);

		// Without Access Administration Interface only published and archived messages are visible (as in the REST API).
		if ($study !== null && !$this->pcSeesAllStates($actor) && !\in_array((int) $study['published'], [1, 2], true)) {
			$study = null;
		}

		$shape['server_name']   = $server['server_name'] ?? null;
		$shape['server_type']   = $server['type'] ?? null;
		$shape['message_title'] = $study['studytitle'] ?? null;
		$shape['message_url']   = $study !== null && (int) $study['published'] === 1 ? $this->pcSiteUrl('cwmsermon', (int) $study['id']) : null;
		$shape['filename']      = (string) $params->get('filename', '');
		$shape['podcast_ids']   = array_values(array_filter(array_map('intval', explode(',', (string) $row['podcast_id']))));
		$shape['playlist_ids']  = CwmplaylistSyncHelper::getMediafilePlaylistIds((int) $row['id']);
		$shape['protected']     = $this->mfIsProtected($params);
		$shape['protect_refusal'] = $shape['protected'] ? null : $this->mfProtectRefusal($row, $server, $params);
		$shape['chapters']      = array_values((array) json_decode((string) json_encode($params->get('chapters', [])), true));
		$shape['subtitle_tracks'] = array_values((array) json_decode((string) json_encode($params->get('subtitle_tracks', [])), true));

		return $shape;
	}

	/**
	 * A local media path may only name a media or document file outside Joomla's
	 * code and config folders. Proclaim accepts any path inside the site, and its
	 * download route, protected-storage move and Local delete then act on it
	 * (CwmmediaStreamer::resolveLocalPath, CwmprotectedStorage::moveInto,
	 * CWMAddonLocal::deleteFile only check "inside the site"), so a
	 * filename of configuration.php would publish, move or delete that file.
	 * URLs must be http(s) to a public address; one on the site's own host is
	 * streamed from disk by CwmmediaStreamer, so its path gets the local rules.
	 * $localOnly (physical deletion): only a plain relative path passes.
	 */
	protected function mfRequireSafeFilename(string $filename, string $what, bool $localOnly = false): void
	{
		$name = trim(str_replace('\\', '/', $filename));

		if ($name === '') {
			return;
		}

		$refuse = static function (string $why) use ($what, $filename): never {
			throw new \InvalidArgumentException($what . ' "' . $filename . '" is refused: ' . $why
				. ' Point it at a media or document file in images/ or media/ (or your server\'s media folder), or use an http(s) URL. Nothing was changed.');
		};

		if (str_contains($name, "\0") || preg_match('#%(2e|2f|5c|00)#i', $name) === 1) {
			$refuse('encoded dots, slashes and null bytes are not allowed.');
		}

		if (preg_match('#^([a-z][a-z0-9+.\-]*:)?//#i', $name) === 1) {
			if ($localOnly) {
				$refuse('only a file on this server can be deleted, and this is a URL.');
			}

			$name = $this->mfLocalPathOfUrl($name, $refuse);

			if ($name === null) {
				return;
			}
		}

		if (preg_match('#^[a-z]:/#i', $name) === 1) {
			$refuse('use a path relative to the site root.');
		}

		$segments = array_values(array_filter(explode('/', $name), static fn (string $s): bool => $s !== '' && $s !== '.'));

		foreach ($segments as $segment) {
			if ($segment === '..' || str_starts_with($segment, '.')) {
				$refuse('".." and hidden files or folders are not allowed.');
			}
		}

		if ($segments === []) {
			$refuse('it names no file.');
		}

		$blockedRoots = ['administrator', 'api', 'bin', 'cache', 'cli', 'components', 'includes', 'installation', 'language', 'layouts', 'libraries', 'logs', 'modules', 'plugins', 'templates', 'tmp'];

		if (\count($segments) === 1 || \in_array(strtolower($segments[0]), $blockedRoots, true)) {
			$refuse('files in the site root and in Joomla\'s code, cache and log folders are not media.');
		}

		$ext     = strtolower(pathinfo((string) end($segments), PATHINFO_EXTENSION));
		$allowed = ['mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus', 'flac', 'wma', 'mp4', 'm4v', 'mov', 'webm', 'ogv', 'mkv', 'avi', 'wmv', 'mpg', 'mpeg', '3gp',
			'pdf', 'doc', 'docx', 'odt', 'rtf', 'txt', 'ppt', 'pptx', 'odp', 'key', 'xls', 'xlsx', 'ods', 'epub', 'zip',
			'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'vtt', 'srt'];

		if (!\in_array($ext, $allowed, true)) {
			$refuse('".' . $ext . '" is not a media or document file type.');
		}

		$abs = realpath(rtrim(JPATH_ROOT, '/\\') . '/' . implode('/', $segments));

		if ($abs !== false) {
			$root = rtrim(str_replace('\\', '/', (string) realpath(JPATH_ROOT)), '/') . '/';
			$real = str_replace('\\', '/', $abs);

			if (!str_starts_with($real, $root) && !CwmprotectedStorage::holds($abs)) {
				$refuse('it resolves outside the site (through a link).');
			}
		}
	}

	/**
	 * A media URL: http(s) only, no protocol-relative "//", no address inside the
	 * network (Proclaim fetches media URLs for podcast repair, ffprobe and the
	 * streamer). The site's own host returns the path below the site root, which
	 * the caller then checks as a local file; any other host returns null.
	 */
	private function mfLocalPathOfUrl(string $url, callable $refuse): ?string
	{
		if (str_starts_with($url, '//')) {
			$refuse('write the URL with http:// or https://.');
		}

		$parts  = parse_url($url);
		$scheme = strtolower((string) ($parts['scheme'] ?? ''));
		$host   = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

		if (!\in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
			$refuse('only plain http:// and https:// URLs are allowed.');
		}

		$path = rawurldecode((string) ($parts['path'] ?? ''));

		foreach (explode('/', $path) as $segment) {
			if ($segment === '..' || $segment === '.') {
				$refuse('"." and ".." are not allowed in a URL path.');
			}
		}

		$own = strtolower((string) Uri::getInstance(Uri::root())->getHost());

		if (preg_replace('#^www\.#', '', $host) === preg_replace('#^www\.#', '', $own)) {
			$base = rtrim(Uri::root(true), '/');

			if ($base !== '' && str_starts_with($path, $base . '/')) {
				$path = substr($path, \strlen($base));
			}

			return ltrim($path, '/');
		}

		$flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
		$ips   = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);

		if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
			$refuse('addresses inside the server\'s own network are not media URLs.');
		}

		foreach ($ips as $ip) {
			if (filter_var($ip, FILTER_VALIDATE_IP, $flags) === false) {
				$refuse('addresses inside the server\'s own network are not media URLs.');
			}
		}

		return null;
	}

	/** Where CwmprotectedStorage says the file is (delivery is keyed on that, not on a flag). */
	protected function mfIsProtected(Registry $params): bool
	{
		$filename = ltrim((string) $params->get('filename', ''), '/');

		if ($filename === '' || str_contains($filename, '://')) {
			return false;
		}

		$abs = realpath(rtrim(JPATH_ROOT, '/\\') . '/' . $filename);

		return $abs !== false && CwmprotectedStorage::holds($abs);
	}

	/** CwmprotectedMove::refusal() as text, or null when the file may be protected. */
	protected function mfProtectRefusal(array $row, ?array $server, Registry $params): ?string
	{
		$key = CwmprotectedMove::refusal((object) [
			'server_type'   => $server['type'] ?? '',
			'server_params' => $server['params'] ?? '{}',
			'podcast_id'    => $row['podcast_id'] ?? '',
			'params'        => $params->toString(),
		]);

		return $key !== null ? $this->mfText($key) : null;
	}

	protected function mfText(string $key): string
	{
		$text = \Joomla\CMS\Language\Text::_($key);

		return $text !== $key ? strip_tags($text) . ' (' . $key . ')' : $key;
	}

	/** media/com_proclaim/captions, where uploadVttXHR() stores captions. */
	protected function mfCaptionsDir(): string
	{
		return rtrim(JPATH_ROOT, '/\\') . '/media/com_proclaim/captions';
	}

	/**
	 * A track's local caption file, confined to the captions folder the way
	 * downloadCaption() confines it (name whitelist, then realpath prefix), or
	 * null when the track points elsewhere.
	 */
	protected function mfLocalCaption(string $src): ?string
	{
		if (!preg_match('#media/com_proclaim/captions/(caption_\d+_[A-Za-z0-9_-]+\.vtt)$#', parse_url($src, PHP_URL_PATH) ?: $src, $m)) {
			return null;
		}

		$dir  = realpath($this->mfCaptionsDir());
		$file = realpath($this->mfCaptionsDir() . '/' . $m[1]);

		if ($dir === false || $file === false || !str_starts_with($file, $dir . \DIRECTORY_SEPARATOR) || is_link($this->mfCaptionsDir() . '/' . $m[1])) {
			return null;
		}

		return $file;
	}

	/**
	 * CwmmediafileController::storeVttBody(): mkdir, a caption_<time>_<name>.vtt
	 * name from CwmcaptionValidator, write. Returns [url, filename].
	 */
	protected function mfStoreVtt(string $vtt, string $originalName): array
	{
		$dir = $this->mfCaptionsDir();

		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			throw new \RuntimeException('Could not create [site root]/media/com_proclaim/captions. Nothing was saved.');
		}

		$name = (new CwmcaptionValidator())->buildFilename($originalName, 'vtt');

		// Same second, same name: number it rather than overwrite.
		$base = substr($name, 0, -4);
		$n    = 1;

		while (file_exists($dir . '/' . $name)) {
			$name = $base . '-' . $n++ . '.vtt';
		}

		if (file_put_contents($dir . '/' . $name, $vtt) === false) {
			throw new \RuntimeException('Could not write the caption file into [site root]/media/com_proclaim/captions. Nothing was saved.');
		}

		return [Uri::root() . 'media/com_proclaim/captions/' . $name, $name];
	}

	/** Attach (or replace, by srclang + kind) a subtitle track in params.subtitle_tracks. */
	protected function mfWithTrack(Registry $params, array $track): array
	{
		$tracks   = array_values((array) json_decode((string) json_encode($params->get('subtitle_tracks', [])), true));
		$replaced = null;

		foreach ($tracks as $i => $t) {
			if (strtolower((string) ($t['srclang'] ?? '')) === strtolower($track['srclang']) && (string) ($t['kind'] ?? 'captions') === $track['kind']) {
				$replaced     = $t;
				$tracks[$i]   = $track;
				$track        = null;
				break;
			}
		}

		if ($track !== null) {
			$tracks[] = $track;
		}

		return [$tracks, $replaced];
	}

	/**
	 * findFilesForDelete() entries, each marked with whether a site-relative
	 * file is still on disk after the delete (the addons' deleteFile() is best
	 * effort and silent; e.g. the Local addon skips a filename with a leading
	 * slash). null for remote files, which cannot be checked from here.
	 */
	protected function mfMarkStillOnDisk(array $files): array
	{
		$root = realpath(JPATH_ROOT);

		foreach ($files as $i => $f) {
			$name = (string) ($f['filename'] ?? '');

			if ($name === '' || str_contains($name, '://') || str_starts_with($name, '//') || $root === false) {
				$files[$i]['still_on_disk'] = null;
				continue;
			}

			$abs = realpath($root . '/' . ltrim($name, '/'));

			$files[$i]['still_on_disk'] = $abs !== false && str_starts_with($abs, $root) && is_file($abs);
		}

		return $files;
	}

	/**
	 * Delete a track's file when it is one of Proclaim's own caption files
	 * (CwmmediafileTable::deleteCaptionFiles() rule) and no media file still
	 * lists it. Returns whether a file was deleted.
	 */
	protected function mfDeleteUnusedCaption(?array $track): bool
	{
		$file = $this->mfLocalCaption((string) ($track['src'] ?? ''));

		if ($file === null) {
			return false;
		}

		$like  = '%' . basename($file) . '%';
		$users = (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select('COUNT(*)')
				->from($this->db->quoteName('#__bsms_mediafiles'))
				->where($this->db->quoteName('params') . ' LIKE :name')
				->bind(':name', $like, ParameterType::STRING)
		)->loadResult();

		return $users === 0 && @unlink($file);
	}
}
