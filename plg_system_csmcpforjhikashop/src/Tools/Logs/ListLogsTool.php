<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Logs;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** HikaShop's log (payment notifications, errors, mails…) through class.log search(). */
final class ListLogsTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'list_hikashop_logs'; }

	public function getDescription(): string
	{
		return 'Read HikaShop\'s log (HikaShop → System → Logs: payment notifications, errors, mails, API calls), newest first. '
			. 'Filter by level, source, type, order, text. Card numbers are already masked by HikaShop; pass id to get one entry with its data.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'id'       => ['type' => 'integer', 'description' => 'One entry with its full data.'],
				'level'    => ['type' => 'string', 'description' => 'e.g. error, warning, info, debug.'],
				'source'   => ['type' => 'string', 'description' => 'e.g. a payment plugin name.'],
				'type'     => ['type' => 'string'],
				'order_id' => ['type' => 'integer'],
				'search'   => ['type' => 'string'],
			] + $this->hkPagingSchema(),
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'log', 'view', function () use ($arguments): array {
			if (!$this->hkTableExists('log')) {
				return ['ok' => false, 'error' => 'This HikaShop has no log table (HikaShop 6.4 or older).'];
			}

			$db = $this->db;

			if (!empty($arguments['id'])) {
				$row = $db->setQuery('SELECT * FROM #__hikashop_log WHERE log_id = ' . (int) $arguments['id'])->loadAssoc();

				if (!$row) {
					return ['ok' => false, 'error' => 'No log entry ' . (int) $arguments['id'] . '.'];
				}

				$row['log_created'] = $this->hkDate($row['log_created']);
				$row['log_data']    = $this->hkMaskParams($this->hkDecodeParams($row['log_data']));

				return ['entry' => $row];
			}

			$q = $db->getQuery(true)->from($db->quoteName('#__hikashop_log'));

			foreach (['level' => 'log_level', 'source' => 'log_source', 'type' => 'log_type'] as $arg => $col) {
				if (!empty($arguments[$arg])) {
					$q->where($db->quoteName($col) . ' = ' . $db->quote((string) $arguments[$arg]));
				}
			}

			if (!empty($arguments['order_id'])) {
				$q->where('log_order_id = ' . (int) $arguments['order_id']);
			}

			if (!empty($arguments['search'])) {
				$q->where('log_message LIKE ' . $db->quote($this->hkLike((string) $arguments['search'])));
			}

			$total = (int) $db->setQuery((clone $q)->select('COUNT(*)'))->loadResult();
			$q->select('log_id, log_created, log_level, log_source, log_type, log_message, log_order_id, log_user_id, log_ip, log_url, LENGTH(log_data) AS data_length')->order('log_id DESC');
			$rows = $db->setQuery($q, $this->hkOffset($arguments), $this->hkLimit($arguments))->loadAssocList() ?: [];

			foreach ($rows as &$r) {
				$r['log_created'] = $this->hkDate($r['log_created']);
			}

			unset($r);

			return ['total' => $total, 'count' => \count($rows), 'offset' => $this->hkOffset($arguments), 'entries' => $rows];
		});
	}
}
