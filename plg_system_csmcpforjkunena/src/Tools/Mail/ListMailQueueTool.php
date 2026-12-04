<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Mail;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/**
 * Kunena 7.1's notification queue (#__kunena_notifications_mailsqueue,
 * Kunena's admin "Mails queue"): one row per post to notify about, holding
 * the recipient list. The Kunena scheduled task sends and marks them.
 */
final class ListMailQueueTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'list_kunena_mail_queue'; }

	public function getDescription(): string
	{
		return 'List Kunena\'s notification mail queue: each queued notification\'s post, subject, category, number of recipients '
			. '(addresses only with include_recipients), and whether it was sent. Use it to check that posting queued nothing. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['unsent_only' => ['type' => 'boolean'], 'include_recipients' => ['type' => 'boolean'], 'limit' => ['type' => 'integer']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor);

		if ($this->kuMailQueue() === null) {
			return ToolResult::json(['rows' => 0, 'note' => 'This Kunena has no notification queue table (before 7.1 it mailed at once).']);
		}

		if (!empty($arguments['include_recipients']) && !$actor->authorise('core.manage', 'com_users')) {
			throw new \RuntimeException('include_recipients needs core.manage on com_users.');
		}

		$rows = $this->db->setQuery(
			'SELECT * FROM ' . $this->db->quoteName('#__kunena_notifications_mailsqueue') . (!empty($arguments['unsent_only']) ? ' WHERE send = 0' : '') . ' ORDER BY id DESC',
			0,
			max(1, min(500, (int) ($arguments['limit'] ?? 100)))
		)->loadAssocList() ?: [];

		return ToolResult::json([
			'queue' => $this->kuMailQueue(),
			'items' => array_map(static function (array $r) use ($arguments): array {
				$list = json_decode((string) $r['emailListJson'], true) ?: [];

				return [
					'id' => (int) $r['id'], 'message_id' => (int) $r['messageId'], 'subject' => (string) $r['subject'], 'category' => (string) $r['categoryName'],
					'url' => (string) $r['url'], 'recipients' => \count($list), 'sent' => (int) $r['send'] === 1,
					'recipient_emails' => !empty($arguments['include_recipients']) ? array_values(array_filter(array_map(static fn ($e) => \is_array($e) ? ($e['email'] ?? null) : null, $list))) : null,
				];
			}, $rows),
		]);
	}
}
