<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\CodesnippetsToolBase;
use Joomla\CMS\User\User;

final class SetSnippetStateTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'set_code_snippet_state'; }

	public function getDescription(): string
	{
		return 'Publishes, unpublishes, archives or trashes code snippets. Only published ones run. Publishing says first where and for whom each one would run and needs confirm: true. Switching off works at once, unless another snippet changes with it: then it names those and needs confirm: true. It is refused only when the account may not write a snippet that takes its display conditions from this one, when the shortcode stands inside another {tcs …} tag, or when a snippet with PHP code has the same shortcode and would show instead; a Super User can do it then. A PHP snippet can be switched off by a Super User only, and no snippet while somebody else has it open in the administrator; checkin_items of MCP4J frees it. '
			. 'Works also when a snippet has broken the site or the administrator, because Code Snippets runs nothing in the API that MCP4J uses. Publishing needs the same rights as writing the code: PHP a Super User, JavaScript and CSS an account with raw HTML.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([
			'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Snippet ids, at most 200.'],
			'state'   => ['type' => 'string', 'enum' => ['published', 'unpublished', 'archived', 'trashed'], 'description' => 'published runs; the other three do not.'],
			'confirm' => $this->csAskSchema(),
		], ['ids', 'state']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequire($actor, 'core.edit.state');
		$name  = $this->csEnum($arguments['state'], 'state', ['published', 'unpublished', 'archived', 'trashed']);
		$state = (int) array_search($name, self::$csStates, true);
		$rows  = $this->csRequireRows($this->csIds($arguments['ids']));
		$warn  = [];
		$all   = $this->csAll();
		foreach ($rows as $id => $row) {
			$this->csRequire($actor, 'core.edit.state', $row);
			if ($row['state'] !== $state) {
				$this->csCheckedOut($row);
			}
			if ($state === 1) {
				if (trim($row['code']) === '') {
					$this->csBad($this->csName($row) . ' has no code yet.');
				}
				$problem = $row['code_type'] === 'php' ? $this->csPhpProblem($row['code']) : null;
				if ($problem !== null && $this->csActorIsSuper()) {
					$this->csBad($this->csName($row) . " cannot be published: the code $problem");
				}
				foreach ($this->csAdvice(['state' => 1] + $row) as $advice) {
					$warn[] = "Snippet $id: $advice";
				}
				if ((string) ($row['last_error'] ?? '') !== '') {
					$warn[] = "Snippet $id was switched off by Code Snippets after an error. The note about it stays until the snippet is saved again.";
				}
			} else {
				foreach ($this->csUsedBy($row, array_diff_key($all, $rows)) as $what) {
					$warn[] = "Uses snippet $id: $what.";
				}
			}
		}
		$change = array_keys(array_filter($rows, static fn ($r) => $r['state'] !== $state));
		$this->csAskFirst($arguments, array_map(static fn ($id) => ['state' => $state] + $rows[$id], $change), $state === 1 ? 'on' : 'off');
		if ($change !== []) {
			$this->csSetState($change, $state);
		}

		return ToolResult::json(array_filter([
			'ok'      => true,
			'state'   => $name,
			'changed' => $change,
			'already' => array_values(array_diff(array_keys($rows), $change)),
			'effects' => $this->csEffects,
			'notes'   => $warn,
		], static fn ($v) => $v !== []));
	}

	/** Shown in MCP4J's call log; the code never is. */
	public function getSettingsArguments(): array { return ['ids', 'state']; }

	/** Switching off is the way out, so it works also when the edition cannot be read. */
	protected function csNeedsEdition(array $arguments): bool { return ($arguments['state'] ?? '') === 'published'; }
}
