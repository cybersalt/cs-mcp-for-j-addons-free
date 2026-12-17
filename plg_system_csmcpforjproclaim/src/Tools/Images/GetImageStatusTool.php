<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Images;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\MaintenanceSupport;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use CWM\Component\Proclaim\Administrator\Helper\CwmImageCleanup;
use CWM\Component\Proclaim\Administrator\Helper\CwmImageMigration;
use Joomla\CMS\User\User;

/**
 * Admin Center → Images: every count the image tools show before they run, each
 * from the helper the matching CwmadminController *XHR task calls.
 */
final class GetImageStatusTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	private const SECTIONS = ['migration', 'webp', 'thumbnails', 'orphaned_folders', 'legacy_folders', 'recovery', 'relink', 'unresolvable', 'type_names', 'cleared_log'];

	public function getName(): string { return 'get_proclaim_image_status'; }

	public function getDescription(): string
	{
		return 'Report on Proclaim\'s message, teacher and series images, like Administration → Images: records whose images '
			. 'still need moving to the new folder layout (migration), images without a WebP copy (webp), records whose '
			. 'thumbnails can be regenerated (thumbnails), image folders whose record is gone (orphaned_folders), leftover files '
			. 'in old folders (legacy_folders), bare-id folders that can be recovered (recovery), records that can be relinked '
			. 'to files already on disk (relink), records pointing at missing files (unresolvable), images whose file name doesn\'t '
			. 'match their type, such as a JPEG named .png (type_names, Proclaim 10.7.16+) and the log of image values '
			. 'Proclaim cleared (cleared_log). Act on them with run_proclaim_image_task. Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'sections' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::SECTIONS], 'description' => 'Default: all except cleared_log. Scanning folders can be slow on big sites.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// The image tools are CwmadminController tasks: global core.admin.
		$this->pcRequireSuperUser($actor, 'Proclaim\'s image tools');

		$sections = array_values(array_unique(array_map('strval', (array) ($arguments['sections'] ?? array_diff(self::SECTIONS, ['cleared_log'])))));

		if ($sections === [] || array_diff($sections, self::SECTIONS) !== []) {
			throw new \InvalidArgumentException('sections must be one or more of ' . implode(', ', self::SECTIONS) . '.');
		}

		$out = [];

		foreach ($sections as $section) {
			try {
				$out[$section] = match ($section) {
					'migration'        => CwmImageMigration::getMigrationCounts(),
					'webp'             => CwmImageMigration::getWebPMigrationCounts(),
					'thumbnails'       => CwmImageMigration::getThumbRegenerationCounts(),
					'orphaned_folders' => $this->orphans(),
					'legacy_folders'   => $this->legacy(),
					'recovery'         => CwmImageMigration::getRecoveryCounts(),
					'relink'           => CwmImageMigration::getRelinkCounts(),
					'unresolvable'     => $this->unresolvable(),
					'type_names'       => $this->typeNames(),
					'cleared_log'      => $this->clearedLog(),
				};
			} catch (\Throwable $e) {
				$out[$section] = ['error' => $this->exceptionTextForClient($e, $actor)];
			}
		}

		return ToolResult::json($this->mtRelativeAll($out));
	}

	private function orphans(): array
	{
		$orphans = CwmImageCleanup::findOrphanedFolders();

		return ['folders' => $orphans, 'totals' => CwmImageCleanup::getTotals($orphans)];
	}

	private function legacy(): array
	{
		$report = CwmImageMigration::getLegacyFolderReport();

		foreach ($report['folders'] ?? [] as $i => $folder) {
			if (isset($folder['filenames']) && \count($folder['filenames']) > 50) {
				$report['folders'][$i]['filenames']       = \array_slice($folder['filenames'], 0, 50);
				$report['folders'][$i]['filenames_shown'] = 50;
			}
		}

		return $report;
	}

	/**
	 * Admin Center → Image Tools → Fix Image File Names (10.7.16,
	 * CwmadminController::getImageTypeCountXHR()): how many images have a name
	 * that doesn't match their type, and how many the repair can't rename.
	 */
	private function typeNames(): array
	{
		$repair = '\CWM\Component\Proclaim\Administrator\Helper\CwmImageTypeRepair';

		if (!class_exists($repair)) {
			return ['available' => false, 'note' => 'Fix Image File Names came with Proclaim 10.7.16.'];
		}

		$found = $repair::find($this->db);
		$items = [];
		$count = ['outside' => 0, 'taken' => 0];

		foreach ($found as $path => $item) {
			$blocker = $repair::blocker((string) $path, (string) $item['extension']);

			if ($blocker !== null) {
				$count[$blocker] = ($count[$blocker] ?? 0) + 1;
			}

			if (\count($items) < 100) {
				$items[] = ['path' => (string) $path, 'real_type' => (string) $item['extension'], 'used_by' => \count((array) $item['refs']), 'cannot_rename' => $blocker];
			}
		}

		return ['total' => \count($found), 'outside' => $count['outside'], 'taken' => $count['taken'], 'images' => $items];
	}

	private function unresolvable(): array
	{
		$result = CwmImageMigration::getUnresolvableRecords();

		return ['count' => (int) ($result['count'] ?? 0), 'records' => \array_slice((array) ($result['records'] ?? []), 0, 100)];
	}

	/** downloadClearedLogXHR: the CSV Proclaim writes when it clears an image it cannot find. */
	private function clearedLog(): array
	{
		$file = CwmImageMigration::getClearedLogPath();

		if (!is_file($file)) {
			return ['exists' => false, 'rows' => []];
		}

		$rows   = [];
		$handle = fopen($file, 'rb');

		while ($handle !== false && ($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
			$rows[] = $row;

			if (\count($rows) >= 501) {
				break;
			}
		}

		if ($handle !== false) {
			fclose($handle);
		}

		return ['exists' => true, 'file' => $this->mtRelative($file), 'rows' => $rows, 'truncated' => \count($rows) >= 501];
	}
}
