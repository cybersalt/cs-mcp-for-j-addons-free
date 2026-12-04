<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Ranks;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/** Kunena's rank Delete (RanksController::remove()). Users holding a deleted special rank fall back to their post-count rank. */
final class DeleteRankTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'delete_kunena_rank'; }

	public function getDescription(): string
	{
		return 'Delete a Kunena user rank (as Kunena\'s admin does). Users who held it as a special rank are reset to "no special '
			. 'rank" so they show their post-count rank again.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.admin');

		$id = $this->requirePositiveInt($arguments, 'id');
		$db = $this->db;

		$db->setQuery('DELETE FROM ' . $db->quoteName('#__kunena_ranks') . ' WHERE rankId = ' . $id)->execute();
		$db->setQuery('UPDATE ' . $db->quoteName('#__kunena_users') . ' SET `rank` = 0 WHERE `rank` = ' . $id)->execute();
		$reset = $db->getAffectedRows();
		$gone  = $this->kuCount('kunena_ranks', 'rankId = ' . $id) === 0;

		return ToolResult::json(['ok' => $gone, 'id' => $id, 'deleted' => $gone, 'users_reset' => $reset], !$gone);
	}
}
