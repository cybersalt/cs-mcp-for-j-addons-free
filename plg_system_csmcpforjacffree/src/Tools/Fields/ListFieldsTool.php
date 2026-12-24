<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Fields;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjacffree\Tools\AcfToolBase;
use Joomla\CMS\User\User;

final class ListFieldsTool extends AcfToolBase
{
	public function getName(): string { return 'list_acf_fields'; }

	public function getDescription(): string
	{
		return 'Lists the custom fields that are of an Advanced Custom Fields type: id, title, name, type, where they belong (articles, contacts, users, categories), state, group, and on how many items they have a value. Trashed ones only with state "trashed" or "all".';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema([
			'type'    => ['type' => 'string', 'description' => 'Only this type, such as "map".'],
			'context' => ['type' => 'string', 'description' => 'Only this kind of item: com_content.article, com_contact.contact, com_users.user, com_content.categories, …'],
			'state'   => ['type' => 'string', 'enum' => ['published', 'unpublished', 'archived', 'trashed', 'all'], 'description' => 'Default: everything except the trash.'],
			'search'  => ['type' => 'string', 'description' => 'Part of the title, name or label.'],
			'limit'   => ['type' => 'integer', 'description' => '1 to 200, default 50.'],
			'offset'  => ['type' => 'integer', 'description' => 'Skip this many, to page through.'],
		]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$types   = isset($arguments['type']) ? [$this->acfType($arguments['type'])] : [];
		$context = isset($arguments['context']) ? $this->acfContext($arguments['context']) : '';
		$state   = isset($arguments['state']) ? $this->acfEnum($arguments['state'], 'state', ['published', 'unpublished', 'archived', 'trashed', 'all']) : '';
		$search  = isset($arguments['search']) ? mb_strtolower(trim($this->acfString($arguments['search'], 'search', 200))) : '';
		$limit   = $this->acfInt($arguments['limit'] ?? 50, 'limit', 1, 200);
		$offset  = $this->acfInt($arguments['offset'] ?? 0, 'offset');
		$found   = [];
		foreach ($this->acfFieldRows($actor, $types, $context) as $field) {
			$is = self::$acfStates[$field['state']] ?? '';
			if (($state === '' && $is === 'trashed') || ($state !== '' && $state !== 'all' && $is !== $state)) {
				continue;
			}
			if ($search !== '' && !str_contains(mb_strtolower($field['title'] . "\n" . $field['name'] . "\n" . $field['label']), $search)) {
				continue;
			}
			$found[] = $field;
		}
		$rows = [];
		foreach (array_slice($found, $offset, $limit) as $field) {
			$rows[] = $this->acfFieldShort($field) + ['items_with_value' => $this->acfValueCount($field['id'])];
		}

		return ToolResult::json(array_filter([
			'total'  => count($found),
			'shown'  => count($rows),
			'more'   => $offset + count($rows) < count($found) ? 'Go on with offset ' . ($offset + count($rows)) . '.' : null,
			'fields' => $rows,
		], static fn ($v) => $v !== null));
	}
}
