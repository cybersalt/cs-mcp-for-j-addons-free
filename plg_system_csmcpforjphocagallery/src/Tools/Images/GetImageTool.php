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

final class GetImageTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'get_phocagallery_image'; }

	public function getDescription(): string
	{
		return 'One Phoca Gallery image with every field of its form (description, tags, the two links, geo, YouTube video, '
			. 'VirtueMart / Phoca Cart product, metadata), its category, owner, the original file and its three thumbnails '
			. '(path, on disk or not, size, pixel size), rating statistics and comment count; other images that use the same file.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor);

		$db  = $this->db;
		$id  = $this->requirePositiveInt($arguments, 'id');
		$row = $this->pgImageRow($id);

		if (!$row) {
			throw new \InvalidArgumentException('No Phoca Gallery image with id ' . $id . '.');
		}

		$out             = $this->pgFormatImage($row, true);
		$cat             = $this->pgCategoryRow((int) $row['catid']);
		$out['category'] = $cat ? ['id' => (int) $cat['id'], 'title' => (string) $cat['title'], 'published' => (int) $cat['published']] : null;
		$out['owner']    = $this->pgUsers([(int) $row['userid']])[(int) $row['userid']] ?? null;
		$out['rating']   = $this->pgTableExists('phocagallery_img_votes_statistics')
			? ($db->setQuery('SELECT count, average FROM ' . $db->quoteName('#__phocagallery_img_votes_statistics') . ' WHERE imgid = ' . $id)->loadAssoc() ?: ['count' => 0, 'average' => 0])
			: null;
		$out['comments'] = $this->pgTableExists('phocagallery_img_comments') ? $this->pgCount('phocagallery_img_comments', 'imgid = ' . $id) : null;

		if (!$this->pgIsExternal($row) && (string) $row['filename'] !== '') {
			$out['same_file_used_by'] = array_map('intval', $db->setQuery(
				'SELECT id FROM ' . $db->quoteName('#__phocagallery') . ' WHERE filename = ' . $db->quote((string) $row['filename']) . ' AND id <> ' . $id
			)->loadColumn() ?: []);
		}

		if ($cat === null) {
			$out['warning'] = 'Its category ' . (int) $row['catid'] . ' does not exist, so the image shows nowhere.';
		}

		return ToolResult::json(['image' => $out]);
	}
}
