<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\MassActions;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** The mass action screen's "Clear history" button (controllers/massaction.php clearhistory → class.massaction clearProcessed()). */
final class ClearMassActionHistoryTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'clear_hikashop_mass_action_history'; }

	public function getDescription(): string
	{
		return 'Empty a HikaShop mass action\'s list of records it already handled (used when its "once" option is on), as its '
			. '"Clear history" button, so its next run handles every matching record again. Needs core.admin on HikaShop.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'description' => 'The massaction_id.']], 'required' => ['id'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$id = (int) ($arguments['id'] ?? 0);

		return $this->hkExec($actor, 'massaction', 'manage', function () use ($id): array {
			$class = $this->hkClass('massaction');

			if ($id <= 0 || !$class->get($id)) {
				return ['ok' => false, 'error' => 'No mass action ' . $id . '.'];
			}

			$n = $class->countProcessed($id);
			$class->clearProcessed($id);

			return ['ok' => true, 'id' => $id, 'records_forgotten' => $n];
		}, true);
	}
}
