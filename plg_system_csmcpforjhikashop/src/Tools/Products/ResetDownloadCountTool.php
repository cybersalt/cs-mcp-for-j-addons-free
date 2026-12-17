<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** The order screen's "reset the download counter" link (controllers/file.php resetdownload → class.file resetdownload()). */
final class ResetDownloadCountTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'reset_hikashop_download_count'; }

	public function getDescription(): string
	{
		return 'Reset how many times a downloadable product file was downloaded (HikaShop\'s download limit counter), for one order or '
			. 'for every order, as the order screen\'s reset link does, so the customer can download it again.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'file_id'  => ['type' => 'integer', 'description' => 'The product file (get_hikashop_product → files).'],
				'order_id' => ['type' => 'integer', 'description' => 'Only this order (leave out for every order).'],
			],
			'required'             => ['file_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$fileId  = (int) ($arguments['file_id'] ?? 0);
		$orderId = (int) ($arguments['order_id'] ?? 0);

		return $this->hkExec($actor, 'file', 'manage', function () use ($fileId, $orderId): array {
			$where = 'file_id = ' . $fileId . ($orderId > 0 ? ' AND order_id = ' . $orderId : '');
			$rows  = (int) $this->db->setQuery('SELECT COUNT(*) FROM #__hikashop_download WHERE ' . $where)->loadResult();

			if ($rows === 0) {
				return ['ok' => false, 'error' => 'No downloads recorded for file ' . $fileId . ($orderId > 0 ? ' in order ' . $orderId : '') . '. Nothing was changed.'];
			}

			$this->hkClass('file')->resetdownload($fileId, $orderId);

			return ['ok' => true, 'file_id' => $fileId, 'order_id' => $orderId ?: null, 'counters_reset' => $rows];
		});
	}
}
