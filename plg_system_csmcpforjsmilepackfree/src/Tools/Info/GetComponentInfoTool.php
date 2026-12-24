<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Info;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\SmilepackToolBase;
use Joomla\CMS\User\User;

final class GetComponentInfoTool extends SmilepackToolBase
{
	public function getName(): string { return 'get_smilepack_component_info'; }

	public function getDescription(): string
	{
		return 'Start here for Smile Pack (gallery, accordion, map, PayPal button and video modules by Tassos Marinos, com_smilepack): version, edition (free, Pro, or unknown when it cannot be read), which module types and plugins are on, how many modules there are of each type, and what the free edition leaves out.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$component = $this->spExtensionRow('component', 'com_smilepack');
		$frame     = $this->spExtensionRow('plugin', 'nrframework', 'system');
		$types     = [];
		$modules   = $actor->authorise('core.manage', 'com_modules') ? $this->spModules() : null;
		foreach ($this->spTypeStates() as $type => $on) {
			$mine         = $modules === null ? null : array_filter($modules, fn ($row) => $this->spTypeOf($row) === $type);
			$types[$type] = ['module' => self::$spTypes[$type], 'enabled' => $on === true] + ($on === null ? ['installed' => false] : [])
				+ ($mine === null ? [] : ['modules' => count($mine), 'published' => count(array_filter($mine, static fn ($row) => (int) $row['published'] === 1))]);
		}

		return ToolResult::json(array_filter([
			'component' => 'com_smilepack',
			'version'   => $this->spRowVersion($component),
			'edition'   => $this->spEdition(),
			'enabled'   => (int) $component['enabled'] === 1,
			'framework' => ['version' => $this->spRowVersion($frame), 'enabled' => (int) ($frame['enabled'] ?? 0) === 1],
			'plugins'   => $this->spPlugins(),
			'types'     => $types,
			'about_counts' => $modules === null ? 'This account may not open the module manager, so modules are not counted.' : ($this->spActorIsSuper() ? null : 'Counted are the modules whose access level this account has.'),
			'pro_only'  => $this->spEdition() !== 'free' ? null : 'The free edition shows galleries as a grid of up to 8 pictures and maps with one marker. Masonry, justified and slideshow galleries, lightbox, watermark, picture tags, more markers with info windows, markers from custom fields, PayPal subscriptions, shipping, tax and redirect, video player options, and display conditions for every module need Smile Pack Pro.',
			'pro_tools' => $this->spIsPro() ? 'What only Smile Pack Pro has is in the add-on MCP for Smile Pack Pro.' : null,
		], static fn ($v) => $v !== null));
	}

	protected function spNeedsEnabled(): bool { return false; }

	protected function spGate(User $actor): void { $this->spRequire($actor, 'com_smilepack'); }
}
