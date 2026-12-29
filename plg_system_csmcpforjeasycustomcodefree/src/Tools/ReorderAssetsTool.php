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

final class ReorderAssetsTool extends EasycustomcodeToolBase
{
	public function getName(): string { return 'reorder_easycustomcode_assets'; }

	public function getDescription(): string
	{
		return 'Put the assets in another order. Send the ids of all assets, first to last. The order counts between codes of the same type and position: later CSS wins over earlier CSS, and a script can need one that is loaded before it. On the free edition only the first published code of each type and position runs, so the order decides which one. Asks for a yes when it changes something on the site.';
	}

	public function getInputSchema(): array
	{
		return $this->ecSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 1000, 'description' => 'Every asset once, in the new order.'],
			'confirm' => ['type' => 'boolean', 'default' => false],
		], ['ids']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$ids    = $this->ecIds($arguments, 'ids', 1000);
		$before = $this->ecRows();
		if (count($ids) !== count($arguments['ids'])) {
			throw $this->ecBad('ids names an asset twice.');
		}
		foreach ($ids as $id) {
			$this->ecRow($before, $id);
		}
		$left = array_diff(array_keys($before), $ids);
		if ($left !== []) {
			throw $this->ecBad('ids must name every asset. Missing: ' . implode(', ', $left) . '.');
		}
		if ($ids === array_keys($before)) {
			return ToolResult::json(['done' => 'Nothing to do: that is the order they are in.']);
		}
		$after = [];
		foreach ($ids as $id) {
			$after[$id] = $before[$id];
		}
		$db   = $this->db;
		$done = $this->ecApply($arguments, $before, $after, function () use ($db, $ids): array {
			$cases = '';
			foreach ($ids as $place => $id) {
				$cases .= ' WHEN ' . $id . ' THEN ' . ($place + 1);
			}
			$db->setQuery('UPDATE ' . $db->quoteName('#__easycustomcode_assets') . ' SET ' . $db->quoteName('ordering') . ' = CASE ' . $db->quoteName('id') . $cases . ' END WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', $ids) . ')')->execute();

			return [];
		});

		return ToolResult::json(['done' => 'New order: asset ' . implode(', ', array_keys($done['rows'])) . '.', 'old_order' => array_keys($before)] + $this->ecOutcome($done));
	}
}
