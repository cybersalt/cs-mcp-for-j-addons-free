<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The control panel's "hide the Simple Mode notice" link
 * (CwmcpanelController::hideSimpleNotice()): sets simple_mode_display = 0 in
 * the Administration settings. core.admin on Proclaim, like that controller.
 */
final class DismissSimpleModeNoticeTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'dismiss_proclaim_simple_mode_notice'; }

	public function getDescription(): string
	{
		return 'Hide the "Simple Mode is on" notice Proclaim shows on its edit screens, as the control panel\'s hide link does '
			. '(Simple Mode itself stays on). Needs Configure ACL & Options (core.admin) on Proclaim. Undo with '
			. 'update_proclaim_settings {"simple_mode_display": 1} (Super User).';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireAdmin($actor, 'Hiding the Simple Mode notice');

		$params = $this->pcAdminParams();

		if ((string) $params->get('simple_mode_display', '') === '0') {
			return ToolResult::json(['ok' => true, 'changed' => false, 'simple_mode_display' => 0]);
		}

		// The same write as hideSimpleNotice().
		$params->set('simple_mode_display', 0);
		$json = $params->toString();
		$db   = $this->db;

		$db->setQuery(
			$db->getQuery(true)
				->update($db->quoteName('#__bsms_admin'))
				->set($db->quoteName('params') . ' = :params')
				->where($db->quoteName('id') . ' = 1')
				->bind(':params', $json, ParameterType::STRING)
		)->execute();

		if ((string) $this->pcAdminParams()->get('simple_mode_display', '') !== '0') {
			throw new \RuntimeException('Proclaim\'s settings did not change. Nothing was hidden.');
		}

		$this->pcAdminLog('Simple Mode notice hidden', 'settings');

		return ToolResult::json(['ok' => true, 'changed' => true, 'simple_mode_display' => 0]);
	}
}
