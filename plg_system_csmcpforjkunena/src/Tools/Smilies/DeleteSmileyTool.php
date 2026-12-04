<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Smilies;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/** Kunena's smiley Delete (SmiliesController::remove()). The image file stays. */
final class DeleteSmileyTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'delete_kunena_smiley'; }

	public function getDescription(): string
	{
		return 'Delete a Kunena smiley (its code then shows as plain text in posts). The image file is left on disk.';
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
		$this->db->setQuery('DELETE FROM ' . $this->db->quoteName('#__kunena_smileys') . ' WHERE id = ' . $id)->execute();
		$gone = $this->kuCount('kunena_smileys', 'id = ' . $id) === 0;

		return ToolResult::json(['ok' => $gone, 'id' => $id, 'deleted' => $gone], !$gone);
	}
}
