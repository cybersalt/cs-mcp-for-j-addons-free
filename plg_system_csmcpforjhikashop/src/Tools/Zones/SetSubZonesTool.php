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

/**
 * Add sub-zones to a zone or take them out (controllers/zone.php addchild →
 * class.zone addChildren(); the sub-zone list's delete → the zone_link row, as
 * HikaShop's toggle delete does). The zones themselves are not deleted.
 */
final class SetSubZonesTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'set_hikashop_sub_zones'; }

	public function getDescription(): string
	{
		return 'Add zones to a HikaShop zone as sub-zones, or take sub-zones out (e.g. make a tax zone "EU" out of countries, or a shipping '
			. 'zone out of states), as the zone screen\'s sub-zone list does. Taking a sub-zone out does not delete that zone.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'     => ['type' => 'integer', 'description' => 'The parent zone_id.'],
				'add'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'zone_ids to add (at most 300).'],
				'remove' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'zone_ids to take out (at most 300).'],
			],
			'required'             => ['id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$id     = (int) ($arguments['id'] ?? 0);
		$add    = !empty($arguments['add']) ? $this->hkIds($arguments, 'add', 300) : [];
		$remove = !empty($arguments['remove']) ? $this->hkIds($arguments, 'remove', 300) : [];

		if ($add === [] && $remove === []) {
			throw new \InvalidArgumentException('Give add and / or remove.');
		}

		return $this->hkExec($actor, 'zone', 'manage', function () use ($id, $add, $remove): array {
			$db   = $this->db;
			$zone = $this->hkLoadRow('zone', $id);

			if ($zone === null) {
				return ['ok' => false, 'error' => 'No zone ' . $id . '. Nothing was changed.'];
			}

			$all  = array_merge($add, $remove);
			$keys = $db->setQuery('SELECT zone_id, zone_namekey FROM #__hikashop_zone WHERE zone_id IN (' . implode(',', $all) . ')')->loadAssocList('zone_id', 'zone_namekey') ?: [];
			$miss = array_values(array_diff($all, array_map('intval', array_keys($keys))));

			if ($miss !== []) {
				return ['ok' => false, 'error' => 'No zones with these ids: ' . implode(', ', $miss) . '. Nothing was changed.'];
			}

			if (\in_array($id, $add, true)) {
				return ['ok' => false, 'error' => 'A zone cannot be its own sub-zone. Nothing was changed.'];
			}

			$added = [];

			if ($add !== []) {
				$added = (array) $this->hkClass('zone')->addChildren($zone['zone_namekey'], array_map(static fn ($z) => $keys[$z], $add));
			}

			$taken = 0;

			if ($remove !== []) {
				$in = implode(',', array_map(static fn ($z) => $db->quote($keys[$z]), $remove));
				$db->setQuery('DELETE FROM #__hikashop_zone_link WHERE zone_parent_namekey = ' . $db->quote($zone['zone_namekey']) . ' AND zone_child_namekey IN (' . $in . ')')->execute();
				$taken = (int) $db->getAffectedRows();
			}

			$count = (int) $db->setQuery('SELECT COUNT(*) FROM #__hikashop_zone_link WHERE zone_parent_namekey = ' . $db->quote($zone['zone_namekey']))->loadResult();

			return ['ok' => true, 'zone_id' => $id, 'added' => array_values($added), 'removed' => $taken, 'sub_zones' => $count];
		});
	}
}
