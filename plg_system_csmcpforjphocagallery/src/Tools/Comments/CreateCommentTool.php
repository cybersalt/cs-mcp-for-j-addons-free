<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Comments;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/**
 * A comment posted as the MCP account, the way the gallery's own comment form
 * posts one (site controllers category.comment / detail.comment and the
 * models' comment()): one comment per member per item, plain text cut to
 * Phoca Gallery's max_comment_char with its BBCode tags closed, published, and
 * the onCommentImage / onCommentCategory event for Phoca Gallery plugins.
 */
final class CreateCommentTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use CommentSupportTrait;

	public function getName(): string { return 'create_phocagallery_comment'; }

	public function getDescription(): string
	{
		return 'Post a comment on a Phoca Gallery category or image as your own account, as the gallery\'s comment form does: '
			. 'plain text with [b] [i] [u], cut to Phoca Gallery\'s maximum length, published at once. Phoca Gallery allows one '
			. 'comment per member per item, so a second one is refused.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'kind'    => $this->pgCommentKindSchema(),
				'item_id' => ['type' => 'integer'],
				'title'   => ['type' => 'string'],
				'comment' => ['type' => 'string'],
			],
			'required'   => ['kind', 'item_id', 'title', 'comment'],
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

		// Posting is a change, as everywhere else in the admin: Create on Phoca Gallery.
		$this->pgRequire($actor, 'core.create');

		[$kind, $table, $itemCol, , $tableClass, $itemTable] = $this->pgCommentKind($arguments);

		$db     = $this->db;
		$itemId = $this->requirePositiveInt($arguments, 'item_id');
		$item   = $db->setQuery('SELECT id, title, published' . ($kind === 'image' ? ', catid' : '') . ' FROM ' . $db->quoteName('#__' . $itemTable) . ' WHERE id = ' . $itemId)->loadAssoc();

		if (!$item) {
			throw new \InvalidArgumentException('No Phoca Gallery ' . $kind . ' with id ' . $itemId . '.');
		}

		// Phoca Gallery's rule (checkUserComment): one comment per member per item.
		if ($this->pgCount($table, $itemCol . ' = ' . $itemId . ' AND userid = ' . (int) $actor->id) > 0) {
			throw new \InvalidArgumentException('You have already commented on this ' . $kind . '; Phoca Gallery allows one comment per member. Use update_phocagallery_comment to change it.');
		}

		$max     = max(1, (int) $this->pgParams()->get('max_comment_char', 1000));
		$title   = trim(strip_tags((string) $arguments['title']));
		$comment = trim(strip_tags((string) $arguments['comment']));

		if ($title === '' || $comment === '') {
			throw new \InvalidArgumentException('title and comment are both required (Phoca Gallery\'s form requires them).');
		}

		$comment = mb_substr($comment, 0, $max);

		$id = (int) $this->pgRun($actor, function () use ($kind, $tableClass, $itemCol, $itemId, $item, $title, $comment, $actor): int {
			\phocagalleryimport('phocagallery.comment.comment');

			foreach ([['[u]', '[/u]'], ['[i]', '[/i]'], ['[b]', '[/b]']] as [$open, $close]) {
				$comment = \PhocaGalleryComment::closeTags($comment, $open, $close);
			}

			$row = $this->pgTable($tableClass);

			if (!$row->bind([$itemCol => $itemId, 'userid' => (int) $actor->id, 'title' => $title, 'comment' => $comment])) {
				throw new \RuntimeException($row->getError());
			}

			$row->date      = gmdate('Y-m-d H:i:s');
			$row->published = 1;
			$row->ordering  = $row->getNextOrder($itemCol . ' = ' . $itemId);

			if (!$row->check() || !$row->store()) {
				throw new \RuntimeException('Phoca Gallery did not save the comment: ' . $row->getError());
			}

			// What the site controllers fire for Phoca Gallery plugins.
			\Joomla\CMS\Plugin\PluginHelper::importPlugin('phocagallery');

			try {
				if ($kind === 'image') {
					\Joomla\CMS\Factory::getApplication()->triggerEvent('onCommentImage', [$itemId, (int) ($item['catid'] ?? 0), $title, $comment, (int) $actor->id]);
				} else {
					\Joomla\CMS\Factory::getApplication()->triggerEvent('onCommentCategory', [$itemId, $title, $comment, (int) $actor->id]);
				}
			} catch (\Throwable $e) {
				// A third-party listener must not undo a saved comment.
			}

			return (int) $row->id;
		});

		// Two calls at once can both pass the one-per-member check; keep the first.
		if ($this->pgCount($table, $itemCol . ' = ' . $itemId . ' AND userid = ' . (int) $actor->id) > 1) {
			$db->setQuery('DELETE FROM ' . $db->quoteName('#__' . $table) . ' WHERE id = ' . $id)->execute();

			throw new \InvalidArgumentException('You have already commented on this ' . $kind . '; Phoca Gallery allows one comment per member.');
		}

		$saved = $db->setQuery('SELECT a.*, u.name AS user_name FROM ' . $db->quoteName('#__' . $table) . ' a LEFT JOIN ' . $db->quoteName('#__users') . ' u ON u.id = a.userid WHERE a.id = ' . $id)->loadAssoc();

		return ToolResult::json([
			'ok'      => (bool) $saved,
			'comment' => $saved ? $this->pgFormatComment($saved + ['item_title' => (string) $item['title']], $kind, $itemCol) : null,
			'note'    => (int) $item['published'] !== 1 ? 'The ' . $kind . ' itself is unpublished, so the comment does not show yet.' : null,
		], !$saved);
	}
}
