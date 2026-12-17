<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Config;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * HikaShop → Configuration → "Sample data" → remove (controllers/config.php clearsample
 * → helper.sample clear()). HikaShop remembers which records its sample-data
 * install made (config sample_ids_<type>) and removes only those.
 */
final class DeleteSampleDataTool extends AbstractTool
{
	use HikashopBootTrait;

	private const TYPES = ['order', 'user', 'product', 'category', 'characteristic'];

	public function getName(): string { return 'delete_hikashop_sample_data'; }

	public function getDescription(): string
	{
		return 'Show or remove HikaShop\'s sample data (the demo orders, customers, products, categories and characteristics HikaShop\'s '
			. 'sample-data install made; it keeps a list of them and removes only those, as Configuration → Sample data → Remove does). Without '
			. 'type it only counts what is left. With type and confirm: true it deletes that kind. Needs core.admin on HikaShop. No undo.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'type'    => ['type' => 'string', 'enum' => self::TYPES, 'description' => 'Which sample records to remove (orders first, then customers, products, categories, characteristics).'],
				'confirm' => ['type' => 'boolean'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$type = isset($arguments['type']) ? (string) $arguments['type'] : null;

		if ($type !== null && !\in_array($type, self::TYPES, true)) {
			throw new \InvalidArgumentException('type must be one of ' . implode(', ', self::TYPES) . '.');
		}

		if ($type !== null && empty($arguments['confirm'])) {
			throw new \InvalidArgumentException('Removing sample data cannot be undone: send confirm: true (or leave type out to only count it).');
		}

		return $this->hkExec($actor, 'config', 'manage', function () use ($type): array {
			$sample  = hikashop_get('helper.sample');
			$removed = null;

			if ($type !== null) {
				$removed = (int) $sample->clear($type);
			}

			return ['ok' => true, 'removed' => $removed, 'type' => $type, 'left' => array_map('intval', (array) $sample->counts())];
		}, true);
	}
}
