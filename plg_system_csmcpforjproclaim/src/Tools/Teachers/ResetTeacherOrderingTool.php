<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Teachers;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\MaintenanceSupport;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Teachers → Reset Ordering: number every teacher 1, 2, 3... in alphabetical
 * order of name. CwmteachersController::resetOrdering() (lines 80-106) does
 * this inline, so it is reproduced here.
 */
final class ResetTeacherOrderingTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;

	public function getName(): string { return 'reset_proclaim_teacher_ordering'; }

	public function getDescription(): string
	{
		return 'Reset the order of all Proclaim teachers to alphabetical by name (1, 2, 3...), like Teachers → Reset Ordering. '
			. 'Without confirm it returns the current and the new order; confirm: true applies it. Needs Edit State on Proclaim\'s '
			. 'teachers, the permission that shows the button.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['confirm' => $this->mtConfirmProperty('renumber every teacher')],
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
		// Cwmteachers HtmlView shows the button only with core.edit.state.
		$this->pcRequireEditState($actor, 'teacher', '#__bsms_teachers', 0, 'teacher');

		$db   = $this->db;
		$rows = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName(['id', 'teachername', 'ordering']))
				->from($db->quoteName('#__bsms_teachers'))
				->order($db->quoteName('teachername') . ' ASC')
		)->loadAssocList();

		$plan = [];

		foreach ($rows ?: [] as $index => $row) {
			$plan[] = ['id' => (int) $row['id'], 'name' => (string) $row['teachername'], 'ordering_now' => (int) $row['ordering'], 'ordering_new' => $index + 1];
		}

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json(['preview' => true, 'teachers' => $plan, 'note' => 'Nothing was changed. Call again with confirm: true.']);
		}

		foreach ($plan as $item) {
			$id       = $item['id'];
			$ordering = $item['ordering_new'];
			$db->setQuery(
				$db->getQuery(true)
					->update($db->quoteName('#__bsms_teachers'))
					->set($db->quoteName('ordering') . ' = :ordering')
					->where($db->quoteName('id') . ' = :id')
					->bind(':ordering', $ordering, ParameterType::INTEGER)
					->bind(':id', $id, ParameterType::INTEGER)
			)->execute();
		}

		$after = array_map('intval', $db->setQuery(
			$db->getQuery(true)->select($db->quoteName(['id', 'ordering']))->from($db->quoteName('#__bsms_teachers'))
		)->loadAssocList('id', 'ordering') ?: []);

		$wrong = array_filter($plan, static fn (array $p): bool => ($after[$p['id']] ?? null) !== $p['ordering_new']);

		$this->mtLog('teacher ordering reset to alphabetical (' . \count($plan) . ' teachers)');

		return ToolResult::json(['teachers_renumbered' => \count($plan), 'success' => $wrong === [], 'teachers' => $plan]);
	}
}
