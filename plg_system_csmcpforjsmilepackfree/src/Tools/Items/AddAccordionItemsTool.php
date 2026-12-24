<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Items;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\SmilepackToolBase;
use Joomla\CMS\User\User;

final class AddAccordionItemsTool extends SmilepackToolBase
{
	public function getName(): string { return 'add_smilepack_accordion_items'; }

	public function getDescription(): string
	{
		return 'Adds panels to a Smile Pack accordion. Title and content are HTML and follow the account\'s Joomla text filters.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'id' => ['type' => 'integer', 'description' => 'The module.'],
			'items' => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => 'Each {"title": "Do you ship abroad?", "content": "<p>Yes.</p>"}, in the order they should show.'],
			'place' => ['type' => 'integer', 'description' => 'Where the first one goes, 1 for the top. Without it they go to the end.'],
		], ['id', 'items']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row  = $this->spModuleOf('accordion', $arguments['id'], 'core.edit');
		$list = $arguments['items'];
		if (!is_array($list) || $list === [] || !array_is_list($list) || count($list) > 200) {
			$this->spBad('items must be a list of up to 200 panels such as [{"title": "…", "content": "<p>…</p>"}].');
		}
		$new = [];
		foreach ($list as $j => $item) {
			$new[] = $this->spPanel($item, [], "items[$j]");
		}
		$items = $this->spRawItems('accordion', $row['params']);
		// Joomla's form leaves one empty panel in a new accordion.
		$items = array_values(array_filter($items, static fn ($item) => trim((string) ($item['title'] ?? '') . (string) ($item['content'] ?? '')) !== ''));
		$place = isset($arguments['place']) ? $this->spInt($arguments['place'], 'place', 1, count($items) + 1) - 1 : count($items);
		array_splice($items, $place, 0, $new);
		$this->spPutItems('accordion', $row['params'], $items);
		$row = $this->spStore($row);
		$got = $this->spRawItems('accordion', $row['params']);

		return ToolResult::json([
			'ok'     => array_slice($got, $place, count($new)) == $new && count($got) === count($items),
			'id'     => $row['id'],
			'added'  => $this->spItemsOut($row, false, $place, count($new)),
			'panels' => count($got),
		] + $this->spAdvice($row));
	}
}
