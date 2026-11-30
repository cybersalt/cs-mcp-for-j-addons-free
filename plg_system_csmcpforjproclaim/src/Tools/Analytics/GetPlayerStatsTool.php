<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Analytics;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Lib\Cwmstats;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * The Administration screen's player and popup statistics
 * (CwmadminController::getPlayerStatsXHR() / getPopupStatsXHR() → Cwmstats).
 * Cwmstats renders them as HTML from one private count query; that query is
 * called directly so the numbers come back as numbers. Super User, as
 * CwmadminController::execute() asks global core.admin.
 */
final class GetPlayerStatsTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'get_proclaim_player_stats'; }

	public function getDescription(): string
	{
		return 'How Proclaim\'s published and archived media files are set to play: how many use a direct link, the internal '
			. 'player, embed code or the global default, how many still use the deprecated AV plugin or legacy player, and how '
			. 'they open (inline, popup, squeezebox, global default). The numbers behind Administration → Player settings. '
			. 'Super Users only, like that screen. Change players in bulk with the maintenance tools.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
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
		$this->pcRequireSuperUser($actor, 'Proclaim\'s player statistics');

		$stats = (new \ReflectionMethod(Cwmstats::class, 'getMediaStats'))->invoke(null);
		$n     = static fn (string $k): int => (int) ($stats[$k] ?? 0);

		return ToolResult::json([
			'media_files' => $n('total'),
			'players'     => [
				'direct_link'      => $n('player_none'),
				'internal_player'  => $n('player_internal'),
				'embed_code'       => $n('player_embed'),
				'use_global'       => $n('player_global'),
				'deprecated'       => ['av_plugin' => $n('player_av'), 'legacy_player' => $n('player_legacy')],
			],
			'popups'      => [
				'inline'     => $n('popup_inline'),
				'popup'      => $n('popup_popup'),
				'squeezebox' => $n('popup_squeezebox'),
				'use_global' => $n('popup_none'),
			],
		]);
	}
}
