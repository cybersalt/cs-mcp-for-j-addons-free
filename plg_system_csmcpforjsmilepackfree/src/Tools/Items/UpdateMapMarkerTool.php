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

final class UpdateMapMarkerTool extends SmilepackToolBase
{
	public function getName(): string { return 'update_smilepack_map_marker'; }

	public function getDescription(): string
	{
		return 'Moves a marker of a Smile Pack map or changes its texts. Only what you send changes.';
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
			'ref'         => ['type' => 'string', 'description' => 'The marker, as get_smilepack_module gives it.'],
			'latitude'    => ['type' => 'number'],
			'longitude'   => ['type' => 'number'],
			'address'     => ['type' => 'string'],
			'label'       => ['type' => 'string', 'description' => 'Smile Pack Pro only: short name of the place, for the info window.'],
			'description' => ['type' => 'string', 'description' => 'Smile Pack Pro only: HTML for the info window.'],
		], ['id', 'ref']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row   = $this->spModuleOf('map', $arguments['id'], 'core.edit');
		$items = $this->spRawItems('map', $row['params']);
		$i     = $this->spFind($items, $arguments['ref'], 'ref', $row);
		$sent  = array_diff_key($arguments, ['id' => 1, 'ref' => 1]);
		if ($sent === []) {
			$this->spBad('Say what to change: latitude, longitude, address, label or description.');
		}
		$items[$i] = $this->spMarker($sent, $items[$i], 'marker');

		return $this->spSaveItem($row, $items, $i, ['latitude', 'longitude', 'address', 'label', 'description']);
	}
}
