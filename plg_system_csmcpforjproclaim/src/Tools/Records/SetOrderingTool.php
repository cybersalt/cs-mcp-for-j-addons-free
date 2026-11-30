<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimTypes;
use Joomla\CMS\User\User;

/**
 * Drag-and-drop ordering on Proclaim's lists (AdminController::saveorder() →
 * the type's model saveorder(): media files within their message through
 * CwmmediafileModel::getReorderConditions(), messages through
 * CwmmessageModel::saveorder()). The order is not a form field, so this is
 * the only way to set it. Edit State on each record is required here, as
 * Joomla's AdminModel::saveorder() requires (CwmmessageModel's override does
 * not check, which is weaker than every other list).
 */
final class SetOrderingTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'set_proclaim_ordering'; }

	public function getDescription(): string
	{
		return 'Put Proclaim records in a manual order, like dragging rows on a Proclaim list: pass the ids in the order you '
			. 'want (e.g. a message\'s media files, which play and list in this order; or teachers, series, messages). Proclaim '
			. 'then renumbers each group (media files per message). Needs Edit State on each record. Returns the stored order.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'type' => ['type' => 'string', 'enum' => ['message', 'mediafile', 'teacher', 'serie', 'location', 'messagetype', 'playlist']],
				'ids'  => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 200, 'description' => 'Record ids, first = top.'],
			],
			'required'             => ['type', 'ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$t   = ProclaimTypes::get((string) ($arguments['type'] ?? ''));
		$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['ids'] ?? [])))));

		if ($ids === [] || \count($ids) > 200) {
			throw new \InvalidArgumentException('ids must list 1 to 200 record ids, in the order wanted.');
		}

		if (!isset($this->db->getTableColumns($t['table'], false)['ordering'])) {
			throw new \InvalidArgumentException('Proclaim ' . $t['label'] . ' records have no manual order.');
		}

		$rows = [];

		foreach ($ids as $id) {
			$row = $this->pcRow($t['table'], $id);

			if ($row === null) {
				throw new \InvalidArgumentException('No Proclaim ' . $t['label'] . ' with id ' . $id . '. Nothing was changed.');
			}

			$this->pcRequireCampusAccess($actor, $row, ucfirst($t['label']) . ' ' . $id);
			$this->pcRequireEditState($actor, $t['section'], $t['table'], $id, $t['label']);
			$this->pcRequireNotCheckedOut($row, $actor, ucfirst($t['label']) . ' ' . $id);
			$rows[$id] = $row;
		}

		// The list posts the positions it shows, 1..n.
		$model = $this->pcModel($t['model']);
		$order = range(1, \count($ids));

		if (!$model->saveorder($ids, $order)) {
			throw new \RuntimeException('Proclaim did not save the order: ' . ($this->pcModelErrors($model) ?: 'no reason given') . '.');
		}

		$out = [];

		foreach ($ids as $id) {
			$now   = $this->pcRow($t['table'], $id) ?? [];
			$out[] = ['id' => $id, 'ordering' => (int) ($now['ordering'] ?? 0)];

			if ((int) ($now['ordering'] ?? 0) !== (int) $rows[$id]['ordering']) {
				$this->pcLog('UPDATED', $t['title'] !== '' ? (string) ($now[$t['title']] ?? '') : '', $t['log'], $id);
			}
		}

		return ToolResult::json(['type' => $t['type'], 'order' => $out]);
	}
}
