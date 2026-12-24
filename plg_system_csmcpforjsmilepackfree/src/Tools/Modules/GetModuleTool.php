<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Modules;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\SmilepackToolBase;
use Joomla\CMS\User\User;

final class GetModuleTool extends SmilepackToolBase
{
	public function getName(): string { return 'get_smilepack_module'; }

	public function getDescription(): string
	{
		return 'Reads one Smile Pack module: its settings by name, where it shows, and its pictures, panels or markers, each with the "ref" that the tools for changing, moving and removing them take.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'id' => ['type' => 'integer', 'description' => 'The module.'],
			'full_text' => ['type' => 'boolean', 'description' => 'Give long texts in full; otherwise each stops after 300 characters.'],
			'from'      => ['type' => 'integer', 'description' => 'Skip this many pictures, panels or markers; up to 100 come at a time.'],
		], ['id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$full = isset($arguments['full_text']) && $this->spBool($arguments['full_text'], 'full_text');
		$from = isset($arguments['from']) ? $this->spInt($arguments['from'], 'from', 0, 1000000) : 0;

		return ToolResult::json($this->spFull($this->spModule($arguments['id']), $full, $from));
	}
}
