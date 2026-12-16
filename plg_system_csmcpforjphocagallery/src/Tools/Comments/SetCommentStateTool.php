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

/** The comment lists' Publish / Unpublish, through the comment models' publish(). */
final class SetCommentStateTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use CommentSupportTrait;

	public function getName(): string { return 'set_phocagallery_comment_state'; }

	public function getDescription(): string
	{
		return 'Publish or unpublish Phoca Gallery category or image comments, as its comment lists do.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'kind'      => $this->pgCommentKindSchema(),
				'ids'       => ['type' => 'array', 'items' => ['type' => 'integer']],
				'published' => ['type' => 'boolean'],
			],
			'required'   => ['kind', 'ids', 'published'],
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

		$this->pgRequire($actor, 'core.edit.state');

		[$kind, $table, , $model] = $this->pgCommentKind($arguments);

		$db    = $this->db;
		$ids   = $this->pgIds($arguments, 'ids', 500);
		$value = (int) (bool) $arguments['published'];
		$found = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__' . $table) . ' WHERE id IN (' . implode(',', $ids) . ')')->loadColumn() ?: []);

		if ($missing = array_values(array_diff($ids, $found))) {
			throw new \InvalidArgumentException('No ' . $kind . ' comment with id ' . implode(', ', $missing) . '.');
		}

		$this->pgRun($actor, function () use ($model, $ids, $value): void {
			$m   = $this->pgModel($model);
			$pks = $ids;

			if (!$m->publish($pks, $value)) {
				throw new \RuntimeException('Phoca Gallery did not change them: ' . $this->pgModelError($m, 'unknown error') . '.');
			}
		});

		$wrong = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__' . $table) . ' WHERE id IN (' . implode(',', $ids) . ') AND published <> ' . $value)->loadColumn() ?: []);

		return ToolResult::json(['ok' => $wrong === [], 'changed' => \count($ids) - \count($wrong), 'not_changed' => $wrong], $wrong !== []);
	}
}
