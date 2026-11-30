<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Locations;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * Locations → Merge: move everything on one or more locations (messages,
 * series, podcasts, servers, templates, template codes, and the group-to-
 * location mapping) onto a target location, then delete the source. Runs
 * CwmlocationModel::merge() per source, as CwmlocationsController::merge() does.
 */
final class MergeLocationsTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'merge_proclaim_locations'; }

	public function getDescription(): string
	{
		return 'Merge Proclaim locations (campuses), like Locations → Merge: everything assigned to each source location '
			. '(messages, series, podcasts, servers, templates, template codes, and its user-group mapping) moves to the target '
			. 'location, then the source location is deleted. The target must be published. Without confirm it returns what '
			. 'each source holds; confirm: true merges and returns how many records moved. Cannot be undone. Needs Edit and '
			. 'Delete on Proclaim, like the Merge button.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'source_ids' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'minItems' => 1, 'maxItems' => 20, 'description' => 'Locations to merge away (deleted afterwards).'],
				'target_id'  => ['type' => 'integer', 'minimum' => 1, 'description' => 'Location that receives everything.'],
				'confirm'    => ['type' => 'boolean', 'description' => 'true to merge. Without it the tool only previews.'],
			],
			'required'             => ['source_ids', 'target_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		// CwmlocationsController::merge() line 115: core.delete and core.edit on com_proclaim.
		if (!$actor->authorise('core.delete', 'com_proclaim') || !$actor->authorise('core.edit', 'com_proclaim')) {
			throw new \RuntimeException('Permission denied: merging locations needs both Edit and Delete on Proclaim (Proclaim → Options → Permissions), the same as Proclaim\'s Merge button.');
		}

		$targetId = (int) ($arguments['target_id'] ?? 0);
		$sources  = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['source_ids'] ?? [])), static fn (int $i): bool => $i > 0)));

		if ($sources === [] || $targetId < 1) {
			throw new \InvalidArgumentException('Pass source_ids (one or more location ids) and target_id.');
		}

		if (\in_array($targetId, $sources, true)) {
			throw new \InvalidArgumentException('The target location cannot also be a source. Nothing was changed.');
		}

		$target = $this->pcRow('#__bsms_locations', $targetId);

		if ($target === null) {
			throw new \InvalidArgumentException('No Proclaim location with id ' . $targetId . '.');
		}

		$this->pcRequireCampusAccess($actor, $target, 'The target location');

		if ((int) $target['published'] !== 1) {
			throw new \InvalidArgumentException('The target location must be published (CwmlocationModel::merge refuses an unpublished one). Publish it first with set_proclaim_location_state.');
		}

		/** @var \CWM\Component\Proclaim\Administrator\Model\CwmlocationModel $model */
		$model = $this->pcModel('Cwmlocation');
		$plan  = [];

		foreach ($sources as $id) {
			$row = $this->pcRow('#__bsms_locations', $id);

			if ($row === null) {
				throw new \InvalidArgumentException('No Proclaim location with id ' . $id . '. Nothing was changed.');
			}

			$this->pcRequireCampusAccess($actor, $row, 'Location ' . $id);
			$this->pcRequireNotCheckedOut($row, $actor, 'Location ' . $id);
			$plan[$id] = ['id' => $id, 'title' => (string) $row['location_text'], 'holds' => $model->getLocationUsage($id)];
		}

		if (($arguments['confirm'] ?? false) !== true) {
			return ToolResult::json([
				'preview' => true,
				'target'  => ['id' => $targetId, 'title' => (string) $target['location_text']],
				'sources' => array_values($plan),
				'note'    => 'Nothing was changed. Each source location is deleted after its content moves. Call again with confirm: true.',
			]);
		}

		$done   = [];
		$errors = [];

		foreach ($plan as $id => $source) {
			try {
				$moved = (int) $model->merge($id, $targetId);
				$gone  = $this->pcRow('#__bsms_locations', $id) === null;
				$done[] = ['id' => $id, 'title' => $source['title'], 'records_moved' => $moved, 'deleted' => $gone];

				$this->pcLog('DELETED', $source['title'], 'location', $id);
			} catch (\Throwable $e) {
				$errors[] = ['id' => $id, 'error' => $this->exceptionTextForClient($e, $actor)];
			}
		}

		if ($done !== []) {
			$this->pcLog('UPDATED', (string) $target['location_text'], 'location', $targetId);
		}

		return ToolResult::json([
			'target'      => ['id' => $targetId, 'title' => (string) $target['location_text'], 'now_holds' => $model->getLocationUsage($targetId)],
			'merged'      => $done,
			'errors'      => $errors,
			'success'     => $errors === [] && !\in_array(false, array_column($done, 'deleted'), true),
		]);
	}
}
