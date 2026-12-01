<?php
/**
 * @package     MCP for Cybersalt Release Manager
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\Blacklist;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\ReleaseManagerTrait;
use Joomla\CMS\User\User;

/**
 * Release Manager's Blacklist screen: domains and IP addresses refused
 * updates, downloads and site links.
 */
final class ListReleaseManagerBlacklistTool extends AbstractTool
{
	use ReleaseManagerTrait;

	public function getName(): string { return 'list_release_manager_blacklist'; }

	public function getDescription(): string
	{
		return 'List Release Manager\'s blacklist: the domains and IP addresses it refuses updates, downloads and site links to '
			. '(a blocked domain also blocks its subdomains). Optional filters: type (domain/ip), state (1 = active, 0 = inactive), '
			. 'search (part of the value or reason), limit, offset. Newest first.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'type'   => ['type' => 'string', 'enum' => ['domain', 'ip']],
				'state'  => ['type' => 'integer', 'enum' => [0, 1], 'description' => '1 = active (blocking), 0 = inactive.'],
				'search' => ['type' => 'string', 'description' => 'Part of the value or the reason.'],
				'limit'  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200],
				'offset' => ['type' => 'integer', 'minimum' => 0],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($refusal = $this->requireReleaseManager($actor)) {
			return $refusal;
		}

		$limit  = max(1, min(200, (int) ($arguments['limit'] ?? 50)));
		$offset = max(0, (int) ($arguments['offset'] ?? 0));

		$q = $this->db->getQuery(true)
			->select($this->db->quoteName(['id', 'type', 'value', 'reason', 'state', 'created', 'created_by']))
			->from($this->db->quoteName('#__csrm_blacklist'));

		if (!empty($arguments['type'])) {
			$q->where($this->db->quoteName('type') . ' = ' . $this->db->quote((string) $arguments['type']));
		}

		if (isset($arguments['state'])) {
			$q->where($this->db->quoteName('state') . ' = ' . (int) $arguments['state']);
		}

		$search = trim((string) ($arguments['search'] ?? ''));

		if ($search !== '') {
			$like = $this->db->quote('%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%');
			$q->where('(' . $this->db->quoteName('value') . ' LIKE ' . $like . ' OR ' . $this->db->quoteName('reason') . ' LIKE ' . $like . ')');
		}

		$countQ = clone $q;
		$countQ->clear('select')->select('COUNT(*)');
		$total = (int) $this->db->setQuery($countQ)->loadResult();

		$q->order($this->db->quoteName('created') . ' DESC, ' . $this->db->quoteName('id') . ' DESC');
		$rows = $this->db->setQuery($q, $offset, $limit)->loadAssocList() ?: [];

		foreach ($rows as &$row) {
			$row['id']         = (int) $row['id'];
			$row['state']      = (int) $row['state'];
			$row['created_by'] = (int) $row['created_by'];
			$row['active']     = $row['state'] === 1;
		}
		unset($row);

		return ToolResult::json([
			'total'   => $total,
			'count'   => \count($rows),
			'limit'   => $limit,
			'offset'  => $offset,
			'entries' => $rows,
		]);
	}
}
