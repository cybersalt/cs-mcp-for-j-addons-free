<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class SetSettingsTool extends Fix404ToolBase
{
	protected const NEEDS = ['core.edit'];
	protected const HINT  = 'overwrite';

	public function getName(): string { return 'set_fix404_settings'; }

	public function getDescription(): string
	{
		return 'Switch the logging and email notice options of Fix 404 Error Links on or off. What you leave out stays as it is. Email notices go to the site\'s own address, or to the recipients set in the Pro edition.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema(array_map(static fn ($text) => ['type' => 'boolean', 'description' => $text], self::FREE_SETTINGS));
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$changes = [];
		foreach (array_keys(self::FREE_SETTINGS) as $key) {
			if (($value = $this->fxBool($arguments, $key)) !== null) {
				$changes[$key] = $value;
			}
		}
		if ($changes === []) {
			throw $this->fxBad('Give at least one option to change: ' . implode(', ', array_keys(self::FREE_SETTINGS)) . '.');
		}
		$this->fxWriteSettings($changes);

		return ToolResult::json(['ok' => true, 'changed' => array_keys($changes), 'settings' => $this->fxEffective(array_keys(self::FREE_SETTINGS))[0]]);
	}
}
