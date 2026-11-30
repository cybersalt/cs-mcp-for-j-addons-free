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
 * Publish / unpublish / archive / trash through the model's publish(), which
 * asks canEditState() per record, as Proclaim's list-screen buttons do.
 */
abstract class SetRecordStateBase extends AbstractTool
{
	use ProclaimBootTrait;
	use RecordToolTrait;

	public function getDescription(): string
	{
		$t = $this->t();

		return 'Publish, unpublish, archive or trash Proclaim ' . $t['label'] . ' records (up to 50 ids). Needs Edit State on '
			. 'Proclaim\'s ' . $t['label'] . ' permissions. Trash first to delete with delete_proclaim_' . str_replace(' ', '_', $t['label'])
			. '. Publishing clears the "waiting for review" mark. Logged in Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'ids'   => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 50],
				'state' => ['type' => 'string', 'enum' => ['published', 'unpublished', 'archived', 'trashed']],
			],
			'required'             => ['ids', 'state'],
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

		$t     = $this->t();
		$state = $this->pcParseState($arguments['state'] ?? '');
		$ids   = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['ids'] ?? [])), static fn (int $i): bool => $i > 0)));

		if ($ids === [] || \count($ids) > 50) {
			throw new \InvalidArgumentException('ids must list 1 to 50 record ids.');
		}

		$done    = [];
		$refused = [];

		foreach ($ids as $id) {
			try {
				$row = $this->pcRow($t['table'], $id);

				if ($row === null) {
					throw new \InvalidArgumentException('not found');
				}

				$this->pcRequireCampusAccess($actor, $row, ucfirst($t['label']) . ' ' . $id);
				$this->pcRequireEditState($actor, $t['section'], $t['table'], $id, $t['label']);
				$this->pcRequireNotCheckedOut($row, $actor, ucfirst($t['label']) . ' ' . $id);

				if ((int) ($row['published'] ?? -99) === $state) {
					$done[] = ['id' => $id, 'state' => $this->pcStateName($state), 'changed' => false];
					continue;
				}

				$model = $this->pcModel($t['model']);
				$pks   = [$id];

				if (!$model->publish($pks, $state)) {
					throw new \RuntimeException($this->pcModelErrors($model) ?: 'Proclaim refused the change.');
				}

				$after = $this->pcRow($t['table'], $id);

				if ((int) ($after['published'] ?? -99) !== $state) {
					throw new \RuntimeException('Proclaim reported success but the record is still ' . $this->pcStateName((int) ($after['published'] ?? 0)) . '.');
				}

				// Proclaim's own per-state keys (COM_PROCLAIM_ACTION_LOG_ITEM_PUBLISHED, ...).
				$this->pcLog(strtoupper($this->pcStateName($state)), $t['title'] !== '' ? (string) ($after[$t['title']] ?? '') : '', $t['log'], $id);
				$done[] = ['id' => $id, 'state' => $this->pcStateName($state), 'changed' => true];
			} catch (\Throwable $e) {
				$refused[] = ['id' => $id, 'reason' => $this->exceptionTextForClient($e, $actor)];
			}
		}

		return ToolResult::json(['ok' => $refused === [], 'done' => $done, 'refused' => $refused], $done === [] && $refused !== []);
	}
}
