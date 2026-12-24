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

final class ReorderItemsTool extends SmilepackToolBase
{
	public function getName(): string { return 'reorder_smilepack_items'; }

	public function getDescription(): string
	{
		return 'Puts the pictures, panels or markers of a Smile Pack module in another order. The refs you send come first, in that order; the others follow as they were.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'id' => ['type' => 'integer', 'description' => 'The module.'],
			'refs' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'As get_smilepack_module gives them.'],
		], ['id', 'refs']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row  = $this->spModule($arguments['id'], 'core.edit');
		$type = $this->spTypeOf($row);
		if (!isset(self::$spItemWords[$type])) {
			$this->spBad($this->spName($row) . " is of type $type and holds no pictures, panels or markers.");
		}
		$items = $this->spRawItems($type, $row['params']);
		$at    = $this->spFindAll($items, $arguments['refs'], 'refs', $row);
		if ($type === 'gallery') {
			$this->spNeedsPlugin('it puts the pictures of a gallery in place');
		}
		$new = [...array_map(static fn ($i) => $items[$i], $at), ...array_values(array_diff_key($items, array_flip($at)))];
		$this->spPutItems($type, $row['params'], $new);
		$row   = $this->spStore($row);
		$key   = static fn (array $list): array => array_map(static fn ($item) => [$item['source'] ?? '', $item['title'] ?? '', $item['latitude'] ?? '', $item['longitude'] ?? ''], $list);
		$notes = $type === 'gallery' && $this->spIsPro() && !in_array($row['params']['ordering'] ?? 'default', ['', 'default'], true) ? ['The gallery sorts its pictures by itself (ordering in the Pro settings), so this order does not show.'] : [];

		return ToolResult::json([
			'ok'    => $key($this->spRawItems($type, $row['params'])) === $key($new),
			'id'    => $row['id'],
			'order' => $this->spItemsOut($row, false),
		] + $this->spAdvice($row, $notes));
	}
}
