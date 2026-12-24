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

final class AddMapMarkerTool extends SmilepackToolBase
{
	public function getName(): string { return 'add_smilepack_map_marker'; }

	public function getDescription(): string
	{
		return 'Puts the marker on a Smile Pack map: latitude and longitude, and the address. label and description are for the info window of Smile Pack Pro; the free edition refuses them. It also shows one marker per map; add_smilepack_map_markers of MCP for Smile Pack Pro adds more. It does not look addresses up: give the coordinates.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'id' => ['type' => 'integer', 'description' => 'The module.'],
			'latitude'    => ['type' => 'number', 'description' => 'Such as 49.2827.'],
			'longitude'   => ['type' => 'number', 'description' => 'Such as -123.1207.'],
			'address'     => ['type' => 'string', 'description' => 'Where it is. Smile Pack Pro shows it in the info window when there is no label.'],
			'label'       => ['type' => 'string', 'description' => 'Smile Pack Pro only: short name of the place, for the info window.'],
			'description' => ['type' => 'string', 'description' => 'Smile Pack Pro only: HTML for the info window.'],
		], ['id', 'latitude', 'longitude']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row = $this->spModuleOf('map', $arguments['id'], 'core.edit');
		if (($row['params']['source'] ?? 'custom') === 'acf' && $this->spIsPro()) {
			$this->spBad($this->spName($row) . ' takes its markers from custom fields. set_smilepack_map_source of MCP for Smile Pack Pro changes that.');
		}
		$items = $this->spRawItems('map', $row['params']);
		if ($items !== []) {
			$this->spBad($this->spName($row) . ' has ' . count($items) . (count($items) > 1 ? ' markers' : ' marker') . ' already. '
				. ($this->spIsPro() ? 'add_smilepack_map_markers of MCP for Smile Pack Pro adds more; ' : 'The free edition shows one per map; ') . 'update_smilepack_map_marker changes the one that is there.');
		}
		$items[] = $new = $this->spMarker(array_diff_key($arguments, ['id' => 1]), [], 'marker');
		$this->spPutItems('map', $row['params'], $items);
		$row = $this->spStore($row);

		return ToolResult::json(['ok' => $this->spRawItems('map', $row['params']) == [$new], 'id' => $row['id'], 'added' => $this->spItemsOut($row, false)] + $this->spAdvice($row));
	}
}
