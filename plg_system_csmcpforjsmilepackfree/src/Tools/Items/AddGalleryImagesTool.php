<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Items;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\SmilepackToolBase;
use Joomla\CMS\User\User;

final class AddGalleryImagesTool extends SmilepackToolBase
{
	public function getName(): string { return 'add_smilepack_gallery_images'; }

	public function getDescription(): string
	{
		return 'Adds pictures that are already on the site to a Smile Pack gallery, up to the 8 of the free edition. Smile Pack makes its own copies and small sizes; the originals stay where they are. New files come on the site with MCP4J\'s upload_media.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'id' => ['type' => 'integer', 'description' => 'The module.'],
			'pictures' => $this->spPicturesSchema(),
		], ['id', 'pictures']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row  = $this->spModuleOf('gallery', $arguments['id'], 'core.edit');
		$list = $arguments['pictures'];
		if (!is_array($list) || $list === [] || !array_is_list($list)) {
			$this->spBad('pictures must be a list such as [{"file": "images/beach.jpg", "description": "The beach at low tide"}].');
		}
		$own   = (int) ($row['params']['limit_files'] ?? 8);
		$limit = $own > 0 ? min(8, $own) : 8;
		$had   = count($this->spRawItems('gallery', $row['params']));
		$row   = $this->spAddPictures($row, $list, $limit, $limit < 8 ? 'max_images of the module sets it (update_smilepack_module).'
			: ($this->spIsPro() ? 'add_smilepack_pro_gallery_images of MCP for Smile Pack Pro adds more.' : 'More pictures need Smile Pack Pro.'));

		return ToolResult::json($this->spAdded($row, $had, count($list)) + $this->spAdvice($row));
	}
}
