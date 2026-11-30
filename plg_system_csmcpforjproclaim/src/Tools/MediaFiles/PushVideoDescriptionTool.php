<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Addons\CWMAddon;
use CWM\Component\Proclaim\Administrator\Helper\CwmdescriptionHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * The video description push of Proclaim's Administration screen
 * (CwmadminController::getVideoDescriptionXHR() to build it,
 * syncVideoDescriptionXHR() to send it): CwmdescriptionHelper builds the text
 * from the message (the server's description template, or Proclaim's default
 * layout with title, teachers, scriptures, intro, topics, chapters and link),
 * and the server's addon writes it to the video on the platform. Same checks
 * as syncVideoDescriptionXHR(): the platform supports it, the server is
 * published and set up for it. CwmadminController gates everything on global
 * core.admin, so this is Super User only.
 */
final class PushVideoDescriptionTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MediaFileSupportTrait;

	public function getName(): string { return 'push_proclaim_video_description'; }

	public function getDescription(): string
	{
		return 'Build the video description Proclaim writes to YouTube (or another platform that supports it) from a media '
			. 'file\'s message (title, teachers, scriptures, intro, topics, chapters, link back; the server\'s description '
			. 'template if it has one), and with confirm: true replace the video\'s description on the platform with it '
			. '(or with your own description). Without confirm it only shows the text and whether the server can take it. '
			. 'Super Users only, as in Proclaim\'s Administration screen. To pull metadata the other way use '
			. 'sync_proclaim_message_from_youtube.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'media_file_id' => ['type' => 'integer'],
				'description'   => ['type' => 'string', 'description' => 'Send this text instead of the built one.'],
				'confirm'       => ['type' => 'boolean', 'description' => 'true replaces the description on the platform; otherwise a preview.'],
			],
			'required'             => ['media_file_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'pushing a video description');

		$id      = $this->requirePositiveInt($arguments, 'media_file_id');
		$row     = $this->mfLoad($id, $actor);
		$studyId = (int) $row['study_id'];
		$server  = $this->pcRow('#__bsms_servers', (int) $row['server_id']);

		$built = CwmdescriptionHelper::buildVideoDescription($studyId, $id);
		$text  = isset($arguments['description']) && trim((string) $arguments['description']) !== '' ? (string) $arguments['description'] : $built;

		$type      = (string) ($server['type'] ?? '');
		$addon     = $type !== '' ? CWMAddon::getInstance($type) : null;
		$supported = $addon !== null && $addon->supportsDescriptionSync();
		$ready     = $supported && (int) ($server['published'] ?? 0) === 1 && $addon->isDescriptionSyncReady((int) $server['id']);

		$out = [
			'media_file_id'      => $id,
			'message_id'         => $studyId,
			'server'             => $server !== null ? ['id' => (int) $server['id'], 'name' => $server['server_name'], 'type' => $type, 'published' => (int) $server['published'] === 1] : null,
			'platform_supported' => $supported,
			'server_ready'       => $ready,
			'description'        => $text,
			'built_description'  => $text === $built ? null : $built,
		];

		if (($arguments['confirm'] ?? false) !== true) {
			return ToolResult::json($out + ['preview' => true, 'note' => 'Preview only; nothing was sent. confirm: true replaces the video\'s description on the platform.']);
		}

		// syncVideoDescriptionXHR(), lines 543-580.
		if (!$supported) {
			throw new \RuntimeException('This platform (' . ($type ?: 'no server') . ') does not support description sync. Nothing was sent.');
		}

		if ((int) ($server['published'] ?? 0) !== 1) {
			throw new \RuntimeException('That server is disabled. Nothing was sent.');
		}

		if (!$ready) {
			throw new \RuntimeException('That server is not configured for description sync yet (connect it in the server\'s settings). Nothing was sent.');
		}

		if (trim($text) === '') {
			throw new \RuntimeException('The description is empty (the message could not be read). Nothing was sent.');
		}

		$result = $addon->syncDescription($id, $text);

		if (empty($result['success'])) {
			throw new \RuntimeException('The platform refused the description: ' . strip_tags((string) ($result['error'] ?? 'no reason given')));
		}

		$this->pcLog('UPDATED', (string) $this->mfParams($row)->get('filename', '#' . $id), 'mediafile', $id);

		return ToolResult::json($out + ['preview' => false, 'sent' => true, 'platform_result' => $this->pcRedactSecrets($result)]);
	}
}
