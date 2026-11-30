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
use Joomla\Registry\Registry;

/**
 * The Admin Center's "YouTube Log" tab (tmpl/cwmadmin/edit.php): today's API
 * quota per published YouTube server and the newest event log entries
 * (CwmyoutubeLogHelper::getEntries()). The Admin Center is for Super Users only
 * (Cwmadmin HtmlView::display()).
 */
final class GetYoutubeLogTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ServerToolTrait;

	public function getName(): string { return 'get_proclaim_youtube_log'; }

	public function getDescription(): string
	{
		return 'Read Proclaim\'s YouTube event log and today\'s YouTube API quota: for each published YouTube server the units used today, '
			. 'the daily budget and what is left (YouTube\'s day resets at midnight Pacific), then the newest log entries (quota warnings, API '
			. 'errors, token refreshes), newest first. Filter by level. Super Users only, as in Proclaim\'s Admin Center. '
			. 'Next: reset_proclaim_youtube_quota, clear_proclaim_youtube_log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'level' => ['type' => 'string', 'enum' => ['info', 'warning', 'error'], 'description' => 'Only entries of this level.'],
				'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 100],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'The YouTube log');

		$level = isset($arguments['level']) && \in_array($arguments['level'], ['info', 'warning', 'error'], true) ? (string) $arguments['level'] : null;
		$limit = $this->pcLimit($arguments, 100, 500);

		$rows = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName(['id', 'server_name', 'params']))
				->from($this->db->quoteName('#__bsms_servers'))
				->where($this->db->quoteName('type') . ' = ' . $this->db->quote('youtube'))
				->where($this->db->quoteName('published') . ' = 1')
				->order($this->db->quoteName('server_name'))
		)->loadAssocList() ?: [];

		$servers = [];

		foreach ($rows as $row) {
			$id     = (int) $row['id'];
			$budget = max(1, (int) (new Registry($row['params']))->get('youtube_daily_quota', 10000));
			$used   = CwmyoutubeQuota::getUsedToday($id);

			$servers[] = [
				'server_id'    => $id,
				'server_name'  => (string) $row['server_name'],
				'daily_budget' => $budget,
				'used_today'   => $used,
				'remaining'    => CwmyoutubeQuota::getRemaining($id),
				'percent_used' => (int) min(100, round($used / $budget * 100)),
			];
		}

		$entries = $this->svScrub(CwmyoutubeLogHelper::getEntries($limit, $level));

		return ToolResult::json([
			'quota_day_note' => 'YouTube\'s quota day runs midnight to midnight Pacific time. The counter is Proclaim\'s own estimate.',
			'servers'        => $servers,
			'log_size_bytes' => CwmyoutubeLogHelper::getFileSize(),
			'count'          => \count($entries),
			'entries'        => $entries,
		]);
	}
}
