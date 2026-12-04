<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Announcements;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncementHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;

/** Kunena's announcement Delete (AnnouncementController::delete()). */
final class DeleteAnnouncementTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'delete_kunena_announcement'; }

	public function getDescription(): string
	{
		return 'Delete a Kunena forum announcement (Kunena\'s own delete). set_kunena_announcement with published: false hides one instead.';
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

		$this->kuRequireUser($actor);

		$id = $this->requirePositiveInt($arguments, 'id');

		$result = $this->kuRun($actor, function () use ($id): array {
			$announcement = KunenaAnnouncementHelper::get($id);

			if (!$announcement->exists()) {
				return ['gone' => true];
			}

			$denied = $announcement->tryAuthorise('delete', null, false);

			if ($denied) {
				return ['error' => 'Kunena refuses this for this account: ' . $denied->getMessage()];
			}

			$announcement->delete();
			$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_ANNOUNCEMENT_DELETE, ['id' => $id]);

			return [];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$gone = $this->kuCount('kunena_announcement', 'id = ' . $id) === 0;

		return ToolResult::json(['ok' => $gone, 'id' => $id, 'deleted' => $gone], !$gone);
	}
}
