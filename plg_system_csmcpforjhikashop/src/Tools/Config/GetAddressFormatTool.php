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

/** HikaShop → Configuration → Display → Address format, read (class.config getAddressFormat()). */
final class GetAddressFormatTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'get_hikashop_address_format'; }

	public function getDescription(): string
	{
		return 'How HikaShop prints addresses (Configuration → Display → Address format): the format in use, HikaShop\'s default, and whether '
			. 'it is customised. Change it with set_hikashop_address_format. Needs core.admin on HikaShop. No arguments.';
	}

	public function getInputSchema(): array { return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false]; }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->hkRefuseArguments($arguments);

		return $this->hkExec($actor, 'config', 'view', function (): array {
			$config  = hikashop_config();
			$default = self::withoutHeader((string) $config->getAddressFormat(true));
			$current = self::withoutHeader((string) $config->getAddressFormat());

			return ['customised' => $current !== $default, 'format' => $current, 'default' => $default];
		}, true);
	}

	/**
	 * The format without the file's opening PHP block (licence comment + "defined('_JEXEC')…").
	 * HikaShop strips it itself, but its pattern misses 6.8.5's "or defined('ABSPATH')" header.
	 */
	public static function withoutHeader(string $format): string
	{
		return trim((string) preg_replace('#^\s*<\?php\s*(?:/\*.*?\*/)?\s*defined\([^)]*\)[^;]*;\s*\?>#s', '', $format));
	}
}
