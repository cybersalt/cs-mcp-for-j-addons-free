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

final class UpdateReleaseManagerBlacklistEntryTool extends AbstractTool
{
	use ReleaseManagerTrait;

	public function getName(): string { return 'update_release_manager_blacklist_entry'; }

	public function getDescription(): string
	{
		return 'Change a Release Manager blacklist entry: its type, value or reason (needs Edit), or switch it on or off with state '
			. '(1 = active, 0 = inactive; needs Edit State). Only the fields you send change. Values are checked as on create: '
			. 'a plain domain name or a public IP address, and a change that would block more than one existing installation needs confirm:true.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'required' => ['id'],
			'properties' => [
				'id'     => ['type' => 'integer', 'minimum' => 1],
				'type'   => ['type' => 'string', 'enum' => ['domain', 'ip']],
				'value'  => ['type' => 'string'],
				'reason' => ['type' => 'string', 'description' => 'Plain text; "" clears it.'],
				'state'  => ['type' => 'integer', 'enum' => [0, 1]],
				'confirm' => ['type' => 'boolean', 'description' => 'Needed when the change would block more than one existing installation.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$editsFields = isset($arguments['type']) || isset($arguments['value']) || \array_key_exists('reason', $arguments);

		if ($refusal = $this->requireReleaseManager($actor, $editsFields ? 'core.edit' : '', isset($arguments['state']) ? 'core.edit.state' : '')) {
			return $refusal;
		}

		if (!$editsFields && !isset($arguments['state'])) {
			return ToolResult::error('Nothing to change: send type, value, reason or state.');
		}

		$id      = (int) ($arguments['id'] ?? 0);
		$current = $this->csrmBlacklistRow($id);

		if ($current === null) {
			return ToolResult::error('Blacklist entry ' . $id . ' not found.');
		}

		$data = ['id' => $id];
		$type = (string) ($arguments['type'] ?? $current['type']);

		if (!\in_array($type, ['domain', 'ip'], true)) {
			return ToolResult::error('type must be "domain" or "ip".');
		}

		if (isset($arguments['type']) || isset($arguments['value'])) {
			$checked = $this->csrmBlacklistValue($type, $arguments['value'] ?? $current['value']);

			if ($checked['error'] !== null) {
				return ToolResult::error($checked['error'] . ' Nothing was saved.');
			}

			$clash = (int) $this->db->setQuery(
				$this->db->getQuery(true)
					->select($this->db->quoteName('id'))
					->from($this->db->quoteName('#__csrm_blacklist'))
					->where($this->db->quoteName('type') . ' = ' . $this->db->quote($type))
					->where($this->db->quoteName('value') . ' = ' . $this->db->quote($checked['value']))
					->where($this->db->quoteName('id') . ' <> ' . $id)
			)->loadResult();

			if ($clash) {
				return ToolResult::error('"' . $checked['value'] . '" is already on the blacklist as entry ' . $clash . '. Nothing was saved.');
			}

			$data['type']  = $type;
			$data['value'] = $checked['value'];
		}

		if (\array_key_exists('reason', $arguments)) {
			$data['reason'] = $this->csrmCleanText($arguments['reason']);
		}

		if (isset($arguments['state'])) {
			$data['state'] = (int) $arguments['state'];
		}

		// Switching on, or pointing an active entry elsewhere, is said out loud when it shuts out more than one site.
		$willBeActive = (int) ($data['state'] ?? $current['state']) === 1;
		$changesReach = isset($data['value']) || ($willBeActive && $current['state'] !== 1);
		$reach        = $this->csrmBlacklistReach($type, (string) ($data['value'] ?? $current['value']));

		if ($willBeActive && $changesReach && $reach > 1 && empty($arguments['confirm'])) {
			return ToolResult::error('This would block ' . $reach . ' existing installations' . ($type === 'domain' ? ' (the domain and its subdomains)' : ' last seen from that address') . '. '
				. 'Send confirm:true if that is what you want. Nothing was saved.');
		}

		$result = $this->saveAdminModel($this->csrmModel('Blacklist'), $data);
		$after  = $this->csrmBlacklistRow($id);

		// Read back: a plugin can stop a save without the model saying so.
		$notStored = [];

		foreach ($data as $field => $value) {
			if ($field !== 'id' && (string) ($after[$field] ?? '') !== (string) $value) {
				$notStored[$field] = ['sent' => $value, 'stored' => $after[$field] ?? null];
			}
		}

		if ($notStored !== []) {
			return ToolResult::json([
				'ok'                 => false,
				'not_stored_as_sent' => $notStored,
				'error'              => $result['error'] !== '' ? $this->csrmModelError($result['error']) : 'Release Manager did not store the change.',
				'entry'              => $after,
			], true);
		}

		$response = ['ok' => true, 'entry' => $after, 'installations_blocked' => $willBeActive ? $reach : 0];

		if (!$result['ok'] && $result['error'] !== '') {
			$response['post_save_warning'] = $this->csrmModelError($result['error']);
		}

		return ToolResult::json($response);
	}
}
