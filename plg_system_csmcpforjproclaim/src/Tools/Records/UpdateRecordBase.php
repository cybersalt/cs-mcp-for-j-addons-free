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

/** Changes named fields of a record (PATCH), through Proclaim's admin model and form. */
abstract class UpdateRecordBase extends AbstractTool
{
	use ProclaimBootTrait;
	use RecordToolTrait;
	use RecordWriteTrait;

	public function getDescription(): string
	{
		$t = $this->t();

		return 'Change named fields of one Proclaim ' . $t['label'] . '. Only the fields you pass change; the rest keep their '
			. 'stored values. Field names as in Proclaim\'s form (list_proclaim_fields type "' . $this->type() . '"). Needs Edit '
			. '(or Edit Own for your own records) on Proclaim\'s ' . $t['label'] . ' permissions. Without Edit State the '
			. $t['label'] . ' is saved unpublished and marked for review, as Proclaim\'s REST API does. Refuses while someone else '
			. 'has it checked out. Logged in Joomla\'s action log.' . $this->extraDescription();
	}

	protected function extraDescription(): string
	{
		return '';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'id'     => ['type' => 'integer', 'description' => ucfirst($this->t()['label']) . ' id.'],
				'fields' => $this->fieldsSchema(),
			],
			'required'             => ['id', 'fields'],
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
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);
		$this->requireTypeAccess($actor, true);

		$t  = $this->t();
		$id = $this->requirePositiveInt($arguments, 'id');

		if (!\is_array($arguments['fields'] ?? null) || $arguments['fields'] === []) {
			throw new \InvalidArgumentException('Nothing to change: fields must name at least one field.');
		}

		$row = $this->pcRow($t['table'], $id);

		if ($row === null) {
			throw new \InvalidArgumentException('No Proclaim ' . $t['label'] . ' with id ' . $id . '.');
		}

		$this->pcRequireCampusAccess($actor, $row, ucfirst($t['label']) . ' ' . $id);
		$this->pcRequireEdit($actor, $t['section'], $t['table'], $row, $t['label']);
		$this->pcRequireNotCheckedOut($row, $actor, ucfirst($t['label']) . ' ' . $id);

		[, $messages] = $this->saveRecord($arguments['fields'], $row, $actor);

		$saved   = $this->pcRow($t['table'], $id) ?? [];
		$changed = [];

		foreach ($saved as $col => $value) {
			if (!\in_array($col, ['modified', 'modified_by', 'checked_out', 'checked_out_time', 'version'], true) && (string) ($row[$col] ?? '') !== (string) $value) {
				$changed[] = $col;
			}
		}

		$out = ['ok' => true, 'updated' => true, 'changed_columns' => $changed, $this->type() => $this->shapeItem($saved, $actor, true)];

		if ($messages !== []) {
			$out['messages'] = $messages;
		}

		return ToolResult::json($out);
	}
}
