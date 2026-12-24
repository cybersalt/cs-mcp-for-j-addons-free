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

final class DeleteRedirectsTool extends Fix404ToolBase
{
	protected const NEEDS = ['core.delete'];
	protected const HINT  = 'delete';

	public function getName(): string { return 'delete_fix404_redirects'; }

	public function getDescription(): string
	{
		return 'Delete chosen redirects of Fix 404 Error Links, for good (there is no trash). Needs confirm: true, and says when another redirect then takes the home page or a page in a menu. To switch one off for a while, use set_fix404_redirect_state.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 500, 'description' => 'Ids from list_fix404_redirects.'],
			'confirm' => ['type' => 'boolean', 'description' => 'true to delete them.'],
		], ['ids']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$ids    = $this->fxIds($arguments);
		$rows   = $this->fxRuleRows($ids);
		$before = $this->fxRules();
		$impact = $this->fxImpact($before, array_diff_key($before, $rows), $rows);
		$then   = $this->fxAsk($impact);
		if ($impact['loop'] !== null) {
			$then[] = 'Without them other redirects send visitors ' . $impact['loop'] . '.';
		}
		if (!$this->fxConfirmed($arguments)) {
			throw $this->fxBad('This deletes ' . count($rows) . ' redirect' . (count($rows) === 1 ? '' : 's') . ' for good: '
				. $this->fxSome(array_map(fn ($r) => $r['id'] . ' ' . $this->fxShow((string) $r['source_url']), array_values($rows)), 10) . '. ' . ($then !== [] ? implode(' ', $then) . ' ' : '') . 'Send confirm: true to do it.');
		}
		$this->fxAtomic(function () use ($ids): void {
			$this->db->setQuery($this->fxQuery()->delete($this->db->quoteName('#__fix404errorlinks_redirects'))->where($this->db->quoteName('id') . ' IN (' . implode(',', $ids) . ')'))->execute();
		});
		$this->fxCleanCache();

		return $this->fxAnswer(['ok' => true, 'deleted' => count($ids), 'redirects_left' => $this->fxCount('#__fix404errorlinks_redirects')] + $this->fxFirst('warnings', $then));
	}
}
