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

final class UpdateGalleryImageTool extends SmilepackToolBase
{
	public function getName(): string { return 'update_smilepack_gallery_image'; }

	public function getDescription(): string
	{
		return 'Changes the description (what screen readers and search engines get) and caption of one picture in a Smile Pack gallery. A caption needs Smile Pack Pro, which shows it in the lightbox; the free edition refuses it.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'id' => ['type' => 'integer', 'description' => 'The module.'],
			'ref'          => ['type' => 'string', 'description' => 'The picture, as get_smilepack_module gives it.'],
			'description'  => ['type' => 'string', 'description' => 'One sentence about what is in the picture.'],
			'descriptions' => ['type' => 'object', 'description' => 'On a site with several languages: a description per language, such as {"en-GB": "…", "de-DE": "…"}.'],
			'caption'      => ['type' => 'string', 'description' => 'Smile Pack Pro only: text under the large picture, without HTML.'],
		], ['id', 'ref']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row   = $this->spModuleOf('gallery', $arguments['id'], 'core.edit');
		$items = $this->spRawItems('gallery', $row['params']);
		$i     = $this->spFind($items, $arguments['ref'], 'ref', $row);
		$sent  = array_diff_key($arguments, ['id' => 1, 'ref' => 1]);
		if ($sent === []) {
			$this->spBad('Say what to change: description, descriptions or caption.');
		}
		$this->spNeedsPlugin('it puts the pictures of a gallery in place');
		$items[$i] = $this->spPictureTexts($sent, $items[$i], 'picture');

		return $this->spSaveItem($row, $items, $i, ['alt', 'alt_text', 'caption']);
	}
}
