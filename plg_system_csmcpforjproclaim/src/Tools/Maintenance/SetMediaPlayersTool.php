<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * Admin Center → Player Settings: bulk-change the player, the pop-up mode or
 * the button/icon display of media files.
 *
 *   player               CwmadminModel::changePlayer()   (changePlayersXHR)
 *   popup                CwmadminModel::changePopup()    (changePopupXHR)
 *   player_by_media_type CwmadminController::changePlayerByMediaTypeXHR() lines 2172-2268, reproduced
 *   button_display       CwmadminModel::changeMediaImages() (the older cwmadmin.mediaimages task)
 *
 * The preview counts the media files the change would touch, plus Cwmstats'
 * player/pop-up breakdown (getPlayerStatsXHR / getPopupStatsXHR).
 */
final class SetMediaPlayersTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	/** The values Proclaim's admin form offers (forms/admin.xml from/to, pFrom/pTo, mtTo). */
	private const PLAYERS_FROM = ['0' => 'direct link', '1' => 'internal player', '3' => 'AV plugin (deprecated)', '7' => 'legacy player (deprecated)', '8' => 'embed code', '100' => 'use global setting'];
	private const PLAYERS_TO   = ['0' => 'direct link', '1' => 'internal player', '8' => 'embed code', '100' => 'use global setting'];
	private const POPUPS       = ['1' => 'pop-up window', '2' => 'inline', '3' => 'squeezebox (modal)', '100' => 'no option set / use global'];

	private const DISPLAY_KEYS = ['media_use_button_icon', 'media_button_type', 'media_button_text', 'media_icon_type', 'media_image', 'media_button_color', 'media_custom_icon'];

	public function getName(): string { return 'set_proclaim_media_players'; }

	public function getDescription(): string
	{
		return 'Bulk-change how Proclaim media files play, like Administration → Player Settings. action "player" changes '
			. 'every media file using player from to player to (0 direct link, 1 internal, 3 AV plugin, 7 legacy, 8 embed, '
			. '100 global); "popup" changes the pop-up mode (1 pop-up, 2 inline, 3 squeezebox, 100 none/global); '
			. '"player_by_media_type" sets the player on every file of one MIME type (e.g. audio/mpeg); "button_display" '
			. 'rewrites the button/icon/image settings of files that match a display style. Without confirm it returns the '
			. 'current player and pop-up counts and how many files would change; confirm: true applies it. Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'action'     => ['type' => 'string', 'enum' => ['player', 'popup', 'player_by_media_type', 'button_display', 'stats'], 'description' => '"stats" only returns the player and pop-up counts.'],
				'from'       => ['type' => 'string', 'description' => 'player/popup: the current value to change.'],
				'to'         => ['type' => 'string', 'description' => 'player/popup: the new value.'],
				'media_type' => ['type' => 'string', 'description' => 'player_by_media_type: MIME type, e.g. audio/mpeg or video/mp4.'],
				'player'     => ['type' => 'string', 'enum' => array_map('strval', array_keys(self::PLAYERS_TO)), 'description' => 'player_by_media_type: the player to set.'],
				'match'      => ['type' => 'object', 'description' => 'button_display: the style to find. media_use_button_icon (0 image, 1 button, 2 button+icon, 3 icon) plus the keys that mode compares: 0 → media_image; 1 → media_button_type, media_button_text; 2 → media_button_type, media_icon_type; 3 → media_icon_type.'],
				'set'        => ['type' => 'object', 'description' => 'button_display: the new values: media_use_button_icon, media_button_type, media_button_text, media_button_color, media_icon_type, media_custom_icon, media_image (all seven are written, as in Proclaim).'],
				'confirm'    => $this->mtConfirmProperty('apply the change'),
			],
			'required'             => ['action'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// CwmadminController::execute(): global core.admin.
		$this->pcRequireSuperUser($actor, 'Changing media players in bulk');

		$action = (string) ($arguments['action'] ?? '');
		$rows   = $this->mediaParams();
		$stats  = $this->stats($rows);

		if ($action === 'stats') {
			return ToolResult::json(['stats' => $stats]);
		}

		[$matches, $describe] = match ($action) {
			'player'               => $this->planPlayer($arguments, $rows),
			'popup'                => $this->planPopup($arguments, $rows),
			'player_by_media_type' => $this->planMediaType($arguments, $rows),
			'button_display'       => $this->planDisplay($arguments, $rows),
			default                => throw new \InvalidArgumentException('action must be player, popup, player_by_media_type, button_display or stats.'),
		};

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview'           => true,
				'change'            => $describe,
				'media_files_match' => \count($matches),
				'media_file_ids'    => \array_slice($matches, 0, 100),
				'stats'             => $stats,
				'note'              => 'Nothing was changed. Call again with confirm: true to apply.',
			]);
		}

		$model = $this->pcModel('Cwmadmin');

		$count = match ($action) {
			'player'               => (int) $model->changePlayer((string) $arguments['from'], (string) $arguments['to']),
			'popup'                => (int) $model->changePopup((string) $arguments['from'], (string) $arguments['to']),
			'player_by_media_type' => $this->applyMediaType($matches, (string) $arguments['player']),
			'button_display'       => (int) ($model->changeMediaImages((object) $this->displayMatch($arguments), $this->displaySet($arguments))['added'] ?? 0),
		};

		// Re-read: the files that matched must now carry the new value.
		$after  = $this->mediaParams();
		$stray  = match ($action) {
			'player'               => (string) $arguments['from'] === (string) $arguments['to'] ? [] : $this->planPlayer($arguments, $after)[0],
			'popup'                => (string) $arguments['from'] === (string) $arguments['to'] ? [] : $this->planPopup($arguments, $after)[0],
			'player_by_media_type' => array_values(array_filter($matches, static fn (int $id): bool => (string) ((new Registry($after[$id] ?? ''))->get('player', '')) !== (string) $arguments['player'])),
			'button_display'       => [],
		};

		$this->mtLog('media players: ' . $describe . ' (' . $count . ' media files)');

		return ToolResult::json([
			'change'                => $describe,
			'media_files_changed'   => $count,
			'still_on_old_value'    => \count($stray),
			'success'               => $stray === [],
			'stats'                 => $this->stats($after),
		]);
	}

	/** id => params JSON of every media file. */
	private function mediaParams(): array
	{
		$rows = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName(['id', 'params', 'published']))
				->from($this->db->quoteName('#__bsms_mediafiles'))
		)->loadAssocList('id');

		return array_map(static fn (array $r): string => (string) $r['params'], $rows ?: []);
	}

	/** Cwmstats::getMediaStats()'s breakdown, over every media file. */
	private function stats(array $rows): array
	{
		$players = [];
		$popups  = [];

		foreach ($rows as $params) {
			$reg    = new Registry($params);
			$player = (string) $reg->get('player', '');
			$popup  = (string) $reg->get('popup', '');
			$pKey   = self::PLAYERS_FROM[$player === '' ? '0' : $player] ?? 'other (' . $player . ')';
			$uKey   = \in_array($popup, ['', '0', '100'], true) ? self::POPUPS['100'] : (self::POPUPS[$popup] ?? 'other (' . $popup . ')');

			$players[$pKey] = ($players[$pKey] ?? 0) + 1;
			$popups[$uKey]  = ($popups[$uKey] ?? 0) + 1;
		}

		return ['total_media_files' => \count($rows), 'players' => $players, 'popups' => $popups];
	}

	private function planPlayer(array $arguments, array $rows): array
	{
		$from = (string) ($arguments['from'] ?? '');
		$to   = (string) ($arguments['to'] ?? '');

		if (!isset(self::PLAYERS_FROM[$from]) || !isset(self::PLAYERS_TO[$to])) {
			throw new \InvalidArgumentException('player needs from (one of 0, 1, 3, 7, 8, 100) and to (one of 0, 1, 8, 100), the values on Proclaim\'s Player Settings tab.');
		}

		// changePlayer() matches the stored JSON text "player":"<from>".
		$ids = array_keys(array_filter($rows, static fn (string $p): bool => str_contains($p, '"player":"' . $from . '"')));

		return [array_map('intval', $ids), 'player ' . self::PLAYERS_FROM[$from] . ' → ' . self::PLAYERS_TO[$to]];
	}

	private function planPopup(array $arguments, array $rows): array
	{
		$from = (string) ($arguments['from'] ?? '');
		$to   = (string) ($arguments['to'] ?? '');

		if (!isset(self::POPUPS[$from]) || !isset(self::POPUPS[$to])) {
			throw new \InvalidArgumentException('popup needs from and to, each one of 1 (pop-up), 2 (inline), 3 (squeezebox), 100 (none / global).');
		}

		// changePopup(): from 100 also matches the legacy "0".
		$needles = $from === '100' ? ['"popup":"0"', '"popup":"100"'] : ['"popup":"' . $from . '"'];
		$ids     = array_keys(array_filter($rows, static function (string $p) use ($needles): bool {
			foreach ($needles as $n) {
				if (str_contains($p, $n)) {
					return true;
				}
			}

			return false;
		}));

		return [array_map('intval', $ids), 'pop-up ' . self::POPUPS[$from] . ' → ' . self::POPUPS[$to]];
	}

	private function planMediaType(array $arguments, array $rows): array
	{
		$mediaType = trim((string) ($arguments['media_type'] ?? ''));
		$player    = (string) ($arguments['player'] ?? '');

		if ($mediaType === '' || !isset(self::PLAYERS_TO[$player])) {
			throw new \InvalidArgumentException('player_by_media_type needs media_type (e.g. audio/mpeg) and player (0, 1, 8 or 100).');
		}

		// Controller lines 2213-2239: MIME match, or the file extension of that MIME type.
		$mimetypes  = (new \CWM\Component\Proclaim\Site\Helper\Cwmmedia())->getMimetypes();
		$extensions = explode('|', (string) array_search($mediaType, $mimetypes, true));
		$ids        = [];

		foreach ($rows as $id => $params) {
			$reg       = new Registry($params);
			$filename  = (string) $reg->get('filename', '');
			$extension = strtolower((string) substr($filename, strrpos($filename, '.') ?: 0));

			if ($reg->get('mime_type', '') === $mediaType || ($extension !== '' && \in_array(ltrim($extension, '.'), $extensions, true))) {
				$ids[] = (int) $id;
			}
		}

		return [$ids, 'player of ' . $mediaType . ' files → ' . self::PLAYERS_TO[$player]];
	}

	/** Controller lines 2227-2253: set "player" in each matching file's params. */
	private function applyMediaType(array $ids, string $player): int
	{
		$count = 0;

		foreach ($ids as $id) {
			$row = $this->pcRow('#__bsms_mediafiles', $id);

			if ($row === null) {
				continue;
			}

			$reg = new Registry((string) $row['params']);
			$reg->set('player', $player);
			$json = $reg->toString();

			$this->db->setQuery(
				$this->db->getQuery(true)
					->update($this->db->quoteName('#__bsms_mediafiles'))
					->set($this->db->quoteName('params') . ' = :params')
					->where($this->db->quoteName('id') . ' = :id')
					->bind(':params', $json, ParameterType::STRING)
					->bind(':id', $id, ParameterType::INTEGER)
			)->execute();
			$count++;
		}

		return $count;
	}

	private function displayMatch(array $arguments): array
	{
		$match = (array) ($arguments['match'] ?? []);
		$mode  = $match['media_use_button_icon'] ?? null;

		if (!is_numeric($mode) || !\in_array((int) $mode, [0, 1, 2, 3], true)) {
			throw new \InvalidArgumentException('button_display needs match.media_use_button_icon: 0 (image), 1 (button), 2 (button + icon) or 3 (icon).');
		}

		$out = ['media_use_button_icon' => (int) $mode];

		foreach (['media_button_type', 'media_button_text', 'media_icon_type', 'media_image'] as $key) {
			$out[$key] = isset($match[$key]) ? (string) $match[$key] : '';
		}

		return $out;
	}

	private function displaySet(array $arguments): array
	{
		$set     = (array) ($arguments['set'] ?? []);
		$unknown = array_diff(array_keys($set), self::DISPLAY_KEYS);

		if ($set === [] || $unknown !== []) {
			throw new \InvalidArgumentException('button_display needs set with only these keys: ' . implode(', ', self::DISPLAY_KEYS) . '.');
		}

		$out = [];

		foreach (self::DISPLAY_KEYS as $key) {
			$out[$key] = isset($set[$key]) && \is_scalar($set[$key]) ? (string) $set[$key] : '';
		}

		return $out;
	}

	/** CwmadminModel::resolveMediaImageMatcher() + the loop in changeMediaImages(), counted only. */
	private function planDisplay(array $arguments, array $rows): array
	{
		$match = $this->displayMatch($arguments);
		$this->displaySet($arguments);

		$keys = match ($match['media_use_button_icon']) {
			1       => ['media_button_type', 'media_button_text'],
			2       => ['media_button_type', 'media_icon_type'],
			3       => ['media_icon_type'],
			default => ['media_image'],
		};

		$ids = [];

		foreach ($rows as $id => $params) {
			$reg = new Registry($params);
			$hit = true;

			foreach ($keys as $key) {
				// Proclaim compares loosely (!=); so does this count.
				if ($reg->get($key) != $match[$key]) {
					$hit = false;
					break;
				}
			}

			if ($hit) {
				$ids[] = (int) $id;
			}
		}

		return [$ids, 'button/icon display of files matching ' . json_encode(array_intersect_key($match, array_flip(array_merge(['media_use_button_icon'], $keys))))];
	}
}
