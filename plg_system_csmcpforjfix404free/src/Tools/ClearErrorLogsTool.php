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

final class ClearErrorLogsTool extends Fix404ToolBase
{
	protected const NEEDS = ['core.delete'];
	protected const HINT  = 'delete';

	public function getName(): string { return 'clear_fix404_error_logs'; }

	public function getDescription(): string
	{
		return 'Empty the whole 404 log of Fix 404 Error Links, for good. Needs confirm: true. Redirects stay.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema(['confirm' => ['type' => 'boolean', 'description' => 'true to delete every log entry.']]);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$count = $this->fxCount('#__fix404errorlinks_error404logs');
		if (!$this->fxConfirmed($arguments)) {
			throw $this->fxBad('This deletes all ' . $count . ' entries of the 404 log for good. Send confirm: true to do it.');
		}
		$this->db->setQuery($this->fxQuery()->delete($this->db->quoteName('#__fix404errorlinks_error404logs')))->execute();

		return ToolResult::json(['ok' => true, 'deleted' => $this->db->getAffectedRows(), 'left_in_log' => $this->fxCount('#__fix404errorlinks_error404logs')]);
	}
}
