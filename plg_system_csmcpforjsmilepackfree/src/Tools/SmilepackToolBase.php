<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Every Smile Pack tool: refuses when Smile Pack is missing or switched off, then
 * checks access and argument names before its own work.
 *
 * This file and the Smilepack…Trait.php files next to it are the same in the free
 * and the Pro add-on, apart from the namespace and the files with "Pro" in their
 * name. Change both.
 */
abstract class SmilepackToolBase extends AbstractTool
{
	use SmilepackBootTrait;
	use SmilepackValuesTrait;
	use SmilepackTextTrait;
	use SmilepackFieldsTrait;
	use SmilepackModulesTrait;
	use SmilepackItemsTrait;
	use SmilepackGalleryTrait;
	use SmilepackFlowTrait;
	use SmilepackOptionsTrait;

	public function getCategory(): string
	{
		return 'smilepack';
	}

	/** The orientation tools also answer when Smile Pack is installed but switched off. */
	protected function spNeedsEnabled(): bool
	{
		return true;
	}

	/** Tools for what only the Pro edition of Smile Pack has. */
	protected function spNeedsPro(): bool
	{
		return false;
	}

	/** Who may use the tool at all. Module tools: whoever may open Joomla's module manager. */
	protected function spGate(User $actor): void
	{
		$this->spRequire($actor, 'com_modules');
	}

	/** The tool's input properties; $required lists the ones it needs. */
	protected function spSchema(array $properties, array $required = []): array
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
		if (!$this->spInstalled()) {
			return $this->spNotInstalled();
		}
		$this->spGate($actor);
		if ($this->spNeedsEnabled() && !$this->spEnabled()) {
			return ToolResult::error('Smile Pack is installed on this site but its component is switched off (System, Manage, Extensions). Switch it on first; get_smilepack_component_info shows what is on and off.');
		}
		if (($this->spNeedsPro() || $this->getRequiredPermission() !== 'use') && $this->spEdition() === 'unknown') {
			return ToolResult::error('Which edition of Smile Pack this site runs cannot be read (administrator/components/com_smilepack/version.php), and ' . $this->getName() . ' depends on it. Nothing was read or saved. Reinstalling Smile Pack puts the file back.');
		}
		if ($this->spNeedsPro() && !$this->spIsPro()) {
			return ToolResult::error('This site runs the free edition of Smile Pack, and ' . $this->getName() . ' is for something only Smile Pack Pro does. Nothing was read or saved. The tools of the free add-on, MCP for Smile Pack, cover what the free edition can do.');
		}
		$this->spActor      = $actor;
		$this->spRaw        = null;
		$this->spNoComments = false;
		$this->spCheckArguments($arguments);
		$this->spBoot();

		$result = $this->handle($arguments, $actor);
		if ($this->spNoComments && ($answer = json_decode((string) ($result->content[0]['text'] ?? ''))) instanceof \stdClass) {
			$answer->notes = [...(array) ($answer->notes ?? []), 'HTML comments were left out: the text filters of this account do not allow them.'];
			$result        = ToolResult::json($answer);
		}

		return $result;
	}

	abstract protected function handle(array $arguments, User $actor): ToolResult;
}
