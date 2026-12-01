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

final class GetReleaseManagerBlacklistEntryTool extends AbstractTool
{
	use ReleaseManagerTrait;

	public function getName(): string { return 'get_release_manager_blacklist_entry'; }

	public function getDescription(): string
	{
		return 'Read one Release Manager blacklist entry by id: type (domain or ip), value, reason, state (1 = active) and when and by whom it was added. '
			. 'Also says how many refusals the activity log recorded for that domain (with its subdomains) or IP, and how many installations it covers.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'required' => ['id'],
			'properties' => [
				'id' => ['type' => 'integer', 'minimum' => 1],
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

		$row = $this->csrmBlacklistRow((int) ($arguments['id'] ?? 0));

		if ($row === null) {
			return ToolResult::error('Blacklist entry ' . (int) ($arguments['id'] ?? 0) . ' not found.');
		}

		$hits = $this->db->getQuery(true)
			->select('COUNT(*)')
			->from($this->db->quoteName('#__csrm_activity_log'))
			->where($this->db->quoteName('event_type') . ' = ' . $this->db->quote('blacklist_hit'));

		if ($row['type'] === 'ip') {
			$hits->where($this->db->quoteName('ip_address') . ' = ' . $this->db->quote($row['value']));
		} else {
			// A domain entry also blocks its subdomains, so their refusals count too.
			$hits->where('(' . $this->db->quoteName('domain') . ' = ' . $this->db->quote($row['value'])
				. ' OR ' . $this->db->quoteName('domain') . ' LIKE ' . $this->db->quote('%.' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $row['value'])) . ')');
		}

		$row['blacklist_hits_logged']  = (int) $this->db->setQuery($hits)->loadResult();
		$row['installations_affected'] = $this->csrmBlacklistReach($row['type'], $row['value']);

		return ToolResult::json($row);
	}
}
