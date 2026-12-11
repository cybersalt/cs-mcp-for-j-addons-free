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

/**
 * HikaShop's own post-install step (helpers/update.php runPostInstall()),
 * which normally runs the first time an administrator opens HikaShop after
 * installing it. An install made without opening the administrator (MCP for
 * J's install_extension, a CLI install) has no zones, currencies or order
 * statuses until it runs.
 */
final class CompleteInstallTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'complete_hikashop_install'; }

	public function getDescription(): string
	{
		return 'Finish a HikaShop install that has never been opened in the administrator (check_hikashop_health reports it): runs HikaShop\'s '
			. 'own post-install step, exactly what opening Components → HikaShop the first time does: its default data (zones, currencies, '
			. 'order statuses, the root categories), upload folders, menu and its bundled modules and plugins. Refused when the install is '
			. 'already complete. Needs core.admin on HikaShop.';
	}

	public function getInputSchema(): array { return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false]; }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'config', 'manage', function (): array {
			$before = $this->hkEdition();

			if ($before['install_complete']) {
				return ['ok' => false, 'error' => 'HikaShop\'s install is already complete. Nothing was done.'];
			}

			$update = hikashop_get('helper.update');

			if (!\is_object($update) || !method_exists($update, 'runPostInstall')) {
				return ['ok' => false, 'error' => 'This HikaShop has no post-install helper. Open Components → HikaShop once in the administrator.'];
			}

			$update->runPostInstall();

			return [
				'ok'     => $this->hkEdition()['install_complete'],
				'counts' => [
					'zones'          => $this->hkCount('zone'),
					'currencies'     => $this->hkCount('currency'),
					'order_statuses' => $this->hkCount('orderstatus'),
					'categories'     => $this->hkCount('category'),
				],
			];
		}, true);
	}
}
