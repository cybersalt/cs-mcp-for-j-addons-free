<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class SetPopupStateTool extends EngageboxToolBase
{
	public function getName(): string { return 'set_engagebox_popup_state'; }

	public function getDescription(): string
	{
		return 'Publishes, unpublishes, archives or trashes EngageBox popups. A published popup shows to visitors right away; one they could not close, that opens again each time it is closed, or that sends them away as it opens, needs confirm: true. A popup another one takes its display conditions from cannot be trashed.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'ids'   => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Popup ids.'],
			'state' => ['type' => 'string', 'enum' => ['published', 'unpublished', 'archived', 'trashed']],
			'confirm' => $this->ebAskSchema(),
		], ['ids', 'state']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.edit.state');
		$name  = $this->ebEnum($arguments['state'], 'state', array_values(self::$ebStates));
		$state = (int) array_search($name, self::$ebStates, true);
		$rows  = $this->ebRequireRows($this->ebIds($arguments['ids']));
		$all   = $state === 1 ? [] : $this->ebRows();
		$warn  = [];
		foreach ($rows as $id => $row) {
			$used = $state === 1 ? ['mirrors' => [], 'others' => []] : $this->ebUsedBy($id, $all);
			$left = array_diff_key($used['mirrors'], $state === -2 ? $rows : []);
			if ($state === -2 && $left !== []) {
				$this->ebBad($this->ebName($row) . ' cannot be trashed: its display conditions are used by ' . $this->ebNames($left) . '.');
			}
			foreach ($used['others'] as $what) {
				$warn[] = 'Uses popup ' . $id . ": $what.";
			}
			if ($state === 1) {
				foreach ($this->ebAdvice(['published' => 1] + $row) as $advice) {
					$warn[] = "Popup $id: " . (is_array($advice) ? implode(' ', $advice) : $advice);
				}
			}
		}
		$change = array_keys(array_filter($rows, static fn ($r) => (int) $r['published'] !== $state));
		$this->ebAskFirst($arguments, array_map(static fn ($id) => ['published' => $state] + $rows[$id], $change));
		if ($change !== []) {
			$this->ebSetState($change, $state);
		}

		return ToolResult::json(array_filter([
			'ok'      => true,
			'state'   => $name,
			'changed' => $change,
			'already' => array_values(array_diff(array_keys($rows), $change)),
			'notes'   => $warn,
		], static fn ($v) => $v !== []));
	}
}
