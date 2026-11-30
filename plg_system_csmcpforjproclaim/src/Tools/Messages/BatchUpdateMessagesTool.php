<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmstudyteacherHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * The Messages list's Batch dialog (CwmmessageController::batch() →
 * CwmmessageModel::batch()): access level, language, teacher (added to the
 * credits, or replacing them: batchTeacher()'s teacher_mode), series, message
 * type and location (batchLocation() refuses a location outside the user's).
 * Run through the model with the contexts FormController::batch() builds, so
 * its own per-row core.edit check applies on top of the checks here.
 */
final class BatchUpdateMessagesTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MessageSupportTrait;

	public function getName(): string { return 'batch_update_proclaim_messages'; }

	public function getDescription(): string
	{
		return 'Change several Proclaim messages at once, like the Batch button on the Messages list: access level, language, '
			. 'teacher (added to each message\'s teachers, or with teacher_mode "replace" replacing them), series, message type, '
			. 'location. Pass at least one change. Needs Edit on each message and confirm: true. Returns each message\'s values '
			. 'after the change.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'ids'             => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 100, 'description' => 'Message ids.'],
				'access'          => ['type' => 'integer', 'description' => 'Access level id (list_access_levels).'],
				'language'        => ['type' => 'string', 'description' => 'Language tag, or "*" for all.'],
				'teacher_id'      => ['type' => 'integer', 'description' => 'Teacher to add (or set, with teacher_mode replace).'],
				'teacher_mode'    => ['type' => 'string', 'enum' => ['add', 'replace'], 'default' => 'add'],
				'series_id'       => ['type' => 'integer'],
				'message_type_id' => ['type' => 'integer'],
				'location_id'     => ['type' => 'integer'],
				'confirm'         => ['type' => 'boolean', 'description' => 'Must be true.'],
			],
			'required'             => ['ids', 'confirm'],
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

		$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['ids'] ?? [])))));

		if ($ids === [] || \count($ids) > 100) {
			throw new \InvalidArgumentException('ids must list 1 to 100 message ids.');
		}

		// $commands as the Batch dialog posts them (batch[...]); "empty" means "no change" there.
		$commands = [];
		$map      = ['access' => 'assetgroup_id', 'teacher_id' => 'teacher', 'series_id' => 'series', 'message_type_id' => 'messageType', 'location_id' => 'location'];

		foreach ($map as $arg => $cmd) {
			if (isset($arguments[$arg])) {
				if ((int) $arguments[$arg] <= 0) {
					throw new \InvalidArgumentException($arg . ' must be a positive id (Proclaim\'s batch cannot clear it). Nothing was changed.');
				}

				$commands[$cmd] = (string) (int) $arguments[$arg];
			}
		}

		if (isset($arguments['language']) && trim((string) $arguments['language']) !== '') {
			$commands['language_id'] = preg_replace('/[^A-Za-z0-9*\-]/', '', (string) $arguments['language']);
		}

		if ($commands === []) {
			throw new \InvalidArgumentException('Nothing to change: pass access, language, teacher_id, series_id, message_type_id and/or location_id.');
		}

		if (isset($commands['teacher'])) {
			$commands['teacher_mode'] = ($arguments['teacher_mode'] ?? 'add') === 'replace' ? 'r' : 'a';

			if ($this->pcRow('#__bsms_teachers', (int) $commands['teacher']) === null) {
				throw new \InvalidArgumentException('No Proclaim teacher with id ' . $commands['teacher'] . '. Nothing was changed.');
			}
		}

		foreach (['series' => ['#__bsms_series', 'series'], 'messageType' => ['#__bsms_message_type', 'message type'], 'location' => ['#__bsms_locations', 'location']] as $cmd => [$table, $label]) {
			if (isset($commands[$cmd]) && $this->pcRow($table, (int) $commands[$cmd]) === null) {
				throw new \InvalidArgumentException('No Proclaim ' . $label . ' with id ' . $commands[$cmd] . '. Nothing was changed.');
			}
		}

		$rows = [];

		foreach ($ids as $id) {
			$row = $this->pcRow('#__bsms_studies', $id);

			if ($row === null) {
				throw new \InvalidArgumentException('No Proclaim message with id ' . $id . '. Nothing was changed.');
			}

			$this->pcRequireCampusAccess($actor, $row, 'Message ' . $id);
			$this->pcRequireEdit($actor, 'message', '#__bsms_studies', $row, 'message');
			$this->pcRequireNotCheckedOut($row, $actor, 'Message ' . $id);
			$rows[$id] = $row;
		}

		if (($arguments['confirm'] ?? false) !== true) {
			throw new \InvalidArgumentException('Pass confirm: true to apply ' . json_encode($commands) . ' to ' . \count($ids) . ' message(s). Nothing was changed.');
		}

		// FormController::batch(): contexts are option.context.id.
		$contexts = [];

		foreach ($ids as $id) {
			$contexts[$id] = 'com_proclaim.cwmmessage.' . $id;
		}

		$model = $this->pcModel('Cwmmessage');

		if (!$model->batch($commands, $ids, $contexts)) {
			throw new \RuntimeException('Proclaim\'s batch refused: ' . ($this->pcModelErrors($model) ?: 'no reason given') . '. Some messages may have changed; check them with get_proclaim_message.');
		}

		CwmstudyteacherHelper::resetCache();
		$out = [];

		foreach ($ids as $id) {
			$now = $this->pcRow('#__bsms_studies', $id) ?? [];
			$this->pcLog('UPDATED', (string) ($now['studytitle'] ?? ''), 'message', $id);

			$out[] = [
				'id'          => $id,
				'title'       => $now['studytitle'] ?? null,
				'access'      => (int) ($now['access'] ?? 0),
				'language'    => $now['language'] ?? null,
				'series_id'   => (int) ($now['series_id'] ?? 0),
				'messagetype' => (int) ($now['messagetype'] ?? 0),
				'location_id' => isset($now['location_id']) ? (int) $now['location_id'] : null,
				'teachers'    => array_map(static fn (object $t): int => (int) $t->teacher_id, CwmstudyteacherHelper::getTeachersForStudy($id)),
			];
		}

		return ToolResult::json(['ok' => true, 'applied' => $commands, 'messages' => $out, 'notices' => $this->pcTakeQueuedMessages()]);
	}
}
