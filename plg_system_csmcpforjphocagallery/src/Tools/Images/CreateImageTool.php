<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

final class CreateImageTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use ImageSupportTrait;

	public function getName(): string { return 'create_phocagallery_image'; }

	public function getDescription(): string
	{
		return 'Add an image to a Phoca Gallery category from a file already in images/phocagallery (upload_phocagallery_image '
			. 'uploads one; list_phocagallery_folder shows what is there), with every field of the image form: title, description, '
			. 'tags, two links, geo (read from the photo\'s EXIF when left out), YouTube video, VirtueMart / Phoca Cart product, '
			. 'metadata. Saved by Phoca Gallery\'s own image model; its three thumbnails are then made with Phoca Gallery\'s settings.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => $this->pgImageProperties(), 'required' => ['category_id', 'filename'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		// As in Joomla forms: setting the state on a new item needs Edit State.
		$this->pgRequire($actor, 'core.create', ...(\array_key_exists('published', $arguments) || \array_key_exists('approved', $arguments) ? ['core.edit.state'] : []));

		$saved = $this->pgSaveImage($actor, $arguments, null);
		$row   = $this->pgImageRow($saved['id']);

		return ToolResult::json([
			'ok'         => (bool) $row,
			'image'      => $row ? $this->pgFormatImage($row, true) : null,
			'thumbnails' => $saved['thumbnails']['status'] ?? null,
			'warnings'   => $saved['warnings'],
		], !$row);
	}
}
