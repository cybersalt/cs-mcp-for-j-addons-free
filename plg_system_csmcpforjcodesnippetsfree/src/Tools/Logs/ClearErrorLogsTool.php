<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Logs;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\CodesnippetsToolBase;
use Joomla\CMS\User\User;

final class ClearErrorLogsTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'clear_code_snippet_error_logs'; }

	public function getDescription(): string
	{
		return 'Deletes error logs of Code Snippets: the ones you name, or all. They are gone for good. Needs the Delete permission on Code Snippets and confirm: true. The last error noted on a snippet itself stays.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([
			'logs'    => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Names from list_code_snippet_error_logs.'],
			'all'     => ['type' => 'boolean', 'description' => 'true instead of logs: every error log.'],
			'confirm' => $this->csConfirmSchema('what would be deleted'),
		]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequire($actor, 'core.delete');
		$all = array_key_exists('all', $arguments) && $this->csBool($arguments['all'], 'all');
		if ($all === array_key_exists('logs', $arguments)) {
			$this->csBad('Send either logs, a list of names, or all: true.');
		}
		if ($all) {
			$names = array_keys($this->csLogFiles());
			if ($names === []) {
				return ToolResult::json(['ok' => true, 'deleted' => [], 'note' => 'There are no error logs.']);
			}
		} else {
			$v = $arguments['logs'];
			if (!is_array($v) || $v === [] || !array_is_list($v) || count($v) > 200) {
				$this->csBad('logs must be a list of names from list_code_snippet_error_logs.');
			}
			$names = array_values(array_unique(array_map(fn ($n) => $this->csLogName($n, 'logs'), $v)));
		}
		$this->csRequireConfirm($arguments, 'This deletes for good ' . count($names) . ' error logs: ' . implode(', ', array_slice($names, 0, 50)) . (count($names) > 50 ? ' and ' . (count($names) - 50) . ' more' : '') . '.');
		$gone = $this->csDeleteLogs($names);

		return ToolResult::json(array_filter([
			'ok'          => count($gone) === count($names),
			'deleted'     => $gone,
			'not_deleted' => array_values(array_diff($names, $gone)),
		], static fn ($v, $k) => $k !== 'not_deleted' || $v !== [], ARRAY_FILTER_USE_BOTH));
	}

	/** Shown in MCP4J's call log; the code never is. */
	public function getSettingsArguments(): array { return ['logs', 'all']; }
}
