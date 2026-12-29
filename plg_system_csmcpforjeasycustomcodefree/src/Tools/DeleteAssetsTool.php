<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class DeleteAssetsTool extends EasycustomcodeToolBase
{
	protected const WHEN_OFF = true;

	public function getName(): string { return 'delete_easycustomcode_assets'; }

	public function getDescription(): string
	{
		return 'Delete codes with their files and page rules, for good: there is no trash and there are no old versions. Always asks for a yes and names every code. Switching off with set_easycustomcode_state stops a code and keeps it.';
	}

	public function getInputSchema(): array
	{
		return $this->ecSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 50],
			'confirm' => ['type' => 'boolean', 'default' => false],
		], ['ids']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$ids    = $this->ecIds($arguments);
		$before = $this->ecRows();
		$after  = $before;
		foreach ($ids as $id) {
			$this->ecRow($before, $id);
			unset($after[$id]);
		}
		$done = $this->ecApply($arguments, $before, $after, function () use ($ids): array {
			foreach ($ids as $id) {
				$this->ecRemove($id);
			}

			return [];
		});

		return ToolResult::json(['done' => 'Deleted: asset ' . implode(', ', $ids) . '.', 'left' => count($done['rows'])] + $this->ecOutcome($done));
	}
}
