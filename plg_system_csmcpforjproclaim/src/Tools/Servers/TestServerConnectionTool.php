<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * The "Test Connection" button on a server's form (the add-ons' testApi
 * action), through CWMAddon::testConnection($serverId), which uses the stored
 * credentials instead of a key posted from the form. Proclaim's addonAjax asks
 * only core.manage; Edit on the server is asked here as well, because the test
 * acts with the server's credentials and spends its API quota.
 */
final class TestServerConnectionTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ServerToolTrait;

	public function getName(): string { return 'test_proclaim_server_connection'; }

	public function getDescription(): string
	{
		return 'Test a server\'s saved credentials against its platform (YouTube, Vimeo, Wistia, Resi), as the Test Connection button on the '
			. 'server\'s form does. Returns success or the platform\'s error (e.g. no API key configured, key rejected). A YouTube test spends '
			. '1 unit of the day\'s API quota. Needs Edit on Proclaim\'s server permissions. Contacts the platform.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['server_id' => ['type' => 'integer', 'description' => 'Server id.']],
			'required'             => ['server_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		// Not read-only: each call is counted against the server's daily YouTube API quota (CwmyoutubeQuota::recordUsage).
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$id  = $this->requirePositiveInt($arguments, 'server_id');
		$row = $this->svServerRow($id, $actor);
		$this->pcRequireEdit($actor, 'server', '#__bsms_servers', $row, 'server');

		$type  = strtolower((string) $row['type']);
		$addon = $this->svAddon($type);

		if ($addon === null || !$addon->supportsConnectionTest()) {
			$testable = array_values(array_filter(array_keys($this->svTypes()), function (string $t): bool {
				$a = $this->svAddon($t);

				return $a !== null && $a->supportsConnectionTest();
			}));

			throw new \InvalidArgumentException('A ' . $type . ' server has no connection test in Proclaim. Testable types: ' . implode(', ', $testable) . '.');
		}

		$level = ob_get_level();
		ob_start();

		try {
			$result = $addon->testConnection($id);
		} catch (\Throwable $e) {
			$result = ['success' => false, 'error' => $e->getMessage()];
		} finally {
			while (ob_get_level() > $level) {
				ob_end_clean();
			}
		}

		$result = $this->svScrub(\is_array($result) ? $result : []);

		return ToolResult::json(['server_id' => $id, 'type' => $type, 'success' => !empty($result['success'])] + $result);
	}
}
