<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Comments;

\defined('_JEXEC') or die;

/**
 * Phoca Gallery keeps category comments (#__phocagallery_comments, catid) and
 * image comments (#__phocagallery_img_comments, imgid) apart, each with its
 * own admin model. Comment text is plain text with Phoca Gallery's BBCode
 * ([b] [i] [u]) and smileys.
 */
trait CommentSupportTrait
{
	/** kind => [table, item column, model, table class, item table] */
	private static array $PG_COMMENT_KINDS = [
		'category' => ['phocagallery_comments', 'catid', 'PhocaGalleryCo', 'PhocaGalleryComments', 'phocagallery_categories'],
		'image'    => ['phocagallery_img_comments', 'imgid', 'PhocaGalleryCoImg', 'PhocaGallerycommentImgs', 'phocagallery'],
	];

	protected function pgCommentKind(array $arguments): array
	{
		$kind = (string) ($arguments['kind'] ?? '');

		if (!isset(self::$PG_COMMENT_KINDS[$kind])) {
			throw new \InvalidArgumentException('kind must be "category" or "image".');
		}

		if (!$this->pgTableExists(self::$PG_COMMENT_KINDS[$kind][0])) {
			throw new \RuntimeException('Phoca Gallery\'s ' . $kind . ' comment table is missing.');
		}

		return [$kind, ...self::$PG_COMMENT_KINDS[$kind]];
	}

	protected function pgCommentKindSchema(): array
	{
		return ['type' => 'string', 'enum' => ['category', 'image'], 'description' => 'Category comments or image comments (Phoca Gallery keeps them apart).'];
	}

	protected function pgFormatComment(array $row, string $kind, string $itemCol): array
	{
		return [
			'id'        => (int) $row['id'],
			'kind'      => $kind,
			'item_id'   => (int) $row[$itemCol],
			'item_title' => (string) ($row['item_title'] ?? ''),
			'user_id'   => (int) $row['userid'],
			'user'      => (string) ($row['user_name'] ?? ''),
			'date'      => (string) $row['date'],
			'title'     => (string) $row['title'],
			'comment'   => (string) $row['comment'],
			'published' => (int) $row['published'],
		];
	}
}
