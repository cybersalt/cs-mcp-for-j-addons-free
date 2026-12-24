<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Items;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\GsdToolBase;
use Joomla\CMS\User\User;

final class DeleteItemsTool extends GsdToolBase
{
	public function getName(): string { return 'delete_gsd_items'; }

	public function getDescription(): string
	{
		return 'Deletes trashed Google Structured Data items for good. Trash them first with set_gsd_item_state. Needs confirm: true.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->gsSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Ids of items in the trash.'],
			'confirm' => $this->gsConfirmSchema('what would be deleted'),
		], ['ids']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->gsRequire($actor, 'core.delete');
		$ids  = $this->gsIds($arguments['ids']);
		$rows = $this->gsRequireRows($ids);
		foreach ($rows as $row) {
			if ((int) $row['state'] !== -2) {
				$this->gsBad($this->gsName($row) . ' is not in the trash. Only trashed items can be deleted; trash it first with set_gsd_item_state.');
			}
		}
		$this->gsRequireConfirm($arguments, 'This deletes for good: ' . $this->gsNames($rows) . '.');

		$model = $this->gsModel('item');
		$pks   = $ids;
		if ($this->gsQuiet(static function () use ($model, &$pks) { return $model->delete($pks); }) !== true) {
			throw new McpException(-32603, 'Google Structured Data did not delete them. ' . $this->gsModelError($model));
		}
		$left = array_keys($this->gsRows($ids));

		return ToolResult::json(array_filter(['ok' => $left === [], 'deleted' => array_values(array_diff($ids, $left)), 'not_deleted' => $left], static fn ($v) => $v !== []));
	}
}
