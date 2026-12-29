<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Every Code Snippets tool: refuses when Code Snippets is missing or switched off, then
 * checks access and argument names before its own work.
 *
 * This file and the Codesnippets…Trait.php files next to it are the same in the free
 * and the Pro add-on, apart from the namespace. Change both.
 */
abstract class CodesnippetsToolBase extends AbstractTool
{
	/** What the running call has already read or worked out. */
	protected array $csMemo = [];

	use CodesnippetsBootTrait;
	use CodesnippetsValuesTrait;
	use CodesnippetsTextTrait;
	use CodesnippetsTagsTrait;
	use CodesnippetsSnippetsTrait;
	use CodesnippetsConditionsTrait;
	use CodesnippetsFlowTrait;
	use CodesnippetsImpactTrait;
	use CodesnippetsLogsTrait;

	public function getCategory(): string
	{
		return 'codesnippets';
	}

	/** The orientation tools also answer when Code Snippets is installed but switched off. */
	protected function csNeedsEnabled(): bool
	{
		return true;
	}

	/** Tools that save need to know the edition; the ones that switch something off do not. */
	protected function csNeedsEdition(array $arguments): bool
	{
		return $this->csNeedsPro() || $this->getRequiredPermission() !== 'use';
	}

	/** Tools for what only the Pro edition of Code Snippets has. */
	protected function csNeedsPro(): bool
	{
		return false;
	}

	/** The tool's input properties; $required lists the ones it needs. */
	protected function csSchema(array $properties, array $required = []): array
	{
		$schema = [
			'type'                 => 'object',
			'properties'           => $properties === [] ? new \stdClass() : $properties,
			'additionalProperties' => false,
		];
		if ($required !== []) {
			$schema['required'] = $required;
		}

		return $schema;
	}

	final protected function run(array $arguments, User $actor): ToolResult
	{
		$this->csMemo = [];
		$this->csRaw  = null;
		if (!$this->csInstalled()) {
			return $this->csNotInstalled();
		}
		$this->csRequire($actor);
		if ($this->csNeedsEnabled() && !$this->csEnabled()) {
			return ToolResult::error('Code Snippets is installed on this site but its component is switched off (System, Manage, Extensions). Switch it on first; get_code_snippets_info shows what is on and off.');
		}
		if ($this->csNeedsEdition($arguments) && $this->csEdition() === 'unknown') {
			return ToolResult::error('Which edition of Code Snippets this site runs cannot be read (administrator/components/com_tassoscodesnippets/version.php), and ' . $this->getName() . ' depends on it. Nothing was read or saved. Reinstalling Code Snippets puts the file back.');
		}
		if ($this->csNeedsPro() && !$this->csIsPro()) {
			return ToolResult::error('This site runs the free edition of Code Snippets, and ' . $this->getName() . ' is for something only Code Snippets Pro does. Nothing was read or saved. The tools of the free add-on, MCP for Code Snippets, cover what the free edition can do.');
		}
		$this->csActor  = $actor;
		$this->csJudged = false;
		$this->csCheckArguments($arguments);
		$this->csBoot();

		return $this->handle($arguments, $actor);
	}

	abstract protected function handle(array $arguments, User $actor): ToolResult;
}
