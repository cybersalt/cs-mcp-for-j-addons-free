<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Add a history note to an order without changing it (class.history addRecord()). */
final class AddOrderNoteTool extends AbstractTool
{
	use HikashopBootTrait;
	use OrdersTrait;

	public function getName(): string { return 'add_hikashop_order_note'; }

	public function getDescription(): string
	{
		return 'Add a note to a HikaShop order\'s history (an internal record; the customer is not told). The order itself does not change.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => ['id' => ['type' => 'integer'], 'order_number' => ['type' => 'string'], 'note' => ['type' => 'string']],
			'required' => ['note'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'order', 'manage', function () use ($arguments, $actor): array {
			$id   = $this->hkOrderId($arguments);
			$row  = $this->hkOrderRow($id);
			$note = trim((string) $this->hkCleanValue('history', 'history_data', (string) $this->hkFilterText((string) $arguments['note'])));

			if ($note === '') {
				return ['ok' => false, 'error' => 'note is empty.'];
			}

			$order = (object) [
				'order_id'     => $id,
				'order_status' => $row['order_status'],
				'old'          => (object) $row,
				'history'      => (object) [
					'history_reason'   => 'Note added by MCP for HikaShop (' . $actor->username . ')',
					'history_notified' => 0,
					'history_type'     => 'note',
					'history_data'     => $note,
				],
			];

			$historyClass = $this->hkClass('history');
			$ok           = $historyClass->addRecord($order);

			$last = $this->db->setQuery('SELECT history_id, history_created, history_type, history_data FROM #__hikashop_history WHERE history_order_id = ' . $id . ' ORDER BY history_id DESC', 0, 1)->loadAssoc();

			return ['ok' => $ok !== false, 'order_id' => $id, 'history' => $last];
		});
	}
}
