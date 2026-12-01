<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmprotectedMove;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * Protect / Unprotect (CwmmediafilesController::moveSelected(), and the edit
 * screen's CwmmediafileController::moveOpenRecord()): CwmprotectedMove moves
 * the file into [site root]/images/biblestudy/protected (served only through
 * Proclaim, so access levels hold) or back to where it was, rewriting the
 * record's filename with it. Per-file outcomes, as Proclaim reports them.
 * Proclaim asks core.edit on com_proclaim.mediafile; the campus check per
 * record is added (MultiCampusAccessTrait), since the move rewrites a record.
 */
final class SetMediaFileProtectionTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MediaFileSupportTrait;

	public function getName(): string { return 'set_proclaim_media_file_protection'; }

	public function getDescription(): string
	{
		return 'Move Proclaim media files into protected storage (protect: true; the file is then served only through Proclaim, '
			. 'so its access level is enforced) or back out (protect: false), like Proclaim\'s Protect / Unprotect buttons. '
			. 'Only files on a local server with "offer protected storage" switched on, not used by a podcast, and not '
			. 'remote URLs. Without confirm: true it only previews what would happen to each file. Needs Edit on Proclaim\'s '
			. 'media file permissions. Returns per-file results with Proclaim\'s reason for any it skipped.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 100, 'description' => 'Media file ids.'],
				'protect' => ['type' => 'boolean', 'description' => 'true: move into protected storage; false: move back out.'],
				'confirm' => ['type' => 'boolean', 'description' => 'true moves the files; otherwise a preview.'],
			],
			'required'             => ['ids', 'protect'],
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

		// moveSelected() / moveOpenRecord(): "Moving a file rewrites its record; the permission is the record's."
		if (!$actor->authorise('core.edit', 'com_proclaim.mediafile')) {
			throw new \RuntimeException('Permission denied: protecting or unprotecting media files needs Edit on Proclaim\'s media file permissions.');
		}

		if (!\is_bool($arguments['protect'] ?? null)) {
			throw new \InvalidArgumentException('protect must be true (move into protected storage) or false (move back out).');
		}

		$into = $arguments['protect'];
		$ids  = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['ids'] ?? [])))));

		if ($ids === [] || \count($ids) > 100) {
			throw new \InvalidArgumentException('ids must list 1 to 100 media file ids.');
		}

		$rows = [];

		foreach ($ids as $id) {
			$rows[$id] = $this->mfLoad($id, $actor);
		}

		$confirm = ($arguments['confirm'] ?? false) === true;
		$results = [];
		$moved   = 0;

		foreach ($rows as $id => $row) {
			$params  = $this->mfParams($row);
			$already = $this->mfIsProtected($params);
			$entry   = ['id' => $id, 'filename_before' => (string) $params->get('filename', ''), 'protected_before' => $already];

			if (!$confirm) {
				$server          = $this->pcRow('#__bsms_servers', (int) $row['server_id']);
				$entry['would']  = $into
					? ($already ? 'nothing (already protected)' : (($r = $this->mfProtectRefusal($row, $server, $params)) === null ? 'move into protected storage' : 'skip: ' . $r))
					: ($already ? 'move back out of protected storage' : 'skip: not in protected storage');
				$results[] = $entry;
				continue;
			}

			$this->pcRequireNotCheckedOut($row, $actor, 'Media file ' . $id);

			if ($into) {
				$this->mfRequireSafeFilename($entry['filename_before'], 'Media file ' . $id . '\'s file');
			} else {
				// moveOut() puts the file back in dirname() of this stored key, so it gets the same rules.
				$this->mfRequireSafeFilename((string) $params->get('preprotect_filename', ''), 'Media file ' . $id . '\'s original location', true);
			}

			$result = $into ? CwmprotectedMove::moveIn($this->db, $id) : CwmprotectedMove::moveOut($this->db, $id);
			$after  = $this->mfParams($this->pcRow('#__bsms_mediafiles', $id) ?? ['params' => '{}']);

			$entry['ok']        = (bool) $result['ok'];
			$entry['reason']    = $result['reason'] !== null ? $this->mfText((string) $result['reason']) : null;
			$entry['filename']  = (string) $after->get('filename', '');
			$entry['protected'] = $this->mfIsProtected($after);

			if ($result['ok'] && $entry['filename'] !== $entry['filename_before']) {
				$moved++;
				$this->pcLog('UPDATED', $entry['filename'], 'mediafile', $id);
			}

			$results[] = $entry;
		}

		return ToolResult::json([
			'preview' => !$confirm,
			'protect' => $into,
			'moved'   => $moved,
			'results' => $results,
			'note'    => $confirm ? null : 'Preview only. Pass confirm: true to move the files.',
		]);
	}
}
