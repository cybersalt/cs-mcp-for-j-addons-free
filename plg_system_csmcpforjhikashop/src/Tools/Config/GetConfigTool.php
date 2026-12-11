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

/** HikaShop's configuration (#__hikashop_config), secrets masked. */
final class GetConfigTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'get_hikashop_config'; }

	public function getDescription(): string
	{
		return 'Read HikaShop\'s configuration (HikaShop → Configuration): every setting or the keys you name, '
			. 'or those matching a text. Keys, passwords and tokens are masked (reveal: true shows them). '
			. 'Needs core.admin on HikaShop, like HikaShop\'s Configuration screen.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'keys'   => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Exact config_namekey values.'],
				'search' => ['type' => 'string', 'description' => 'Only keys containing this text.'],
				'reveal' => ['type' => 'boolean', 'description' => 'Show secret values in full.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'config', 'view', function () use ($arguments, $actor): array {
			$reveal = $this->hkMayReveal($arguments, $actor);
			$db     = $this->db;
			$q      = $db->getQuery(true)->select(['config_namekey', 'config_value', 'config_default'])->from($db->quoteName('#__hikashop_config'))->order('config_namekey');

			if (!empty($arguments['keys'])) {
				$q->whereIn($db->quoteName('config_namekey'), array_map('strval', (array) $arguments['keys']), \Joomla\Database\ParameterType::STRING);
			}

			if (!empty($arguments['search'])) {
				$q->where($db->quoteName('config_namekey') . ' LIKE ' . $db->quote($this->hkLike((string) $arguments['search'])));
			}

			$out = [];

			foreach ($db->setQuery($q)->loadAssocList() ?: [] as $row) {
				$key = (string) $row['config_namekey'];
				$val = $row['config_value'];

				if ($key === 'default_params' || preg_match('/^(menu_|params_)[0-9]+$/', $key)) {
					$decoded = \is_string($val) && $val !== '' ? $this->hkDecodeParams(base64_decode($val, true) ?: '') : $val;
					$val     = $this->hkMaskParams($decoded, $reveal);
				} elseif (!$reveal && $this->hkIsSecretKey($key) && $val !== '' && $val !== null) {
					$val = $this->hkMask($val);
				}

				$out[$key] = $val;
			}

			$missing = array_values(array_diff((array) ($arguments['keys'] ?? []), array_keys($out)));

			return ['count' => \count($out), 'config' => $out] + ($missing ? ['not_found' => $missing] : []);
		}, true);
	}
}
