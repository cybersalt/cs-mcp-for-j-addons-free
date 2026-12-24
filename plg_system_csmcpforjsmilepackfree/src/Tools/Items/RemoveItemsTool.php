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

final class RemoveItemsTool extends SmilepackToolBase
{
	public function getName(): string { return 'remove_smilepack_items'; }

	public function getDescription(): string
	{
		return 'Takes pictures out of a gallery, panels out of an accordion or markers off a map, by their refs. Smile Pack\'s own copies of the pictures are deleted, except in an upload folder of your own (Pro); the files they were made from stay. Asks for confirmation first.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'id' => ['type' => 'integer', 'description' => 'The module.'],
			'refs'    => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'As get_smilepack_module gives them.'],
			'confirm' => $this->spConfirmSchema('what would go'),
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
		$words = self::$spItemWords[$type];
		$gone  = array_map(static fn ($i) => $items[$i], $at);
		$names = array_map(fn ($item) => $this->spShow(match ($type) {
			'gallery'   => basename(str_replace('\\', '/', (string) (is_string($item['source'] ?? null) && $item['source'] !== '' ? $item['source'] : ($item['image'] ?? '')))),
			'accordion' => mb_substr(trim(strip_tags((string) ($item['title'] ?? ''))), 0, 60),
			default     => mb_substr((string) (($item['label'] ?? '') ?: ($item['address'] ?? '') ?: ($item['latitude'] ?? '') . ',' . ($item['longitude'] ?? '')), 0, 60),
		}), $gone);
		$own   = 'media/spgallery/' . $row['id'] . '/';
		$there = $type === 'gallery' ? count(array_filter($gone, fn ($item) => array_filter($this->spPictureFiles($item), static fn ($file) => !str_starts_with($file, $own)) !== [])) : 0;
		$this->spRequireConfirm($arguments, count($gone) . ' of ' . count($items) . ' ' . $words[1] . ' of ' . $this->spName($row) . ' would go for good: '
			. implode(', ', array_slice($names, 0, 10)) . (count($names) > 10 ? ' and ' . (count($names) - 10) . ' more' : '') . '.'
			. ($type === 'gallery' && $there < count($gone) ? ' Smile Pack\'s copies of the pictures are deleted from the server too.' : '') . ($there > 0 ? ' The files of ' . ($there === count($gone) ? ($there === 1 ? 'it' : 'all of them') : "$there of them") . " are in another folder than $own and stay on the server." : ''));
		if ($type === 'gallery') {
			$this->spNeedsPlugin('it puts the pictures of a gallery in place');
		}
		$left = array_values(array_diff_key($items, array_flip($at)));
		$this->spPutItems($type, $row['params'], $left);
		$row   = $this->spStore($row);
		$files = $type === 'gallery' ? $this->spDeletePictureFiles($row, $gone) : null;
		$now   = count($this->spRawItems($type, $row['params']));

		return ToolResult::json(array_filter([
			'ok'            => $now === count($left),
			'id'            => $row['id'],
			'removed'       => count($gone),
			'files_deleted' => $files,
			$words[1]       => $now,
		], static fn ($v) => $v !== null) + $this->spAdvice($row, $there > 0 ? ['The files of ' . $this->spCount($there, 'picture') . " are not in $own, so they were left on the server."] : []));
	}
}
