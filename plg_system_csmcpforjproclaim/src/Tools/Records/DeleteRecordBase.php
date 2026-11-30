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
use Joomla\CMS\User\User;

/**
 * Deletes one trashed record through the model's delete() (canDelete() per
 * record, plus whatever Proclaim's model removes with it). Like Joomla 6.2.1
 * and Proclaim 10.7.9's API, a record must be in the trash first, and the
 * deletion is logged only once the row is really gone.
 */
abstract class DeleteRecordBase extends AbstractTool
{
	use ProclaimBootTrait;
	use RecordToolTrait;

	public function getDescription(): string
	{
		$t = $this->t();

		return 'Permanently delete one Proclaim ' . $t['label'] . ' that is already in the trash (set its state to trashed first). '
			. 'Needs Delete on Proclaim\'s ' . $t['label'] . ' permissions. Cannot be undone.' . $this->extraDescription();
	}

	protected function extraDescription(): string
	{
		return '';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['id' => ['type' => 'integer', 'description' => ucfirst($this->t()['label']) . ' id.']],
			'required'             => ['id'],
			'additionalProperties' => false,
		];
	}

	/** Opens with Access Web Services alone only where Proclaim's REST API offers the same (ProclaimTypes 'rest'). */
	protected function pcHasRestEquivalent(): bool
	{
		return $this->t()['rest'] === 'rw';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	/** Type hook: refuse a delete Proclaim would leave half done (e.g. records still pointing here). */
	protected function beforeDelete(array $row, User $actor): void
	{
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);
		$this->requireTypeAccess($actor, true);

		$t   = $this->t();
		$id  = $this->requirePositiveInt($arguments, 'id');
		$row = $this->pcRow($t['table'], $id);

		if ($row === null) {
			throw new \InvalidArgumentException('No Proclaim ' . $t['label'] . ' with id ' . $id . '.');
		}

		$this->pcRequireCampusAccess($actor, $row, ucfirst($t['label']) . ' ' . $id);
		$this->pcRequireDelete($actor, $t['section'], $t['table'], $id, $t['label']);
		$this->pcRequireNotCheckedOut($row, $actor, ucfirst($t['label']) . ' ' . $id);

		if (\array_key_exists('published', $row) && (int) $row['published'] !== -2) {
			throw new \RuntimeException(ucfirst($t['label']) . ' ' . $id . ' is ' . $this->pcStateName((int) $row['published'])
				. ', not trashed. Trash it first (set_proclaim_' . str_replace(' ', '_', $t['label']) . '_state), the same rule as Joomla and Proclaim\'s REST API. Nothing was deleted.');
		}

		$this->beforeDelete($row, $actor);

		$title = $t['title'] !== '' ? (string) ($row[$t['title']] ?? '') : '';
		$model = $this->pcModel($t['model']);
		$pks   = [$id];
		$ok    = (bool) $model->delete($pks);

		if ($this->pcRow($t['table'], $id) !== null) {
			throw new \RuntimeException('Proclaim did not delete ' . $t['label'] . ' ' . $id . ': ' . ($this->pcModelErrors($model) ?: 'no reason given') . '. Nothing was deleted.');
		}

		$this->pcLog('DELETED', $title, $t['log'], $id);

		$out = ['ok' => true, 'deleted' => true, 'id' => $id, 'title' => $title];

		if (!$ok) {
			$out['messages'] = ['Proclaim reported a problem after the row was removed: ' . $this->pcModelErrors($model)];
		}

		if ($queued = $this->pcTakeQueuedMessages()) {
			$out['messages'] = array_merge($out['messages'] ?? [], $queued);
		}

		return ToolResult::json($out);
	}
}
