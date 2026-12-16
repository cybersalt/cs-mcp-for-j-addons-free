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

/** The comment edit forms (phocagalleryco / phocagallerycoimg), saved by their AdminModels. */
final class UpdateCommentTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use CommentSupportTrait;

	public function getName(): string { return 'update_phocagallery_comment'; }

	public function getDescription(): string
	{
		return 'Edit a Phoca Gallery category or image comment, as its comment edit form does: title, text (your Joomla Text '
			. 'Filters apply), published, date. Send only what changes.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'kind'      => $this->pgCommentKindSchema(),
				'id'        => ['type' => 'integer'],
				'title'     => ['type' => 'string'],
				'comment'   => ['type' => 'string'],
				'published' => ['type' => 'boolean'],
				'date'      => ['type' => 'string', 'description' => 'Y-m-d H:i:s'],
			],
			'required'   => ['kind', 'id'],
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

		$this->pgRequire($actor, 'core.edit', ...(\array_key_exists('published', $arguments) ? ['core.edit.state'] : []));

		[$kind, $table, $itemCol, $model] = $this->pgCommentKind($arguments);

		$db  = $this->db;
		$id  = $this->requirePositiveInt($arguments, 'id');
		$row = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__' . $table) . ' WHERE id = ' . $id)->loadAssoc();

		if (!$row) {
			throw new \InvalidArgumentException('No Phoca Gallery ' . $kind . ' comment with id ' . $id . '.');
		}

		$data    = $row;
		$changed = [];

		foreach (['title', 'comment', 'date'] as $k) {
			if (\array_key_exists($k, $arguments)) {
				$data[$k]  = $k === 'title' ? $this->pgPlain((string) $arguments[$k]) : trim((string) $arguments[$k]);
				$changed[] = $k;
			}
		}

		if (\array_key_exists('title', $arguments) && $data['title'] === '') {
			throw new \InvalidArgumentException('title cannot be empty.');
		}

		if (\array_key_exists('date', $arguments) && !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $data['date'])) {
			throw new \InvalidArgumentException('date must be Y-m-d H:i:s.');
		}

		if (\array_key_exists('published', $arguments)) {
			$data['published'] = (int) (bool) $arguments['published'];
			$changed[]         = 'published';
		}

		if (!$changed) {
			throw new \InvalidArgumentException('Nothing to change.');
		}

		$this->pgRun($actor, function () use ($model, $data): void {
			$m    = $this->pgModel($model);
			$data = $this->pgFilterText($data, ['comment']);

			if (!$m->save($data)) {
				throw new \RuntimeException('Phoca Gallery did not save the comment: ' . $this->pgModelError($m, 'unknown error') . '.');
			}
		});

		$saved = $db->setQuery('SELECT a.*, u.name AS user_name FROM ' . $db->quoteName('#__' . $table) . ' a LEFT JOIN ' . $db->quoteName('#__users') . ' u ON u.id = a.userid WHERE a.id = ' . $id)->loadAssoc();

		return ToolResult::json(['ok' => (bool) $saved, 'changed' => $changed, 'comment' => $saved ? $this->pgFormatComment($saved, $kind, $itemCol) : null]);
	}
}
