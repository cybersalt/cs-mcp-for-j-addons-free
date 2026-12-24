<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class DuplicatePopupTool extends EngageboxToolBase
{
	public function getName(): string { return 'duplicate_engagebox_popup'; }

	public function getDescription(): string
	{
		return 'Copies an EngageBox popup with all its settings. The copy is unpublished and is named "Copy of …" unless you give a name. Statistics are not copied.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'id'   => ['type' => 'integer', 'description' => 'Popup id.'],
			'name' => ['type' => 'string', 'description' => 'Name of the copy, at most 50 characters.'],
		], ['id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.create');
		$this->ebRequire($actor, 'core.edit.state');
		$row  = $this->ebRow($this->ebInt($arguments['id'], 'id', 1));
		$name = array_key_exists('name', $arguments) ? $this->ebTitle($arguments['name'], 'name') : mb_substr(\Joomla\CMS\Language\Text::sprintf('NR_COPY_OF', $row['name']), 0, 50);
		if ($name === '') {
			$this->ebBad('name cannot be empty.');
		}
		$this->ebCheckWholeRow(['name' => ''] + $row, $this->ebName($row), true);
		$name = $this->ebTitle($name, 'The name of the copy');
		$copy = $this->ebSave($arguments, ['id' => 0, 'published' => 0, 'name' => $name] + $row);

		return ToolResult::json(['ok' => true, 'copied_from' => (int) $row['id'], 'popup' => $this->ebSummary($copy, 0)] + $this->ebAdvice($copy));
	}
}
