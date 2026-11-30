<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Health\HealthQuietStore;
use CWM\Component\Proclaim\Administrator\Health\HealthRegistry;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * Quieten or restore one health finding, as CwmhealthController::quieten() /
 * restore() do: the check is re-run and its current fingerprint stored, so a
 * finding that changes comes back by itself. core.admin on Proclaim.
 */
final class SetHealthCheckQuietTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'set_proclaim_health_check_quiet'; }

	public function getDescription(): string
	{
		return 'Quieten one Proclaim System Health finding (it stops showing as a dashboard notice until what it found changes) '
			. 'or restore it. Proclaim re-runs the check and remembers what it found now, the same as the Quieten button. '
			. 'Needs Configure ACL & Options (core.admin) on Proclaim. Get check ids from check_proclaim_health. Logged in '
			. 'Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'check' => ['type' => 'string', 'description' => 'Check id from check_proclaim_health.'],
				'quiet' => ['type' => 'boolean', 'description' => 'true quietens it, false restores it.'],
			],
			'required'             => ['check', 'quiet'],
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
		$this->pcRequireAdmin($actor, 'Quietening a health check');

		$id = preg_replace('/[^A-Za-z0-9._-]/', '', $this->requireString($arguments, 'check'));

		if (!\is_bool($arguments['quiet'] ?? null)) {
			throw new \InvalidArgumentException('quiet must be true (quieten) or false (restore).');
		}

		if ($arguments['quiet']) {
			// Re-run rather than trust anything from the caller (CwmhealthController::quieten()).
			$result = HealthRegistry::runOne($id);

			if ($result === null) {
				throw new \InvalidArgumentException('No Proclaim health check "' . $id . '". Run check_proclaim_health for the ids.');
			}

			if ($result->fingerprint === '') {
				return ToolResult::json(['ok' => false, 'check' => $id, 'status' => $result->status->value,
					'error' => 'There is nothing to quieten: this check has no finding right now (it is ' . $result->status->value . ').'], true);
			}

			if (HealthQuietStore::isQuiet($result)) {
				return ToolResult::json(['ok' => true, 'check' => $id, 'quiet' => true, 'changed' => false]);
			}

			HealthQuietStore::quieten($result);

			if (!HealthQuietStore::isQuiet($result)) {
				throw new \RuntimeException('Proclaim did not store the quiet mark (its admin settings may be unreadable). Nothing changed.');
			}

			$this->pcAdminLog('System Health: quietened ' . $id, 'health check');

			return ToolResult::json(['ok' => true, 'check' => $id, 'quiet' => true, 'changed' => true,
				'note' => 'It comes back by itself when what the check finds changes.']);
		}

		if (!\array_key_exists($id, HealthQuietStore::read())) {
			return ToolResult::json(['ok' => true, 'check' => $id, 'quiet' => false, 'changed' => false]);
		}

		HealthQuietStore::restore($id);

		if (\array_key_exists($id, HealthQuietStore::read())) {
			throw new \RuntimeException('Proclaim did not remove the quiet mark. Nothing changed.');
		}

		$this->pcAdminLog('System Health: restored ' . $id, 'health check');

		return ToolResult::json(['ok' => true, 'check' => $id, 'quiet' => false, 'changed' => true]);
	}
}
