<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Every Google Structured Data tool: refuses when Google Structured Data is missing or switched off, then
 * checks access and argument names before its own work.
 *
 * This file and the Gsd…Trait.php files next to it are the same in the free
 * and the Pro add-on, apart from the namespace. Change both.
 */
abstract class GsdToolBase extends AbstractTool
{
	use GsdBootTrait;
	use GsdValuesTrait;
	use GsdTextTrait;
	use GsdTypesTrait;
	use GsdFieldsTrait;
	use GsdRulesTrait;
	use GsdItemsTrait;
	use GsdSettingsTrait;
	use GsdFlowTrait;

	public function getCategory(): string
	{
		return 'gsd';
	}

	/** The orientation tools also answer when Google Structured Data is installed but switched off. */
	protected function gsNeedsEnabled(): bool
	{
		return true;
	}

	/** Tools for what only the Pro edition of Google Structured Data has. */
	protected function gsNeedsPro(): bool
	{
		return false;
	}

	/** The tool's input properties; $required lists the ones it needs. */
	protected function gsSchema(array $properties, array $required = []): array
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
		if (!$this->gsInstalled()) {
			return $this->gsNotInstalled();
		}
		$this->gsRequire($actor);
		if ($this->gsNeedsEnabled() && !$this->gsEnabled()) {
			return ToolResult::error('Google Structured Data is installed on this site but its component is switched off (System, Manage, Extensions). Switch it on first; get_gsd_component_info shows what is on and off.');
		}
		if (($this->gsNeedsPro() || $this->getRequiredPermission() !== 'use') && $this->gsEdition() === 'unknown') {
			return ToolResult::error('Which edition of Google Structured Data this site runs cannot be read (version.php in administrator/components/com_gsd and plugins/system/gsd), and ' . $this->getName() . ' depends on it. Nothing was read or saved. Reinstalling Google Structured Data puts the file back.');
		}
		if ($this->gsNeedsPro() && !$this->gsIsPro()) {
			return ToolResult::error('This site runs the free edition of Google Structured Data, and ' . $this->getName() . ' is for something only Google Structured Data Pro does. Nothing was read or saved. The tools of the free add-on, MCP for Google Structured Data, cover what the free edition can do.');
		}
		$this->gsActor = $actor;
		$this->gsRaw   = null;
		$this->gsKept  = [];
		$this->gsCheckArguments($arguments);
		$this->gsBoot();

		return $this->handle($arguments, $actor);
	}

	abstract protected function handle(array $arguments, User $actor): ToolResult;
}
