<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Every Advanced Custom Fields tool: refuses when the extension is missing or
 * switched off, then checks access and argument names before its own work.
 *
 * This file and the Acf…Trait.php files next to it are the same in the free and the
 * Pro add-on, apart from the namespace. Change both.
 */
abstract class AcfToolBase extends AbstractTool
{
	use AcfBootTrait;
	use AcfValuesTrait;
	use AcfFilesTrait;
	use AcfTextTrait;
	use AcfTypesTrait;
	use AcfDescribeTrait;
	use AcfOptionValuesTrait;
	use AcfFieldsTrait;
	use AcfFieldFlowTrait;
	use AcfItemsTrait;
	use AcfFormatsTrait;
	use AcfReadTrait;
	use AcfValueFlowTrait;
	use AcfConditionsTrait;
	use AcfPluginOptionsTrait;

	public function getCategory(): string
	{
		return 'acf';
	}

	/** The orientation tools also answer when the plugins are switched off. */
	protected function acfNeedsEnabled(): bool
	{
		return true;
	}

	/** Tools for what only the Pro edition has. They also take the field types and options of Pro. */
	protected function acfNeedsPro(): bool
	{
		return false;
	}

	/**
	 * Who may use the tool at all. What a tool does to one field, item or plugin it
	 * checks itself; this is the least anyone needs.
	 */
	protected function acfGate(User $actor): void
	{
		$this->acfRequireFieldsScreen($actor);
	}

	/** The tool's input properties; $required lists the ones it needs. */
	protected function acfSchema(array $properties, array $required = []): array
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
		if (!$this->acfInstalled()) {
			return $this->acfNotInstalled();
		}
		$this->acfRequireSignedIn($actor);
		$this->acfGate($actor);
		if ($this->acfNeedsEnabled() && ($off = $this->acfOff()) !== []) {
			return ToolResult::error('Advanced Custom Fields is installed on this site but ' . implode(' and ', $off) . ' is switched off (System, Manage, Plugins). Switch it on first; get_acf_info shows what is on and off.');
		}
		if (($this->acfNeedsPro() || $this->getRequiredPermission() !== 'use') && $this->acfEdition() === 'unknown') {
			return ToolResult::error('Which edition of Advanced Custom Fields this site runs cannot be read (plugins/system/acf/version.php), and ' . $this->getName() . ' depends on it. Nothing was read or saved. Reinstalling Advanced Custom Fields puts the file back.');
		}
		if ($this->acfNeedsPro() && !$this->acfIsPro()) {
			return ToolResult::error('This site runs the free edition of Advanced Custom Fields, and ' . $this->getName() . ' is for something only Advanced Custom Fields Pro does. Nothing was read or saved. The tools of the free add-on, MCP for Advanced Custom Fields, cover what the free edition can do.');
		}
		$this->acfActor     = $actor;
		$this->acfQuestions = [];
		$this->acfCheckArguments($arguments);
		$this->acfBoot();

		return $this->handle($arguments, $actor);
	}

	abstract protected function handle(array $arguments, User $actor): ToolResult;
}
