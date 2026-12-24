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

final class DeleteErrorLogsTool extends Fix404ToolBase
{
	protected const NEEDS = ['core.delete'];
	protected const HINT  = 'delete';

	public function getName(): string { return 'delete_fix404_error_logs'; }

	public function getDescription(): string
	{
		return 'Delete chosen entries from the 404 log of Fix 404 Error Links, for good. Needs confirm: true. Redirects stay. A missing page that is asked for again is logged again, with its hits from 1.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 500, 'description' => 'Ids from list_fix404_error_logs.'],
			'confirm' => ['type' => 'boolean', 'description' => 'true to delete them.'],
		], ['ids']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$ids  = $this->fxIds($arguments);
		$rows = $this->fxLogRows($ids);
		if (!$this->fxConfirmed($arguments)) {
			throw $this->fxBad('This deletes ' . count($rows) . ' log ' . (count($rows) === 1 ? 'entry' : 'entries') . ' for good: '
				. $this->fxSome(array_map(fn ($r) => $r['id'] . ' ' . $this->fxShow('/' . $this->fxDecoded($r['error_url'])), array_values($rows)), 10) . '. Send confirm: true to do it.');
		}
		$this->fxAtomic(function () use ($ids): void {
			$this->db->setQuery($this->fxQuery()->delete($this->db->quoteName('#__fix404errorlinks_error404logs'))->where($this->db->quoteName('id') . ' IN (' . implode(',', $ids) . ')'))->execute();
		});

		return ToolResult::json(['ok' => true, 'deleted' => count($ids), 'left_in_log' => $this->fxCount('#__fix404errorlinks_error404logs')]);
	}
}
