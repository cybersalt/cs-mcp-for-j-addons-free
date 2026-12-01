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
 * Add a domain or IP to Release Manager's blacklist, through its own
 * BlacklistModel so the table's checks and created/created_by run as they
 * do on the admin screen.
 */
final class CreateReleaseManagerBlacklistEntryTool extends AbstractTool
{
	use ReleaseManagerTrait;

	public function getName(): string { return 'create_release_manager_blacklist_entry'; }

	public function getDescription(): string
	{
		return 'Add a domain or IP address to Release Manager\'s blacklist, so it is refused updates, downloads and site links. '
			. 'type "domain" takes a plain domain name ("example.com", which also blocks its subdomains); type "ip" takes an IPv4 or IPv6 address. '
			. 'Optional reason (plain text) and state (1 = active, the default; 0 = saved but not blocking; setting it needs Edit State). '
			. 'Top-level domains, public suffixes such as "co.uk" and private or reserved IP addresses are refused, and an entry that would block more '
			. 'than one existing installation needs confirm:true. A value already on the list is refused: change that entry instead. Needs Release Manager\'s Create permission.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'required' => ['type', 'value'],
			'properties' => [
				'type'   => ['type' => 'string', 'enum' => ['domain', 'ip']],
				'value'  => ['type' => 'string', 'description' => 'The domain name or IP address.'],
				'reason' => ['type' => 'string', 'description' => 'Why it is blocked. Plain text.'],
				'state'  => ['type' => 'integer', 'enum' => [0, 1], 'description' => '1 = active (default), 0 = inactive. Needs Edit State.'],
				'confirm' => ['type' => 'boolean', 'description' => 'Needed when the entry would block more than one existing installation.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($refusal = $this->requireReleaseManager($actor, 'core.create', isset($arguments['state']) ? 'core.edit.state' : '')) {
			return $refusal;
		}

		$type = (string) ($arguments['type'] ?? '');

		if (!\in_array($type, ['domain', 'ip'], true)) {
			return ToolResult::error('type must be "domain" or "ip".');
		}

		$checked = $this->csrmBlacklistValue($type, $arguments['value'] ?? '');

		if ($checked['error'] !== null) {
			return ToolResult::error($checked['error'] . ' Nothing was saved.');
		}

		$existing = (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName('id'))
				->from($this->db->quoteName('#__csrm_blacklist'))
				->where($this->db->quoteName('type') . ' = ' . $this->db->quote($type))
				->where($this->db->quoteName('value') . ' = ' . $this->db->quote($checked['value']))
		)->loadResult();

		if ($existing) {
			return ToolResult::error('"' . $checked['value'] . '" is already on the blacklist as entry ' . $existing . '. Use update_release_manager_blacklist_entry to change it. Nothing was saved.');
		}

		$data = [
			'id'     => 0,
			'type'   => $type,
			'value'  => $checked['value'],
			'reason' => $this->csrmCleanText($arguments['reason'] ?? ''),
			'state'  => isset($arguments['state']) ? (int) $arguments['state'] : 1,
		];

		// An entry that would shut out more than one existing site is said out loud first.
		$reach = $this->csrmBlacklistReach($type, $checked['value']);

		if ($data['state'] === 1 && $reach > 1 && empty($arguments['confirm'])) {
			return ToolResult::error('"' . $checked['value'] . '" would block ' . $reach . ' existing installations' . ($type === 'domain' ? ' (the domain and its subdomains)' : ' last seen from that address') . '. '
				. 'Send confirm:true if that is what you want. Nothing was saved.');
		}

		$result = $this->saveAdminModel($this->csrmModel('Blacklist'), $data);

		if ($result['id'] <= 0) {
			return ToolResult::error('Release Manager refused the entry: ' . $this->csrmModelError($result['error']) . '. Nothing was saved.');
		}

		$response = ['ok' => true, 'entry' => $this->csrmBlacklistRow($result['id']), 'installations_blocked' => $data['state'] === 1 ? $reach : 0];

		if (!$result['ok'] && $result['error'] !== '') {
			$response['post_save_warning'] = $result['error'];
		}

		return ToolResult::json($response);
	}
}
