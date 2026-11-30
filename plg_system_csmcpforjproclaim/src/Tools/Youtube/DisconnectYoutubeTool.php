<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Youtube;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Addons\Servers\Youtube\CWMAddonYoutube;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\ServerToolTrait;
use Joomla\CMS\User\User;

/**
 * The YouTube add-on's "disconnectOAuth" action (CwmserverController::addonAjax()
 * → CWMAddonYoutube::disconnectOAuth()): removes the stored OAuth tokens.
 * Proclaim gates addonAjax on core.manage only; removing a credential is held
 * to Super Users here, the same as writing one (brief rule 8).
 */
final class DisconnectYoutubeTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ServerToolTrait;

	public function getName(): string { return 'disconnect_proclaim_youtube'; }

	public function getDescription(): string
	{
		return 'Disconnect a YouTube server\'s OAuth connection: removes the stored access and refresh tokens, as the Disconnect button on '
			. 'the server\'s OAuth tab does. The API key, client id and secret stay. Afterwards description sync, captions, playlist write-back '
			. 'and live events stop until a Super User connects again in a browser (get_proclaim_server gives the link). Needs confirm: true. '
			. 'Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'server_id' => ['type' => 'integer', 'description' => 'YouTube server id.'],
				'confirm'   => ['type' => 'boolean', 'description' => 'Must be true.'],
			],
			'required'             => ['server_id', 'confirm'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'Disconnecting YouTube OAuth (a server credential)');

		$id  = $this->requirePositiveInt($arguments, 'server_id');
		$row = $this->svServerRow($id, $actor);

		if (strtolower((string) $row['type']) !== 'youtube') {
			throw new \InvalidArgumentException('Server ' . $id . ' is a ' . $row['type'] . ' server, not YouTube. Nothing was changed.');
		}

		$this->pcRequireNotCheckedOut($row, $actor, 'Server ' . $id);

		if (($arguments['confirm'] ?? false) !== true) {
			throw new \InvalidArgumentException('Disconnecting removes the stored OAuth tokens; reconnecting needs a Super User in a browser. Call again with confirm: true. Nothing was changed.');
		}

		$addon = new CWMAddonYoutube();

		if (!$addon->isOAuthConnected($id)) {
			return ToolResult::json(['ok' => true, 'server_id' => $id, 'changed' => false, 'message' => 'Server ' . $id . ' was not connected to YouTube OAuth. Nothing to do.']);
		}

		$addon->disconnectOAuth($id);

		if ($addon->isOAuthConnected($id)) {
			throw new \RuntimeException('Proclaim reported the disconnect, but server ' . $id . ' still has an OAuth token.');
		}

		$this->pcLog('UPDATED', (string) $row['server_name'], 'server', $id);

		return ToolResult::json(['ok' => true, 'server_id' => $id, 'changed' => true, 'oauth_connected' => false]);
	}
}
