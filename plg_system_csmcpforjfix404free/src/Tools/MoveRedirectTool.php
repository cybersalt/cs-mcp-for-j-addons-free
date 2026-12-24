<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class MoveRedirectTool extends Fix404ToolBase
{
	protected const NEEDS = ['core.edit'];
	protected const HINT  = 'overwrite';

	public function getName(): string { return 'move_fix404_redirect'; }

	public function getDescription(): string
	{
		return 'Change the order in which the redirects of Fix 404 Error Links run. The first one that matches wins, so exact ones belong before patterns. Give the new position (1 = first). Every redirect gets an order number of its own. Asks for confirm when the home page or a page in a menu would be taken in the new order.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema([
			'id'       => ['type' => 'integer'],
			'position' => ['type' => 'integer', 'minimum' => 1, 'description' => '1 = first. A number past the end means last.'],
			'confirm'  => ['type' => 'boolean', 'description' => 'true when the new order takes the home page or a page in a menu.'],
		], ['id', 'position']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$db       = $this->db;
		$id       = $this->fxInt($arguments, 'id', 1, 4294967295) ?? throw $this->fxBad('id is required.');
		$position = $this->fxInt($arguments, 'position', 1, PHP_INT_MAX) ?? throw $this->fxBad('position is required.');
		$row      = $this->fxRuleRows([$id])[$id];
		$rules    = $this->fxRules();
		$before   = (int) array_search($id, array_keys($rules), true) + 1;
		$order    = array_values(array_diff(array_keys($rules), [$id]));
		array_splice($order, min($position, count($rules)) - 1, 0, [$id]);
		$all = [];
		foreach ($order as $index => $key) {
			$all[$key] = ['ordering' => $index] + $rules[$key];
		}
		$confirmed = $this->fxConfirmed($arguments);
		$impact    = $this->fxImpact($rules, $all, [$row]);
		if ($impact['loop'] !== null) {
			throw $this->fxBad('In that order redirects would send visitors ' . $impact['loop'] . '.');
		}
		$warnings = $this->fxAsk($impact);
		if ($warnings !== [] && !$confirmed) {
			throw $this->fxBad(implode(' ', $warnings) . ' Send confirm: true to do it anyway.');
		}
		$this->fxAtomic(function () use ($db, $order, $rules): void {
			foreach ($order as $index => $key) {
				if ((int) $rules[$key]['ordering'] !== $index) {
					$db->setQuery($this->fxQuery()->update($db->quoteName('#__fix404errorlinks_redirects'))->set($db->quoteName('ordering') . ' = ' . $index)->where($db->quoteName('id') . ' = ' . $key))->execute();
				}
			}
		});
		$this->fxCleanCache();
		$now = array_keys($this->fxRules());

		return $this->fxAnswer(['ok' => true, 'id' => $id, 'position_before' => $before, 'position' => (int) array_search($id, $now, true) + 1, 'total' => count($now)]
			+ ($warnings !== [] ? ['warnings' => $warnings] : []));
	}
}
