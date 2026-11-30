<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Analytics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\ProclaimAdminTrait;
use Joomla\CMS\User\User;

/**
 * The Analytics screen's "import legacy counters" button
 * (CwmanalyticsController::seedLegacy() → CwmanalyticsModel::seedFromLegacy()):
 * monthly analytics rows built from the old hits / plays / downloads counters,
 * replacing any earlier seed. That controller asks only for admin access, so
 * this asks core.manage on Proclaim.
 */
final class SeedAnalyticsFromLegacyTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'seed_proclaim_analytics_from_legacy'; }

	public function getDescription(): string
	{
		return 'Fill Proclaim\'s analytics history from its old counters (message hits, media plays and downloads), as the '
			. 'Analytics screen\'s import button does: one monthly row per message/media file, dated by the message or media '
			. 'date. Earlier seeded rows are replaced, tracked visits are not touched, so running it again is safe. Needs '
			. 'confirm: true and Access Administration Interface on Proclaim. Logged in Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['confirm' => ['type' => 'boolean', 'description' => 'Required.']],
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
		$this->pcRequireRead($actor);

		if (!$actor->authorise('core.manage', 'com_proclaim')) {
			throw new \RuntimeException('Permission denied: this needs Access Administration Interface (core.manage) on Proclaim, as its Analytics screen does.');
		}

		$this->pcRequireConfirm($arguments, 'Seeding replaces the analytics rows an earlier seed made.');

		$before = $this->seedRows();
		$result = $this->pcModel('Cwmanalytics')->seedFromLegacy();
		$after  = $this->seedRows();

		$this->pcAdminLog('Analytics seeded from legacy counters (' . (int) $result['studies'] . ' message rows, ' . (int) $result['media'] . ' media rows)',
			'analytics', 'index.php?option=com_proclaim&view=cwmanalytics');

		return ToolResult::json([
			'ok'                  => true,
			'message_rows'        => (int) $result['studies'],
			'media_rows'          => (int) $result['media'],
			'seed_rows_before'    => $before,
			'seed_rows_now'       => $after,
		]);
	}

	/** Seed rows as seedFromLegacy() recognises them (no device, referrer or country). */
	private function seedRows(): int
	{
		$db = $this->db;

		return (int) $db->setQuery(
			$db->getQuery(true)
				->select('COUNT(*)')
				->from($db->quoteName('#__bsms_analytics_monthly'))
				->where($db->quoteName('device_type') . ' IS NULL')
				->where($db->quoteName('referrer_type') . ' IS NULL')
				->where($db->quoteName('country_code') . ' IS NULL')
		)->loadResult();
	}
}
