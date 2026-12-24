<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Options;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\SmilepackToolBase;
use Joomla\CMS\User\User;

final class SetOptionsTool extends SmilepackToolBase
{
	public function getName(): string { return 'set_smilepack_options'; }

	public function getDescription(): string
	{
		return 'Saves keys in the Options of Smile Pack: for Google Maps, Bing Maps and ArcGIS, and the PayPal client IDs. Replacing or removing a key, and every change of the live PayPal client ID, asks for confirmation. The answer never repeats a key.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema($this->spOptionsSchema($this->spFreeOptions()) + ['confirm' => $this->spConfirmSchema('what would be replaced')]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return $this->spWriteOptions($arguments, $this->spFreeOptions());
	}

	protected function spGate(User $actor): void { $this->spRequireOptions($actor); }

	public function getPrivateArguments(): array { return array_keys($this->spFreeOptions()); }
}
