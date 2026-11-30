<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * Proclaim's server add-ons (admin/src/Addons/Servers), as the type picker
 * (CwmserversModel::getServerOptions()) and each type's form (the add-on XML
 * CwmserverModel::getAddonServerForm() loads) define them. Read gate only, like
 * the type picker itself.
 */
final class ListServerTypesTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ServerToolTrait;

	public function getName(): string { return 'list_proclaim_server_types'; }

	public function getDescription(): string
	{
		return 'List Proclaim\'s server types (YouTube, Vimeo, Wistia, Local, Direct, Embed, ...) with what each platform supports and the '
			. 'fields of each type: params (the server\'s settings) and media (defaults for its media files), each with name, field type, label, '
			. 'allowed values and default. Credential fields are flagged secret (Super Users only can set them); display_only fields are form '
			. 'buttons, not settings. Pass type for one type. Use the names in create_proclaim_server / update_proclaim_server.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'type' => ['type' => 'string', 'description' => 'One type key (e.g. "youtube"). Omit for all.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$types = $this->svTypes();
		$only  = isset($arguments['type']) && $arguments['type'] !== '' ? $this->svValidType((string) $arguments['type']) : '';

		if ($only !== '' && !isset($types[$only])) {
			throw new \InvalidArgumentException('Proclaim has no server type "' . $only . '". Types: ' . implode(', ', array_keys($types)) . '.');
		}

		$out = [];

		foreach ($types as $key => $info) {
			if ($only !== '' && $key !== $only) {
				continue;
			}

			$fields = $this->svFields($key);
			$addon  = $this->svAddon($key);
			$caps   = [];

			if ($addon !== null) {
				foreach (['supportsStats' => 'platform_stats', 'supportsPlaylists' => 'playlists', 'supportsPlaylistWriteback' => 'playlist_writeback',
					'supportsConnectionTest' => 'connection_test', 'supportsDescriptionSync' => 'description_sync', 'supportsLiveEvents' => 'live_events',
					'supportsChapters' => 'chapters', 'supportsCaptions' => 'captions'] as $method => $label) {
					if (method_exists($addon, $method) && $addon->$method()) {
						$caps[] = $label;
					}
				}
			}

			$entry = $info + [
				'capabilities'     => $caps,
				'platform_actions' => $addon !== null ? array_values(array_diff($addon->getAjaxActions(), ['testApi'])) : [],
				'credentials'      => array_keys(array_filter($fields['params'], static fn (array $s): bool => !empty($s['secret']) && empty($s['display_only']))),
				'params'           => array_values($fields['params']),
				'media'            => array_values($fields['media']),
			];

			if ($key === 'youtube') {
				$entry['oauth_note'] = 'YouTube write features (description sync, captions, playlist write-back, live events) need OAuth. Save client_id and '
					. 'client_secret, then a Super User connects in a browser (get_proclaim_server gives the link).';
			}

			$out[] = $entry;
		}

		return ToolResult::json(['count' => \count($out), 'types' => $out]);
	}
}
