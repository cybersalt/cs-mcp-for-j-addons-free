<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Files;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** Phoca Gallery's "Create folder" (phocagalleryu.createfolder): its folder permissions and hardenFolder() (older versions: index.html only). */
final class CreateFolderTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'create_phocagallery_folder'; }

	public function getDescription(): string
	{
		return 'Create a folder inside images/phocagallery, as Phoca Gallery\'s Create folder button does: its folder '
			. 'permission setting, an index.html and (Phoca Gallery 6.1.4+, with "Harden folder" on) rules that stop scripts running there. '
			. 'Missing parent folders are created too.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['folder' => ['type' => 'string', 'description' => 'Relative to images/phocagallery, e.g. "events/2026".']],
			'required'   => ['folder'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor, 'core.create');

		$folder = $this->pgSafeRelPath($this->requireString($arguments, 'folder'));

		if ($folder === '') {
			throw new \InvalidArgumentException('folder is required.');
		}

		foreach (explode('/', $folder) as $part) {
			$this->pgCheckFolderName($part);
		}

		$created = (bool) $this->pgRun($actor, fn (): bool => $this->pgMakeFolder($folder));

		return ToolResult::json([
			'ok'      => is_dir($this->pgImagesRoot() . '/' . $folder),
			'folder'  => 'images/phocagallery/' . $folder,
			'created' => $created,
			'note'    => $created ? null : 'It already existed.',
		]);
	}
}
