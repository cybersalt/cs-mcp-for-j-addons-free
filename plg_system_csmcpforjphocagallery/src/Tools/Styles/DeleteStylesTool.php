<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Styles;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** The style list's Delete (the style model's delete(), which deletes the CSS file too). */
final class DeleteStylesTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use StyleSupportTrait;

	public function getName(): string { return 'delete_phocagallery_styles'; }

	public function getDescription(): string
	{
		return 'Delete Phoca Gallery styles and their CSS files, as its Styles list does. Deleting a "main" style removes CSS the '
			. 'gallery needs, so main styles are refused unless include_main is true (unpublish one instead). Without confirm: '
			. 'true it only lists them.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'          => ['type' => 'array', 'items' => ['type' => 'integer']],
				'include_main' => ['type' => 'boolean'],
				'confirm'      => ['type' => 'boolean'],
			],
			'required'   => ['ids'],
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

		$ids   = $this->pgIds($arguments);
		$rows  = [];

		foreach ($ids as $id) {
			$row = $this->pgStyleRow($id);

			if (!$row) {
				throw new \InvalidArgumentException('No Phoca Gallery style with id ' . $id . '.');
			}

			if ((int) $row['type'] === 1 && empty($arguments['include_main'])) {
				throw new \InvalidArgumentException('Style ' . $id . ' ("' . $row['title'] . '") is a main style Phoca Gallery needs. Unpublish it with set_phocagallery_style, or send include_main: true.');
			}

			$rows[] = $row;
		}

		$list = array_map(fn (array $r): array => $this->pgFormatStyle($r), $rows);

		if (empty($arguments['confirm'])) {
			return ToolResult::json(['dry_run' => true, 'would_delete' => $list, 'note' => 'Call again with confirm: true to delete the rows and their CSS files.']);
		}

		$this->pgRun($actor, function () use ($ids): void {
			$model = $this->pgModel('PhocaGalleryEf');
			$pks   = $ids;

			if (!$model->delete($pks)) {
				throw new \RuntimeException('Phoca Gallery did not delete: ' . $this->pgModelError($model, 'unknown error') . '.');
			}
		});

		$left = array_values(array_filter($ids, fn (int $id): bool => $this->pgStyleRow($id) !== null));

		return ToolResult::json(['ok' => $left === [], 'deleted' => array_values(array_filter($list, static fn (array $s): bool => !\in_array($s['id'], $left, true))), 'not_deleted' => $left], $left !== []);
	}
}
