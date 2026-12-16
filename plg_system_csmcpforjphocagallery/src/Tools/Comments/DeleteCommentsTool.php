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

/** The comment lists' Delete, through the comment models' delete(). */
final class DeleteCommentsTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use CommentSupportTrait;

	public function getName(): string { return 'delete_phocagallery_comments'; }

	public function getDescription(): string
	{
		return 'Delete Phoca Gallery category or image comments, as its comment lists do. Without confirm: true it only lists '
			. 'what would be deleted. A delete is final.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'kind'    => $this->pgCommentKindSchema(),
				'ids'     => ['type' => 'array', 'items' => ['type' => 'integer']],
				'confirm' => ['type' => 'boolean'],
			],
			'required'   => ['kind', 'ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor, 'core.delete');

		[$kind, $table, $itemCol, $model] = $this->pgCommentKind($arguments);

		$db   = $this->db;
		$ids  = $this->pgIds($arguments, 'ids', 500);
		$rows = $db->setQuery('SELECT a.*, u.name AS user_name FROM ' . $db->quoteName('#__' . $table) . ' a LEFT JOIN ' . $db->quoteName('#__users') . ' u ON u.id = a.userid WHERE a.id IN (' . implode(',', $ids) . ')')->loadAssocList() ?: [];

		if ($missing = array_values(array_diff($ids, array_map('intval', array_column($rows, 'id'))))) {
			throw new \InvalidArgumentException('No ' . $kind . ' comment with id ' . implode(', ', $missing) . '.');
		}

		$list = array_map(fn (array $r): array => $this->pgFormatComment($r, $kind, $itemCol), $rows);

		if (empty($arguments['confirm'])) {
			return ToolResult::json(['dry_run' => true, 'would_delete' => $list, 'note' => 'Call again with confirm: true to delete.']);
		}

		$this->pgRun($actor, function () use ($model, $ids): void {
			$m   = $this->pgModel($model);
			$pks = $ids;

			if (!$m->delete($pks)) {
				throw new \RuntimeException('Phoca Gallery did not delete: ' . $this->pgModelError($m, 'unknown error') . '.');
			}
		});

		$left = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__' . $table) . ' WHERE id IN (' . implode(',', $ids) . ')')->loadColumn() ?: []);

		return ToolResult::json(['ok' => $left === [], 'deleted' => \count($ids) - \count($left), 'not_deleted' => $left], $left !== []);
	}
}
