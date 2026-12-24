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

final class GetOptionsTool extends SmilepackToolBase
{
	public function getName(): string { return 'get_smilepack_options'; }

	public function getDescription(): string
	{
		return 'Says which keys are in the Options of Smile Pack: Google Maps, Bing Maps, ArcGIS for OpenStreetMap, and the PayPal client IDs. The keys themselves are never shown, only set or not set.';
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
		return ToolResult::json(['options' => $this->spReadOptions($this->spFreeOptions())]);
	}

	protected function spGate(User $actor): void { $this->spRequireOptions($actor); }
}
