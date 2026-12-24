<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Statistics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class ClearStatisticsTool extends EngageboxToolBase
{
	public function getName(): string { return 'clear_engagebox_statistics'; }

	public function getDescription(): string
	{
		return 'Deletes the counted opens of EngageBox popups, as the Reset Statistics button does. That also resets limits on how often a popup may open per visitor. Needs confirm: true.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Popup ids.'],
			'confirm' => $this->ebConfirmSchema('how many counted opens would be deleted'),
		], ['ids']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.edit.state');
		$ids   = $this->ebIds($arguments['ids']);
		$rows  = $this->ebRequireRows($ids);
		$count = $this->countRows($ids);
		$this->ebRequireConfirm($arguments, "This deletes $count statistics records for good, of " . $this->ebNames($rows) . '.');

		$db = $this->db;
		$db->setQuery($db->getQuery(true)->delete($db->quoteName('#__rstbox_logs'))->whereIn($db->quoteName('box'), $ids))->execute();
		$left = $this->countRows($ids);

		return ToolResult::json(['ok' => $left === 0, 'popups' => $ids, 'deleted' => $count - $left]);
	}

	private function countRows(array $ids): int
	{
		$db = $this->db;

		return (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__rstbox_logs'))->whereIn($db->quoteName('box'), $ids))->loadResult();
	}
}
