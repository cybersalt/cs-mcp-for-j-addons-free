<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Youtube;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmyoutubeLogHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmyoutubeQuota;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\ServerToolTrait;
use Joomla\CMS\User\User;

/**
 * CwmadminController::resetYoutubeQuotaXHR(): CwmyoutubeQuota::resetQuota()
 * plus the same YouTube log line. CwmadminController::execute() is global
 * core.admin, so Super Users only.
 */
final class ResetYoutubeQuotaTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ServerToolTrait;

	public function getName(): string { return 'reset_proclaim_youtube_quota'; }

	public function getDescription(): string
	{
		return 'Reset Proclaim\'s YouTube API quota counter for one YouTube server to zero, as the Admin Center\'s reset button does. Use it when '
			. 'the counter says the quota is used up but Google\'s real quota has reset (or the budget was raised). It does not change Google\'s '
			. 'quota. Super Users only. Logged in the YouTube log and Joomla\'s action log. get_proclaim_youtube_log shows the counters.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'server_id' => ['type' => 'integer', 'description' => 'YouTube server id (list_proclaim_servers type "youtube").'],
			],
			'required'             => ['server_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'Resetting the YouTube quota counter');

		$id  = $this->requirePositiveInt($arguments, 'server_id');
		$row = $this->svServerRow($id, $actor);

		if (strtolower((string) $row['type']) !== 'youtube') {
			throw new \InvalidArgumentException('Server ' . $id . ' is a ' . $row['type'] . ' server; only YouTube servers have a quota counter. Nothing was changed.');
		}

		$before = CwmyoutubeQuota::getUsedToday($id);

		CwmyoutubeQuota::resetQuota($id);
		CwmyoutubeLogHelper::log('info', 'Quota counter reset by administrator', ['server_id' => $id]);

		$after = CwmyoutubeQuota::getUsedToday($id);

		if ($after !== 0) {
			throw new \RuntimeException('Proclaim could not reset the counter (it still reads ' . $after . ' units). Check that media/com_proclaim/youtube_cache is writable.');
		}

		$this->pcLog('UPDATED', (string) $row['server_name'], 'server', $id);

		return ToolResult::json([
			'ok'               => true,
			'server_id'        => $id,
			'used_before'      => $before,
			'used_now'         => $after,
			'remaining'        => CwmyoutubeQuota::getRemaining($id),
			'daily_budget'     => CwmyoutubeQuota::getDailyBudget($id),
		]);
	}
}
