<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Zones;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** A zone's sub-zones (HikaShop → System → Zones → a zone → its sub-zones list; class.zone getChildren()). */
final class ListSubZonesTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'list_hikashop_sub_zones'; }

	public function getDescription(): string
	{
		return 'List the sub-zones of a HikaShop zone (a country\'s states, or the countries / states a tax, shipping or payment zone is '
			. 'made of; HikaShop → System → Zones → edit a zone), and the zones it belongs to.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'description' => 'The zone_id.']], 'required' => ['id'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$id = (int) ($arguments['id'] ?? 0);

		return $this->hkExec($actor, 'zone', 'view', function () use ($id): array {
			$zone = $this->hkLoadRow('zone', $id);

			if ($zone === null) {
				return ['ok' => false, 'error' => 'No zone ' . $id . '.'];
			}

			$pick = static fn ($z) => ['zone_id' => (int) $z->zone_id, 'zone_namekey' => $z->zone_namekey, 'zone_name_english' => $z->zone_name_english, 'zone_type' => $z->zone_type, 'zone_published' => (int) $z->zone_published];
			$kids = array_values(array_filter((array) $this->hkClass('zone')->getChildren($zone['zone_namekey']), static fn ($z) => !empty($z->zone_id)));
			$up   = $this->db->setQuery('SELECT b.* FROM #__hikashop_zone_link AS a JOIN #__hikashop_zone AS b ON a.zone_parent_namekey = b.zone_namekey WHERE a.zone_child_namekey = ' . $this->db->quote($zone['zone_namekey']))->loadObjectList() ?: [];

			return [
				'zone'       => $pick((object) $zone),
				'sub_zones'  => array_map($pick, $kids),
				'belongs_to' => array_map($pick, $up),
			];
		});
	}
}
