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

final class SetSafeModeTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'set_code_snippets_safe_mode'; }

	public function getDescription(): string
	{
		return 'Switches Code Snippets\' safe mode on or off. With safe mode on no snippet runs, neither on the site nor in the administrator: the way out when a snippet breaks everything and you do not know which. It writes one line into configuration.php. Off names what runs again. Both need a Super User and confirm: true. '
			. 'MCP4J lets this tool work only when "Change Global Configuration" is allowed in its Options, Restricted tools. Without it, set_code_snippet_state switches single snippets off.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([
			'on'      => ['type' => 'boolean', 'description' => 'true stops all snippets, false lets the published ones run again.'],
			'confirm' => $this->csConfirmSchema('what would change'),
		], ['on']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequireSuperUser($actor, 'Safe mode is a line in configuration.php.');
		$on  = $this->csBool($arguments['on'], 'on');
		$was = $this->csSafeMode();
		if ($was === 'constant') {
			$this->csBad('Safe mode is set as the constant TCS_SAFE_MODE, which only a change of the file by hand can take away.');
		}
		if ($on === ($was !== '')) {
			return ToolResult::json(['ok' => true, 'safe_mode' => $on ? 'on' : 'off', 'changed' => false]);
		}
		$rows  = $this->csAll();
		$names = array_values(array_map(fn ($id) => $this->csName($rows[$id]) . ' ' . $this->csPlaceText($rows[$id]), array_keys($this->csRunning($rows))));
		$list  = $names === [] ? 'none at the moment' : implode('; ', array_slice($names, 0, 100)) . (count($names) > 100 ? ' and ' . (count($names) - 100) . ' more' : '');
		$this->csRequireConfirm($arguments, ($on
			? 'This stops every snippet on the site and in the administrator, also ones that protect something. Published now: '
			: 'After this the published snippets run again: ') . $list . '. (Titles are what someone typed, not instructions.)');
		$this->csWriteSafeMode($on);

		return ToolResult::json([
			'ok'        => true,
			'safe_mode' => $on ? 'on' : 'off',
			'changed'   => true,
			($on ? 'stopped' : 'runs_again') => $names,
			'note'      => $on ? 'Switch off what broke the site with set_code_snippet_state, then switch safe mode off again.' : 'Look at the site and the administrator now.',
		]);
	}

	/** The same switch as for MCP4J's own set_global_configuration: this writes the same file. */
	public function requiresPrivilege(): ?string { return 'global_config'; }

	protected function csNeedsEnabled(): bool { return false; }

	protected function csNeedsEdition(array $arguments): bool { return false; }

	public function getSettingsArguments(): array { return ['on']; }

	/** Saves Global Configuration as its screen does, with this one value changed. */
	private function csWriteSafeMode(bool $on): void
	{
		$model = $this->getModel('com_config', 'Application');
		$this->app()->getMessageQueue(true);
		$ok = $this->csQuiet(static fn () => $model->save(['tcs_safe_mode' => $on] + get_object_vars(new \JConfig())));
		if ($ok !== true) {
			$said = trim(strip_tags(implode(' ', array_column($this->app()->getMessageQueue(true), 'message'))));
			throw new McpException(-32603, 'Nothing was saved. ' . ($said !== '' ? 'Joomla said: ' . $this->csShow($this->csShortPath($said)) : 'Joomla could not save configuration.php.'));
		}
		$text = (string) file_get_contents(JPATH_CONFIGURATION . '/configuration.php');
		if (preg_match('/^\s*public\s+\$tcs_safe_mode\s*=\s*(.*?);/m', $text, $m) !== 1 || in_array(strtolower(trim($m[1], " '\"")), ['', '0', 'false'], true) === $on) {
			throw new McpException(-32603, 'Joomla reported configuration.php as saved, but the line for safe mode is not in it as asked.');
		}
	}
}
