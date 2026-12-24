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

final class ListPopupsTool extends EngageboxToolBase
{
	public function getName(): string { return 'list_engagebox_popups'; }

	public function getDescription(): string
	{
		return 'Lists EngageBox popups: id, name, state, type, trigger, position, where they show and how often they opened. Trashed ones only with state "trashed" or "all".';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'state'  => ['type' => 'string', 'enum' => ['published', 'unpublished', 'archived', 'trashed', 'all'], 'description' => 'Default: everything except the trash.'],
			'search' => ['type' => 'string', 'description' => 'Part of the name or the note.'],
			'limit'  => ['type' => 'integer', 'description' => '1 to 200, default 50.'],
			'offset' => ['type' => 'integer', 'description' => 'Skip this many, to page through.'],
		]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$state  = isset($arguments['state']) ? $this->ebEnum($arguments['state'], 'state', ['published', 'unpublished', 'archived', 'trashed', 'all']) : '';
		$search = isset($arguments['search']) ? mb_strtolower(trim($this->ebString($arguments['search'], 'search', 200))) : '';
		$limit  = $this->ebInt($arguments['limit'] ?? 50, 'limit', 1, 200);
		$offset = $this->ebInt($arguments['offset'] ?? 0, 'offset');

		$rows = array_filter($this->ebRows(), function ($row) use ($state, $search) {
			$is = self::$ebStates[(int) $row['published']] ?? '';
			if ($state === '' ? $is === 'trashed' : ($state !== 'all' && $is !== $state)) {
				return false;
			}
			$note = $row['params']['note'] ?? '';

			return $search === '' || str_contains(mb_strtolower($this->ebTyped($row['name']) . "\n" . $this->ebTyped(is_string($note) ? $note : '')), $search);
		});
		$page  = array_slice($rows, $offset, $limit, true);
		$opens = $this->ebOpens(array_keys($page));

		return ToolResult::json([
			'total'  => count($rows),
			'popups' => array_values(array_map(fn ($row) => $this->ebSummary($row, $opens[(int) $row['id']] ?? 0), $page)),
		]);
	}
}
