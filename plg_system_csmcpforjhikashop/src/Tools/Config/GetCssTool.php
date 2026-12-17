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
 * HikaShop → Configuration → Display → CSS: its three style sheets (front end,
 * administrator, product page style), each a file media/com_hikashop/css/<type>_<name>.css
 * chosen by the setting css_<type>.
 */
final class GetCssTool extends AbstractTool
{
	use HikashopBootTrait;

	public const TYPES = ['frontend' => 'css_frontend', 'backend' => 'css_backend', 'style' => 'css_style'];

	public function getName(): string { return 'get_hikashop_css'; }

	public function getDescription(): string
	{
		return 'Read one of HikaShop\'s CSS files (Configuration → Display → CSS): type frontend (the shop), backend (HikaShop\'s administrator) '
			. 'or style (product listing style). Lists the files there are for that type, which one is in use, and the content of the one asked '
			. 'for (default: the one in use). Needs core.admin on HikaShop.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'type' => ['type' => 'string', 'enum' => array_keys(self::TYPES)],
				'name' => ['type' => 'string', 'description' => 'The file\'s name part (e.g. default, custom); default the one in use.'],
			],
			'required'             => ['type'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$type = (string) ($arguments['type'] ?? '');

		if (!isset(self::TYPES[$type])) {
			throw new \InvalidArgumentException('type must be frontend, backend or style.');
		}

		return $this->hkExec($actor, 'config', 'view', function () use ($type, $arguments): array {
			$current = (string) hikashop_config()->get(self::TYPES[$type], 'default');
			$name    = (string) ($arguments['name'] ?? $current);

			if (!preg_match('/^[A-Za-z0-9_\-]{1,60}$/', $name)) {
				return ['ok' => false, 'error' => 'name takes letters, digits, _ and - only.'];
			}

			$dir   = HIKASHOP_MEDIA . 'css' . DIRECTORY_SEPARATOR;
			$files = [];

			foreach (glob($dir . $type . '_*.css') ?: [] as $f) {
				$files[] = substr(basename($f, '.css'), \strlen($type) + 1);
			}

			$path = $dir . $type . '_' . $name . '.css';

			return [
				'type'    => $type,
				'in_use'  => $current === '' ? '(none)' : $current,
				'files'   => $files,
				'name'    => $name,
				'exists'  => is_file($path),
				'content' => is_file($path) ? (string) file_get_contents($path) : null,
				'note'    => \in_array($name, ['default', 'old'], true) ? 'HikaShop does not let you change its "' . $name . '" file (updates replace it): save_hikashop_css saves under another name.' : null,
			];
		}, true);
	}
}
