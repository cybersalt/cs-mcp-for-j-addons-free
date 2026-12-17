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

/** HikaShop → Configuration → Display → CSS → edit → Save (controllers/config.php savecss). */
final class SaveCssTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_css'; }

	public function getDescription(): string
	{
		return 'Write one of HikaShop\'s CSS files and use it, as Configuration → Display → CSS → edit does: type frontend, backend or style, '
			. 'a name (letters, digits, _ -; HikaShop\'s own "default" and "old" files are never changed, as in HikaShop: pick another name, '
			. 'e.g. custom) and the CSS. use: false saves without switching HikaShop to it. Needs core.admin on HikaShop.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'type'    => ['type' => 'string', 'enum' => array_keys(GetCssTool::TYPES)],
				'name'    => ['type' => 'string', 'description' => 'File name part, e.g. custom.'],
				'content' => ['type' => 'string', 'description' => 'The whole CSS (at most 1 MB).'],
				'use'     => ['type' => 'boolean', 'description' => 'Make HikaShop use this file (default true).'],
			],
			'required'             => ['type', 'name', 'content'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$type = (string) ($arguments['type'] ?? '');
		$name = (string) ($arguments['name'] ?? '');

		if (!isset(GetCssTool::TYPES[$type])) {
			throw new \InvalidArgumentException('type must be frontend, backend or style.');
		}

		if (!preg_match('/^[A-Za-z0-9_\-]{1,60}$/', $name)) {
			throw new \InvalidArgumentException('name takes letters, digits, _ and - only (at most 60).');
		}

		// Without case: on a case-insensitive file system "Default" is HikaShop's "default" file.
		if (\in_array(strtolower($name), ['default', 'old'], true)) {
			throw new \InvalidArgumentException('HikaShop\'s "' . $name . '" file is replaced by every HikaShop update, so HikaShop never saves over it: pick another name (e.g. custom).');
		}

		$content = (string) ($arguments['content'] ?? '');

		if (\strlen($content) > 1048576) {
			throw new \InvalidArgumentException('content is over 1 MB.');
		}

		return $this->hkExec($actor, 'config', 'manage', function () use ($type, $name, $content, $arguments): array {
			// As HikaShop's form reads it (getString: Joomla's InputFilter), so no markup ends up in the file.
			$clean = $this->hkSafeText($content);
			$path  = HIKASHOP_MEDIA . 'css' . DIRECTORY_SEPARATOR . $type . '_' . $name . '.css';
			$new   = !is_file($path);

			if (!\Joomla\Filesystem\File::write($path, $clean)) {
				return ['ok' => false, 'error' => 'HikaShop\'s CSS folder is not writable (' . $type . '_' . $name . '.css). Nothing was saved.'];
			}

			$use = !\array_key_exists('use', $arguments) || !empty($arguments['use']);

			if ($use) {
				$setting = (object) [GetCssTool::TYPES[$type] => $name];
				hikashop_config()->save($setting);
			}

			return ['ok' => true, 'type' => $type, 'name' => $name, 'created' => $new, 'in_use' => $use, 'bytes' => \strlen($clean), 'changed_by_filter' => $clean !== $content];
		}, true);
	}
}
