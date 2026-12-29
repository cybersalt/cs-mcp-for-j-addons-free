<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\CodesnippetsToolBase;
use Joomla\CMS\User\User;

final class BatchSnippetsTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'batch_code_snippets'; }

	public function getDescription(): string
	{
		return 'Changes many code snippets in one go, as the Batch button of the snippet list does: access level, language, category, and one Joomla tag to add or take away. Everything is checked first, and nothing is saved when one of them cannot be changed. When published snippets change it needs confirm: true. To copy snippets use duplicate_code_snippets.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([
			'ids'           => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Snippet ids, at most 100.'],
			'access'        => ['type' => 'integer', 'description' => 'Id of a Joomla access level.'],
			'language'      => ['type' => 'string', 'description' => 'A content language such as en-GB, or * for all.'],
			'category_id'   => ['type' => 'integer', 'description' => 'Move them to this category of Code Snippets. When it has a snippet with the alias of one of them already, nothing is saved: give that one another alias first with update_code_snippet.'],
			'add_tag_id'    => ['type' => 'integer', 'description' => 'Id of a Joomla tag to put on all of them; the tags they have stay.'],
			'remove_tag_id' => ['type' => 'integer', 'description' => 'Id of a Joomla tag to take off all of them.'],
			'confirm'       => $this->csAskSchema(),
		], ['ids']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequire($actor, 'core.edit');
		$rows = $this->csRequireRows($this->csIds($arguments['ids'], 'ids', 100));
		if (array_diff_key($arguments, ['ids' => 1, 'confirm' => 1]) === []) {
			$this->csBad('Say what to change: access, language, category_id, add_tag_id or remove_tag_id.');
		}
		$set = [];
		if (isset($arguments['access'])) {
			$set['access'] = $this->csAccess($arguments['access'], 'access');
		}
		if (isset($arguments['language'])) {
			$set['language'] = $this->csLanguage($arguments['language'], 'language');
		}
		if (isset($arguments['category_id'])) {
			$set['catid'] = $this->csCategoryId($arguments['category_id'], 'category_id');
		}
		$add  = isset($arguments['add_tag_id']) ? $this->csTagList([$arguments['add_tag_id']], 'add_tag_id') : [];
		$drop = isset($arguments['remove_tag_id']) ? $this->csTagList([$arguments['remove_tag_id']], 'remove_tag_id') : [];
		if ($add !== [] && $add === $drop) {
			$this->csBad('add_tag_id and remove_tag_id are the same tag.');
		}
		$change = $changed = [];
		foreach ($rows as $id => $row) {
			$this->csRequire($actor, 'core.edit', $row);
			$row['tags'] = $this->csTagIds($id);
			$new         = $set + $row;
			$new['tags'] = array_values(array_unique([...array_diff($row['tags'], $drop), ...$add]));
			sort($new['tags']);
			if ($new['catid'] !== $row['catid']) {
				$this->csRequire($actor, 'core.edit', $new);
				$this->csRequire($actor, 'core.create', $new);
			}
			if ($new != $row) {
				$this->csCheckedOut($row);
				$change[]     = $new;
				$changed[$id] = $this->csChanged($row, $new, $new['tags']);
			}
		}
		$this->csAskFirst($arguments, $change);
		$done = [];
		foreach ($change as $row) {
			try {
				$this->csStore($row);
			} catch (\Throwable $e) {
				if ($done === []) {
					throw $e;
				}

				return ToolResult::error('Only the first ' . count($done) . ' of ' . count($change) . ' snippets were changed (ids ' . implode(', ', $done) . '); the next one failed: ' . $this->exceptionTextForClient($e, $actor));
			}
			$done[] = $row['id'];
		}

		return ToolResult::json(array_filter([
			'ok'      => true,
			'changed' => $changed,
			'already' => array_values(array_diff(array_keys($rows), $done)),
			'effects' => $this->csEffects,
		], static fn ($v) => $v !== []));
	}

	/** Shown in MCP4J's call log; the code never is. */
	public function getSettingsArguments(): array { return ['ids', 'access', 'language', 'category_id', 'add_tag_id', 'remove_tag_id']; }
}
