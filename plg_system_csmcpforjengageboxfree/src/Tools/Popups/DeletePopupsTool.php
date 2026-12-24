<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class DeletePopupsTool extends EngageboxToolBase
{
	public function getName(): string { return 'delete_engagebox_popups'; }

	public function getDescription(): string
	{
		return 'Deletes trashed EngageBox popups for good, with their statistics. Trash them first with set_engagebox_popup_state. Needs confirm: true.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Ids of popups in the trash.'],
			'confirm' => $this->ebConfirmSchema('what would be deleted'),
		], ['ids']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.delete');
		$ids  = $this->ebIds($arguments['ids']);
		$rows = $this->ebRequireRows($ids);
		foreach ($rows as $row) {
			if ((int) $row['published'] !== -2) {
				$this->ebBad($this->ebName($row) . ' is not in the trash. Only trashed popups can be deleted; trash it first with set_engagebox_popup_state.');
			}
		}
		$all  = $this->ebRows();
		$warn = '';
		foreach ($rows as $id => $row) {
			$used = $this->ebUsedBy($id, array_diff_key($all, $rows));
			if ($used['mirrors'] !== []) {
				$this->ebBad($this->ebName($row) . ' cannot be deleted: its display conditions are used by ' . $this->ebNames($used['mirrors']) . '.');
			}
			$warn .= $used['others'] !== [] ? " Still used: " . implode('; ', $used['others']) . '.' : '';
		}
		$opens = array_sum($this->ebOpens($ids));
		$this->ebRequireConfirm($arguments, 'This deletes for good: ' . $this->ebNames($rows) . ", with $opens counted opens." . $warn);

		$model = $this->ebModel();
		$pks   = $ids;
		if ($this->ebQuiet(static function () use ($model, &$pks) { return $model->delete($pks); }) !== true) {
			throw new McpException(-32603, 'EngageBox did not delete them. ' . $this->ebModelError($model));
		}
		$left = array_keys($this->ebRows($ids));
		$gone = array_values(array_diff($ids, $left));
		if ($gone !== []) {
			$db = $this->db;
			$db->setQuery($db->getQuery(true)->delete($db->quoteName('#__rstbox_logs'))->whereIn($db->quoteName('box'), $gone))->execute();
		}

		return ToolResult::json(array_filter(['ok' => $left === [], 'deleted' => $gone, 'not_deleted' => $left, 'opens_deleted' => $opens], static fn ($v) => $v !== []));
	}
}
