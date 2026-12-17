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
 * HikaShop → Configuration → Display → Address format: change or reset the template
 * HikaShop prints addresses with. HikaShop writes it as a PHP template override
 * (address_template.php) in every site and administrator template (class.config
 * writeAddressFormat()) and resets it by deleting those overrides
 * (controllers/config.php resetAddressFormat()).
 */
final class SetAddressFormatTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'set_hikashop_address_format'; }

	public function getDescription(): string
	{
		return 'Change or reset how HikaShop prints addresses (Configuration → Display → Address format): give format (placeholders like '
			. '{address_firstname} {address_lastname}, {address_city}, one per line as in HikaShop\'s editor) or reset: true for HikaShop\'s '
			. 'default. HikaShop stores the format as a PHP template file in every Joomla template, so this needs a Super User. '
			. 'get_hikashop_address_format shows the current one.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'format' => ['type' => 'string', 'description' => 'The new format (at most 20 000 characters).'],
				'reset'  => ['type' => 'boolean', 'description' => 'Go back to HikaShop\'s default format.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$hasFormat = isset($arguments['format']);
		$reset     = !empty($arguments['reset']);

		if ($hasFormat === $reset) {
			throw new \InvalidArgumentException('Give format, or reset: true (one of the two).');
		}

		return $this->hkExec($actor, 'config', 'manage', function () use ($reset, $arguments, $actor): array {
			$config = hikashop_config();

			if (!$actor->authorise('core.admin')) {
				return ['ok' => false, 'error' => 'HikaShop stores the address format as a PHP template file in every Joomla template; only a Super User may write or delete those. Nothing was changed.'];
			}

			if (!$reset) {
				$format = trim((string) $arguments['format']);

				if ($format === '' || mb_strlen($format) > 20000) {
					return ['ok' => false, 'error' => 'format: give the new format (1 to 20 000 characters). Nothing was changed.'];
				}

				if (trim((string) $config->getAddressFormat(true)) !== $format) {
					$config->writeAddressFormat($format);
					$config->setAddressFormatBackup($format);
				}
			} else {
				$failed = [];

				foreach ($this->db->setQuery('SELECT DISTINCT template, client_id FROM #__template_styles')->loadObjectList() ?: [] as $t) {
					if (!preg_match('/^[A-Za-z0-9_\-.]+$/', (string) $t->template)) {
						continue;
					}

					$path = JPATH_ROOT . ($t->client_id ? '/administrator' : '') . '/templates/' . $t->template . '/html/com_hikashop/' . ($t->client_id ? 'order' : 'address') . '/address_template.php';

					if (is_file($path) && !\Joomla\Filesystem\File::delete($path)) {
						$failed[] = $path;
					}
				}

				if ($failed !== []) {
					return ['ok' => false, 'error' => 'Could not delete: ' . implode(', ', $failed) . '.'];
				}

				$config->setAddressFormatBackup('');
			}

			$default = GetAddressFormatTool::withoutHeader((string) $config->getAddressFormat(true));
			$current = GetAddressFormatTool::withoutHeader((string) $config->getAddressFormat());

			return ['ok' => true, 'reset' => $reset, 'customised' => $current !== $default, 'format' => $current, 'default' => $default];
		}, true);
	}
}
