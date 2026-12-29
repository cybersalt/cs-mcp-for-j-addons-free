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

final class ReorderSnippetsTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'reorder_code_snippets'; }

	public function getDescription(): string
	{
		return 'Sets the order of the code snippets of one category. Snippets at the same place run in this order (categories by title, then the order in each). In the head of a page Joomla puts CSS first, then JavaScript, then HTML, so there the order counts only among snippets of one type. The ids you give come first, in your order; the rest of the category follows as it was. When published snippets change places it needs confirm: true.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([
			'category_id' => ['type' => 'integer', 'description' => 'A category of Code Snippets.'],
			'ids'         => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Snippet ids of that category in the new order, at most 200.'],
			'confirm'     => $this->csAskSchema(),
		], ['category_id', 'ids']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequire($actor, 'core.edit.state');
		$catid = $this->csCategoryId($arguments['category_id'], 'category_id');
		$ids   = $this->csIds($arguments['ids']);
		$rows  = $this->csRequireRows($ids);
		foreach ($rows as $row) {
			if ($row['catid'] !== $catid) {
				$this->csBad($this->csName($row) . ' is in category ' . $row['catid'] . ", not in $catid.");
			}
			if ($row['state'] < 0 && $row['state'] !== -3) {
				$this->csBad($this->csName($row) . ' is in the trash and has no order.');
			}
		}
		$all  = array_filter($this->csAll(), static fn ($r) => $r['catid'] === $catid && $r['state'] !== -2);
		uasort($all, static fn ($a, $b) => [(int) $a['ordering'], $a['id']] <=> [(int) $b['ordering'], $b['id']]);
		$old  = array_keys($all);
		$new  = [...$ids, ...array_values(array_diff($old, $ids))];
		$rest = [];
		foreach ($new as $i => $id) {
			if ((int) $all[$id]['ordering'] !== $i + 1) {
				$this->csRequire($actor, 'core.edit.state', $all[$id]);
				$this->csCheckedOut($all[$id]);
				$rest[] = ['ordering' => $i + 1] + $all[$id];
			}
		}
		$this->csAskFirst($arguments, $rest, 'order');
		if ($rest !== []) {
			$model = $this->csModel();
			$ok    = $this->csQuiet(static function () use ($model, $ids, $rest) {
				if (count($rest) <= 2 * count($ids)) {
					return $model->saveorder(array_column($rest, 'id'), array_column($rest, 'ordering'));
				}
				// Each one to the front, the last one first. Joomla gives the category new numbers
				// after each in one go, so the many that only move up need no save of their own.
				foreach (array_reverse($ids) as $id) {
					if ($model->saveorder([$id], [0]) !== true) {
						return false;
					}
				}

				return true;
			});
			$now = $this->csInOrder($new);
			if ($ok === true && array_keys($now) !== $new) {
				// Some had the same number before.
				$numbers = array_values($now);
				$move    = array_filter(array_combine($new, $numbers), static fn ($n, $id) => $now[$id] !== $n, ARRAY_FILTER_USE_BOTH);
				$ok      = $this->csQuiet(static fn () => $model->saveorder(array_keys($move), array_values($move)));
				$now     = $this->csInOrder($new);
			}
			if (array_keys($now) !== $new) {
				throw new McpException(-32603, 'The order was not saved as asked. ' . ($ok === true ? 'Read it back with list_code_snippets.' : $this->csModelError($model)));
			}
		}

		return ToolResult::json(array_filter([
			'ok'          => true,
			'category_id' => $catid,
			'before'      => $old,
			'now'         => $new,
			'effects'     => $this->csEffects,
		], static fn ($v) => $v !== []));
	}

	/** @return array<int, int> the numbers stored now, by id, in their order */
	private function csInOrder(array $ids): array
	{
		$now = array_map(static fn ($r) => (int) $r['ordering'], $this->csRows($ids));
		uksort($now, static fn ($a, $b) => [$now[$a], $a] <=> [$now[$b], $b]);

		return $now;
	}

	/** Shown in MCP4J's call log; the code never is. */
	public function getSettingsArguments(): array { return ['category_id', 'ids']; }
}
