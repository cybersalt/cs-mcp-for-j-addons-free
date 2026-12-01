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
use CWM\Component\Proclaim\Administrator\Health\HealthResult;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * Proclaim's System Health report (Administration → System Health), from its
 * own HealthRegistry: the same checks, groups, statuses, fixes and quiet marks.
 *
 * The report runs only the passive checks, as CwmhealthModel::getReport() does.
 * Naming one check runs it even when it is active (a server connection test
 * that calls the outside service), as the screen's Test button does
 * (CwmhealthController::test()). Both need core.admin on Proclaim, as
 * CwmhealthController::assertAdmin() does.
 */
final class CheckHealthTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'check_proclaim_health'; }

	public function getDescription(): string
	{
		return 'Run Proclaim\'s System Health checks (environment, database, files, plugins, scheduled tasks, outside services, '
			. 'security, content, configuration) and return each check\'s status (ok, notice, warning, unknown), what it found, '
			. 'how to fix it (with the admin link), and whether a site admin quietened it. Pass group for one group, or check '
			. '(an id from the report) to run one check, including the server connection tests the report leaves "not tested" '
			. '(those contact the outside service). Needs Configure ACL & Options (core.admin) on Proclaim. Quieten a finding '
			. 'with set_proclaim_health_check_quiet.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				// HealthGroup's values, spelled out: the schema is built on every request, Proclaim or not.
				'group'          => ['type' => 'string', 'enum' => ['environment', 'database', 'filesystem', 'dependencies', 'scheduled', 'external', 'security', 'content', 'configuration'], 'description' => 'Only this group.'],
				'check'          => ['type' => 'string', 'description' => 'Run only this check (id from the report, e.g. "filesystem.templatecode-files"). Server connection checks run through test_proclaim_server_connection.'],
				'only_problems'  => ['type' => 'boolean', 'default' => false, 'description' => 'Leave out checks that are ok.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	/** Read-only: the one check that calls an outside service (server connection) is refused here. */
	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireAdmin($actor, 'Proclaim\'s System Health');

		// The active connection test spends platform quota; that is test_proclaim_server_connection's job (not read-only).
		if (str_starts_with(trim((string) ($arguments['check'] ?? '')), 'external.server-connection')) {
			throw new \InvalidArgumentException('Running a server connection check calls the platform and spends its quota, so it is not part of this read-only report. '
				. 'Use test_proclaim_server_connection with the server id instead. Nothing was run.');
		}

		$checks = HealthRegistry::checks();
		$one    = trim((string) ($arguments['check'] ?? ''));
		$group  = trim((string) ($arguments['group'] ?? ''));

		if ($one !== '') {
			$found = null;

			foreach ($checks as $check) {
				if ($check->getId() === $one) {
					$found = $check;
				}
			}

			if ($found === null) {
				throw new \InvalidArgumentException('No Proclaim health check "' . $one . '". Run check_proclaim_health without check for the ids.');
			}

			$row = $this->row($found, HealthRegistry::runOne($one));
			unset($row['weight']);

			return ToolResult::json(['checks' => [$row]]);
		}

		if ($group !== '') {
			$checks = array_values(array_filter($checks, static fn ($c): bool => $c->getGroup()->value === $group));
		}

		$results = HealthRegistry::runPassive($checks);
		$rows    = [];
		$counts  = [];

		foreach ($checks as $check) {
			$result = $results[$check->getId()] ?? null;

			if ($result === null) {
				continue;
			}

			$counts[$result->status->value] = ($counts[$result->status->value] ?? 0) + 1;

			if (!empty($arguments['only_problems']) && !$result->isActionable()) {
				continue;
			}

			$rows[] = $this->row($check, $result);
		}

		// Worst first, as CwmhealthModel::sortRows() orders each group.
		usort($rows, static fn (array $a, array $b): int => [$a['weight'], $a['group']] <=> [$b['weight'], $b['group']]);

		foreach ($rows as &$row) {
			unset($row['weight']);
		}

		unset($row);

		return ToolResult::json([
			'summary' => $counts,
			'checks'  => $rows,
			'note'    => 'Checks marked "not tested" (server connections) run only when named: pass check with their id.',
		]);
	}

	private function row(object $check, HealthResult $result): array
	{
		$row = [
			'id'      => $check->getId(),
			'group'   => $check->getGroup()->value,
			'title'   => $this->pcScrubPaths(trim(strip_tags($check->getTitle()))),
			'status'  => $result->status->value,
			'detail'  => $this->pcScrubPaths(trim(strip_tags($result->detail))),
			'weight'  => $result->status->weight(),
			'passive' => $check->isPassive(),
		];

		if ($result->actionLabel !== null || $result->actionLink !== null) {
			$row['fix'] = array_filter([
				'what' => $result->actionLabel !== null ? trim(strip_tags(Text::_($result->actionLabel))) : null,
				'link' => $this->pcAdminUrl($result->actionLink),
			]);
		}

		if ($result->fingerprint !== '') {
			$row['quiet'] = HealthQuietStore::isQuiet($result);
		}

		return $row;
	}
}
