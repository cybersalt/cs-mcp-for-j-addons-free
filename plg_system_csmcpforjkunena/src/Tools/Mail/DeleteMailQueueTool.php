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

/** Kunena's admin Mails queue "Remove" and "Purge" (MailsqueuesController), which delete queue rows directly. */
final class DeleteMailQueueTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'delete_kunena_mail_queue'; }

	public function getDescription(): string
	{
		return 'Remove notifications from Kunena\'s mail queue before the Kunena task sends them: given ids, all unsent ones, or '
			. '(purge) every row including sent ones. A removed notification is never sent.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'        => ['type' => 'array', 'items' => ['type' => 'integer']],
				'all_unsent' => ['type' => 'boolean'],
				'purge'      => ['type' => 'boolean', 'description' => 'Delete every row, sent or not.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.delete');

		if (($before = $this->kuMailQueue()) === null) {
			return ToolResult::json(['ok' => true, 'note' => 'No notification queue table on this Kunena.']);
		}

		$table = $this->db->quoteName('#__kunena_notifications_mailsqueue');

		if (!empty($arguments['purge'])) {
			$this->db->setQuery('DELETE FROM ' . $table)->execute();
		} elseif (!empty($arguments['all_unsent'])) {
			$this->db->setQuery('DELETE FROM ' . $table . ' WHERE send = 0')->execute();
		} else {
			$ids = $this->kuIds($arguments, 'queue row', 500);
			$this->db->setQuery('DELETE FROM ' . $table . ' WHERE id IN (' . implode(',', $ids) . ')')->execute();
		}

		$deleted = $this->db->getAffectedRows();

		return ToolResult::json(['ok' => true, 'deleted' => $deleted, 'queue_before' => $before, 'queue_after' => $this->kuMailQueue()]);
	}
}
