<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Thumbnails;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/**
 * The image list's rotate buttons (phocagalleryimg.rotate → the image model's
 * rotate()). Like Phoca Gallery, it turns the three thumbnails, not the
 * original file; recreating the thumbnails undoes it.
 *
 * Loading Phoca Gallery's imagerotate.php registers a shutdown function that
 * redirects on a fatal PHP error, so it is loaded only here.
 */
final class RotateImageTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'rotate_phocagallery_image'; }

	public function getDescription(): string
	{
		return 'Rotate a Phoca Gallery image\'s thumbnails by 90, 180 or 270 degrees (counter-clockwise, as its rotate buttons do). '
			. 'Like Phoca Gallery, the original file is not turned, so recreating the thumbnails undoes it; for a lasting fix, '
			. 'upload a rotated original.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'    => ['type' => 'integer'],
				'angle' => ['type' => 'integer', 'enum' => [90, 180, 270]],
			],
			'required'   => ['id', 'angle'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor, 'core.edit');

		$id    = $this->requirePositiveInt($arguments, 'id');
		$angle = (int) ($arguments['angle'] ?? 0);
		$row   = $this->pgImageRow($id);

		if (!$row) {
			throw new \InvalidArgumentException('No Phoca Gallery image with id ' . $id . '.');
		}

		if (!\in_array($angle, [90, 180, 270], true)) {
			throw new \InvalidArgumentException('angle must be 90, 180 or 270.');
		}

		if ($this->pgIsExternal($row)) {
			throw new \InvalidArgumentException('This image is hosted elsewhere (imported); there are no thumbnails here to rotate.');
		}

		$result = $this->pgRun($actor, function () use ($id, $angle, $row): array {
			// Phoca Gallery rotates existing thumbnails; make any that are missing first.
			$this->pgCreateThumbnails((string) $row['filename'], false);

			$model = $this->pgModel('PhocaGalleryImg');
			$error = '';
			$ok    = (bool) $model->rotate($id, $angle, $error);

			return ['ok' => $ok, 'error' => trim(strip_tags((string) $error))];
		});

		return ToolResult::json([
			'ok'         => $result['ok'],
			'error'      => $result['ok'] ? null : ($result['error'] !== '' ? $result['error'] : 'Phoca Gallery could not rotate the thumbnails.'),
			'thumbnails' => $this->pgFileInfo((string) $row['filename'])['thumbnails'],
			'note'       => 'The original file is unchanged; recreating thumbnails undoes the rotation.',
		], !$result['ok']);
	}
}
