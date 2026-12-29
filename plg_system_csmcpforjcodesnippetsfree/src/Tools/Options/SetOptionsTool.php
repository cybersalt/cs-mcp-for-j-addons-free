<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Options;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\CodesnippetsToolBase;
use Joomla\CMS\User\User;

final class SetOptionsTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'set_code_snippets_options'; }

	public function getDescription(): string
	{
		return 'Changes Code Snippets\' own Options. Only what you send changes. Switching one of them off needs confirm: true. With both off nobody hears about a snippet that was switched off after an error, except in the list of snippets. Needs "Configure Options Only" or "Configure ACL & Options" on Code Snippets.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([
			'log_errors'   => ['type' => 'boolean', 'description' => 'Write a log when Code Snippets switches a snippet off after an error. The log holds the request of the visitor.'],
			'notify_admin' => ['type' => 'boolean', 'description' => 'Send a mail to the address of the site (Global Configuration) when that happens.'],
			'confirm'      => $this->csConfirmSchema('what would be switched off'),
		]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequireOptions($actor);
		$sent = array_diff_key($arguments, ['confirm' => 1]);
		if ($sent === []) {
			$this->csBad('Say what to change: log_errors or notify_admin.');
		}
		$before = $this->csReadOptions();
		$params = $this->csOptions();
		$off    = [];
		foreach ($sent as $name => $v) {
			$v = $this->csBool($v, $name);
			if ($v !== $before[$name]) {
				$params[$name] = $v ? '1' : '0';
				if (!$v) {
					$off[] = $name === 'log_errors'
						? 'Code Snippets writes no log any more when it switches a snippet off after an error'
						: 'the site\'s address gets no mail any more when Code Snippets switches a snippet off after an error';
				}
			}
		}
		if ($off !== []) {
			$left = array_filter($sent + $before);
			$this->csRequireConfirm($arguments, 'After this ' . implode(', and ', $off) . '.' . ($left === [] ? ' With both off such an error shows only in the list of snippets.' : ''));
		}
		if ($params !== $this->csOptions() && ($error = $this->csSaveOptions($params)) !== '') {
			throw new McpException(-32603, 'Nothing was saved. ' . $error);
		}
		$after   = $this->csReadOptions();
		$changed = [];
		foreach ($after as $name => $v) {
			if ($v !== $before[$name]) {
				$changed[$name] = ['from' => $before[$name], 'to' => $v];
			}
		}

		return ToolResult::json(['ok' => array_intersect_key($after, $sent) == $sent, 'changed' => $changed ?: new \stdClass(), 'options' => $after]);
	}

	/** Shown in MCP4J's call log; the code never is. */
	public function getSettingsArguments(): array { return ['log_errors', 'notify_admin']; }

	protected function csNeedsEnabled(): bool { return false; }
}
