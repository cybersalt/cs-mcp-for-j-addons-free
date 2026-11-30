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
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * CwmadminController::clearYoutubeLog(): CwmyoutubeLogHelper::clear(), which
 * deletes the log and its rotated copy. Super Users only (execute() gate).
 */
final class ClearYoutubeLogTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'clear_proclaim_youtube_log'; }

	public function getDescription(): string
	{
		return 'Empty Proclaim\'s YouTube event log (the log file and its rotated copy), as the Admin Center\'s Clear Log button does. '
			. 'Cannot be undone; read it first with get_proclaim_youtube_log. Quota counters are not touched (reset_proclaim_youtube_quota). '
			. 'Needs confirm: true. Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'confirm' => ['type' => 'boolean', 'description' => 'Must be true.'],
			],
			'required'             => ['confirm'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'Clearing the YouTube log');

		if (($arguments['confirm'] ?? false) !== true) {
			throw new \InvalidArgumentException('Clearing the YouTube log cannot be undone. Call again with confirm: true. Nothing was deleted.');
		}

		$entries = \count(CwmyoutubeLogHelper::getEntries(100000));
		$bytes   = CwmyoutubeLogHelper::getFileSize();

		CwmyoutubeLogHelper::clear();

		if (CwmyoutubeLogHelper::getFileSize() !== 0) {
			throw new \RuntimeException('Proclaim could not delete the YouTube log file (check the cache folder is writable).');
		}

		// Proclaim's controller writes no action-log entry for this; one is kept here so the change is traceable.
		$this->pcLog('UPDATED', 'YouTube event log cleared (' . $entries . ' entries)', 'server', 0);

		return ToolResult::json(['ok' => true, 'cleared_entries' => $entries, 'cleared_bytes' => $bytes]);
	}
}
