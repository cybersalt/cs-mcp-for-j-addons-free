<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Every EngageBox tool: refuses when EngageBox is missing or switched off, then
 * checks access and argument names before its own work.
 *
 * This file and the Engagebox…Trait.php files next to it are the same in the free
 * and the Pro add-on, apart from the namespace. Change both.
 */
abstract class EngageboxToolBase extends AbstractTool
{
	use EngageboxBootTrait;
	use EngageboxValuesTrait;
	use EngageboxTextTrait;
	use EngageboxFieldsTrait;
	use EngageboxPopupsTrait;
	use EngageboxConditionsTrait;
	use EngageboxFlowTrait;
	use EngageboxImpactTrait;
	use EngageboxOptionsTrait;

	public function getCategory(): string
	{
		return 'engagebox';
	}

	/** The orientation tools also answer when EngageBox is installed but switched off. */
	protected function ebNeedsEnabled(): bool
	{
		return true;
	}

	/** Tools for what only the Pro edition of EngageBox has. */
	protected function ebNeedsPro(): bool
	{
		return false;
	}

	/** The tool's input properties; $required lists the ones it needs. */
	protected function ebSchema(array $properties, array $required = []): array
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
		if (!$this->ebInstalled()) {
			return $this->ebNotInstalled();
		}
		$this->ebRequire($actor);
		if ($this->ebNeedsEnabled() && !$this->ebEnabled()) {
			return ToolResult::error('EngageBox is installed on this site but its component is switched off (System, Manage, Extensions). Switch it on first; get_engagebox_component_info shows what is on and off.');
		}
		if (($this->ebNeedsPro() || $this->getRequiredPermission() !== 'use') && $this->ebEdition() === 'unknown') {
			return ToolResult::error('Which edition of EngageBox this site runs cannot be read (administrator/components/com_rstbox/version.php), and ' . $this->getName() . ' depends on it. Nothing was read or saved. Reinstalling EngageBox puts the file back.');
		}
		if ($this->ebNeedsPro() && !$this->ebIsPro()) {
			return ToolResult::error('This site runs the free edition of EngageBox, and ' . $this->getName() . ' is for something only EngageBox Pro does. Nothing was read or saved. The tools of the free add-on, MCP for EngageBox, cover what the free edition can do.');
		}
		$this->ebActor  = $actor;
		$this->ebJudged = false;
		$this->ebCheckArguments($arguments);
		$this->ebBoot();

		return $this->handle($arguments, $actor);
	}

	abstract protected function handle(array $arguments, User $actor): ToolResult;
}
