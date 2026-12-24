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

final class DuplicateItemTool extends GsdToolBase
{
	public function getName(): string { return 'duplicate_gsd_item'; }

	public function getDescription(): string
	{
		return 'Copies a Google Structured Data item with its fields and rules. The copy is unpublished and is named "Copy of …" unless you give a title.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->gsSchema([
			'id'    => ['type' => 'integer', 'description' => 'Item id.'],
			'title' => ['type' => 'string', 'description' => 'Title of the copy, at most 100 characters.'],
		], ['id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->gsRequire($actor, 'core.create');
		$this->gsRequire($actor, 'core.edit.state');
		$row   = $this->gsRow($this->gsInt($arguments['id'], 'id', 1));
		$title = array_key_exists('title', $arguments) ? $this->gsPlain($arguments['title'], 'title', 100) : mb_substr('Copy of ' . $row['title'], 0, 100);
		if ($title === '') {
			$this->gsBad('title cannot be empty.');
		}
		if ($row['contenttype'] === 'custom_code') {
			$this->gsCode((string) ($this->gsStoredFields($row)['custom_code'] ?? ''), $this->gsName($row));
		}
		$this->gsCheckStoredTags($row);
		$copy = $this->gsStore(['id' => 0, 'state' => 0, 'title' => $title] + $row);

		return ToolResult::json(['ok' => true, 'copied_from' => (int) $row['id'], 'item' => $this->gsSummary($copy)] + $this->gsAdvice($copy));
	}
}
