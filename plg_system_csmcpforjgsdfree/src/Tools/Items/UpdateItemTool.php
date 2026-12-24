<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Items;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\GsdToolBase;
use Joomla\CMS\User\User;

final class UpdateItemTool extends GsdToolBase
{
	public function getName(): string { return 'update_gsd_item'; }

	public function getDescription(): string
	{
		return 'Changes a Google Structured Data item: title, note, language and colour of any item, and fields and rules of an article item for Joomla articles. Only what you send changes; replaced values are gone, so read the item first with get_gsd_item. '
			. 'The state is set with set_gsd_item_state. When a published item would make contact details public, such as the author\'s email address, it asks for confirm: true. Fields of other content types and rules of other integrations: update_gsd_pro_item of the Pro add-on.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->gsSchema(['id' => ['type' => 'integer', 'description' => 'Item id.']] + $this->gsItemSchema(), ['id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->gsRequire($actor, 'core.edit');
		$row = $this->gsRow($this->gsInt($arguments['id'], 'id', 1));
		if (array_diff(array_keys($arguments), ['id', 'confirm']) === []) {
			$this->gsBad('Say what to change.');
		}
		foreach (['fields' => ['contenttype', 'article'], 'rules' => ['plugin', 'content']] as $name => [$column, $free]) {
			if (isset($arguments[$name]) && $row[$column] !== $free) {
				$this->gsBad($this->gsName($row) . ' is of the type ' . $row['contenttype'] . ' for the integration ' . $row['plugin'] . ". Its $name are changed with update_gsd_pro_item of MCP for Google Structured Data Pro.");
			}
		}
		$notes           = [];
		[$row, $changed] = $this->gsUpdate($row, $arguments, $notes);

		return ToolResult::json(['ok' => true, 'id' => (int) $row['id'], 'changed' => $changed ?: new \stdClass()] + $this->gsAdvice($row, $notes));
	}
}
