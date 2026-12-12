<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** HikaShop's tables with row counts and columns. */
final class ListTablesTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'list_hikashop_tables'; }

	public function getDescription(): string
	{
		return 'List HikaShop\'s database tables (#__hikashop_*) with row counts and, optionally, their columns '
			. '(custom fields add columns to product, category, address, user, order, order_product and entry). '
			. 'Use the names with query_hikashop_table.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'with_columns' => ['type' => 'boolean', 'description' => 'Also list each table\'s columns. Default false.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, '', 'view', function () use ($arguments, $actor): array {
			$prefix = strtolower($this->db->getPrefix() . 'hikashop_');
			$tables = [];
			$admin  = $actor->authorise('core.admin', 'com_hikashop');

			foreach ($this->db->getTableList() as $t) {
				if (!str_starts_with(strtolower($t), $prefix)) {
					continue;
				}

				$name = substr($t, \strlen($prefix));

				// Tables of HikaShop's administrator-only screens: name only, like query_hikashop_table refuses them.
				if (!$admin && \in_array($name, ['config', 'field', 'massaction', 'massaction_processed', 'payment_token'], true)) {
					$tables[] = ['table' => $name, 'needs' => 'Configure ACL & Options (core.admin) on HikaShop'];
					continue;
				}

				$row = ['table' => $name, 'rows' => $this->hkCount($name)];

				if (!empty($arguments['with_columns'])) {
					$row['columns'] = $this->hkColumns($name);
				}

				$tables[] = $row;
			}

			return ['count' => \count($tables), 'tables' => $tables];
		});
	}
}
