<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Field\MediaFileImagesField;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * The Media Files list's Batch dialog (CwmmediafileController::batch()):
 * access level through CwmmediafileModel::batch(), and the display settings
 * the batch methods write into params (batchPopup(), batchLinkType(),
 * batchMediatype() with its MediaFileImagesField::DISPLAY_KEYS filter).
 *
 * Two Proclaim 10.7.9 batch quirks are not copied: batchPlayer() writes a
 * `player` column the table does not have (so it changes nothing; the
 * player lives in params.player, where it is written here), and the dialog's
 * "no change" test skips the value 0 (Direct link, No download icon), which
 * is accepted here.
 */
final class BatchUpdateMediaFilesTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MediaFileSupportTrait;

	public function getName(): string { return 'batch_update_proclaim_media_files'; }

	public function getDescription(): string
	{
		return 'Change several Proclaim media files at once, like the Batch button on the Media Files list: access level, '
			. 'player (0 direct link, 1 internal player, 8 embed code), popup (1 popup, 2 inline, 3 use global), link_type '
			. '(0 no download icon, 1 show download icon, 2 only the download icon) and media_type (the image/button/icon '
			. 'display: an object with any of media_use_button_icon, media_button_type, media_button_text, media_button_color, '
			. 'media_icon_type, media_custom_icon, media_image; copy one from get_proclaim_media_file params). Needs Edit on '
			. 'each file and confirm: true. Returns each file\'s values after the change.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'ids'        => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 100, 'description' => 'Media file ids.'],
				'access'     => ['type' => 'integer', 'description' => 'Access level id.'],
				'player'     => ['type' => 'integer', 'enum' => [0, 1, 8]],
				'popup'      => ['type' => 'integer', 'enum' => [1, 2, 3]],
				'link_type'  => ['type' => 'integer', 'enum' => [0, 1, 2]],
				'media_type' => ['type' => 'object', 'description' => 'Display settings to write (the keys named above only).'],
				'confirm'    => ['type' => 'boolean', 'description' => 'Must be true.'],
			],
			'required'             => ['ids', 'confirm'],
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
		$this->pcRequireRead($actor);

		$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['ids'] ?? [])))));

		if ($ids === [] || \count($ids) > 100) {
			throw new \InvalidArgumentException('ids must list 1 to 100 media file ids.');
		}

		$set = [];

		foreach (['player' => [0, 1, 8], 'popup' => [1, 2, 3], 'link_type' => [0, 1, 2]] as $arg => $allowed) {
			if (\array_key_exists($arg, $arguments) && $arguments[$arg] !== null) {
				if (!\in_array((int) $arguments[$arg], $allowed, true) || !is_numeric($arguments[$arg])) {
					throw new \InvalidArgumentException($arg . ' must be one of ' . implode(', ', $allowed) . '. Nothing was changed.');
				}

				$set[$arg] = (int) $arguments[$arg];
			}
		}

		$display = [];

		if (isset($arguments['media_type'])) {
			if (!\is_array($arguments['media_type'])) {
				throw new \InvalidArgumentException('media_type must be an object of display settings. Nothing was changed.');
			}

			// batchMediatype(): only display keys, only scalars, as strings.

			foreach (MediaFileImagesField::DISPLAY_KEYS as $key) {
				if (\array_key_exists($key, $arguments['media_type']) && \is_scalar($arguments['media_type'][$key])) {
					$display[$key] = (string) $arguments['media_type'][$key];
				}
			}

			$extra = array_diff(array_keys($arguments['media_type']), MediaFileImagesField::DISPLAY_KEYS);

			if ($display === [] || $extra !== []) {
				throw new \InvalidArgumentException('media_type takes only ' . implode(', ', MediaFileImagesField::DISPLAY_KEYS) . '. Nothing was changed.');
			}
		}

		$access = isset($arguments['access']) ? (int) $arguments['access'] : 0;

		if (isset($arguments['access']) && $access <= 0) {
			throw new \InvalidArgumentException('access must be an access level id. Nothing was changed.');
		}

		if ($set === [] && $display === [] && $access === 0) {
			throw new \InvalidArgumentException('Nothing to change: pass access, player, popup, link_type and/or media_type.');
		}

		$rows = [];

		foreach ($ids as $id) {
			$rows[$id] = $this->mfLoad($id, $actor);
			$this->mfRequireEdit($actor, $rows[$id], 'a batch change');
			$this->pcRequireNotCheckedOut($rows[$id], $actor, 'Media file ' . $id);
		}

		if (($arguments['confirm'] ?? false) !== true) {
			throw new \InvalidArgumentException('Pass confirm: true to change ' . \count($ids) . ' media file(s). Nothing was changed.');
		}

		if ($access > 0) {
			$contexts = [];

			foreach ($ids as $id) {
				$contexts[$id] = 'com_proclaim.cwmmediafile.' . $id;
			}

			$model = $this->pcModel('Cwmmediafile');

			if (!$model->batch(['assetgroup_id' => (string) $access], $ids, $contexts)) {
				throw new \RuntimeException('Proclaim\'s batch refused the access change: ' . ($this->pcModelErrors($model) ?: 'no reason given') . '. Nothing else was changed.');
			}
		}

		$keys = ['player' => 'player', 'popup' => 'popup', 'link_type' => 'link_type'];
		$out  = [];

		foreach ($ids as $id) {
			if ($set !== [] || $display !== []) {
				$params = $this->mfParams($this->pcRow('#__bsms_mediafiles', $id) ?? $rows[$id]);

				foreach ($set as $arg => $value) {
					$params->set($keys[$arg], $value);
				}

				foreach ($display as $key => $value) {
					$params->set($key, $value);
				}

				$this->mfStoreParams($id, $params, $actor);
			} else {
				$this->pcLog('UPDATED', (string) $this->mfParams($rows[$id])->get('filename', '#' . $id), 'mediafile', $id);
			}

			$now    = $this->pcRow('#__bsms_mediafiles', $id) ?? [];
			$params = $this->mfParams($now);
			$entry  = ['id' => $id, 'access' => (int) ($now['access'] ?? 0)];

			foreach (array_merge(['player', 'popup', 'link_type'], MediaFileImagesField::DISPLAY_KEYS) as $key) {
				$entry[$key] = $params->get($key);
			}

			$out[] = $entry;
		}

		return ToolResult::json(['ok' => true, 'files' => $out]);
	}
}
