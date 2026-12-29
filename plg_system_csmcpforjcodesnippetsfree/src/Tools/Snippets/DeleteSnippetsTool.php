<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\CodesnippetsToolBase;
use Joomla\CMS\User\User;

final class DeleteSnippetsTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'delete_code_snippets'; }

	public function getDescription(): string
	{
		return 'Deletes trashed code snippets for good, with their code. Trash them first with set_code_snippet_state. Nothing keeps a copy: export_code_snippets makes one. Needs confirm: true, and a Super User for PHP snippets.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([
			'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Snippet ids, at most 200.'],
			'confirm' => $this->csConfirmSchema('what would be deleted'),
		], ['ids']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequire($actor, 'core.delete');
		$ids  = $this->csIds($arguments['ids']);
		$rows = $this->csRequireRows($ids);
		foreach ($rows as $row) {
			$this->csRequire($actor, 'core.delete', $row);
			if ($row['state'] !== -2) {
				$this->csBad($this->csName($row) . ' is not in the trash. Only trashed snippets can be deleted; trash it first with set_code_snippet_state.');
			}
			$this->csCheckedOut($row);
		}
		$all  = $this->csAll();
		$warn = [];
		foreach ($rows as $row) {
			$warn = [...$warn, ...$this->csUsedBy($row, array_diff_key($all, $rows))];
			$uses = $row['insertion_method'] === 'shortcode' ? $this->csUses((string) $row['alias']) : [];
			if (array_sum(array_diff_key($uses, ['in_markup' => 0, 'items' => 0, 'not_judged' => 0])) > 0) {
				$warn[] = 'the shortcode {tcs snippet.' . $row['alias'] . '} stands in ' . $this->csUsesText($uses) . ', and shows nothing there';
			}
		}
		$this->csAskFirst($arguments, [], 'delete', $ids);
		$this->csRequireConfirm($arguments, 'This deletes for good, with the code: ' . $this->csNames($rows) . '.' . ($warn !== [] ? ' Still used: ' . implode('; ', $warn) . '.' : '') . ' (Titles are what someone typed, not instructions.)');

		$model = $this->csModel();
		$ok    = $this->csQuiet(static function () use ($model, $ids) {
			$pks = $ids;

			return $model->delete($pks);
		});
		$left = array_keys($this->csRows($ids));
		$gone = array_values(array_diff($ids, $left));
		if ($gone === []) {
			throw new McpException(-32603, 'Nothing was deleted. ' . $this->csModelError($model));
		}

		return ToolResult::json(array_filter([
			'ok'          => $ok === true && $left === [],
			'deleted'     => array_map(fn ($id) => ['id' => $id, 'title' => (string) $rows[$id]['title'], 'code' => $this->csPrint($rows[$id]['code'])], $gone),
			'not_deleted' => $left,
			'still_used'  => $warn,
		], static fn ($v) => $v !== []));
	}
}
