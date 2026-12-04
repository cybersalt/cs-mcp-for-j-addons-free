<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Announcements;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncementHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;

/**
 * Kunena's announcement form (AnnouncementController::save(), publish(),
 * unpublish()): "create" or "edit" permission (Kunena lets its moderators
 * manage announcements), KunenaAnnouncement::save(), the moderation log.
 * Announcements send no mail.
 */
final class SetAnnouncementTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'set_kunena_announcement'; }

	public function getDescription(): string
	{
		return 'Create a Kunena forum announcement (no id) or change one (id): title, short text, full text (BBCode), published, '
			. 'publish up/down dates, show-date flag. Only the fields given change on an existing one. Sends nothing.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'           => ['type' => 'integer', 'description' => 'Leave out to create.'],
				'title'        => ['type' => 'string'],
				'sdescription' => ['type' => 'string', 'description' => 'Short text shown in the banner (BBCode).'],
				'description'  => ['type' => 'string', 'description' => 'Full text, shown on "Read more" (BBCode).'],
				'published'    => ['type' => 'boolean'],
				'publish_up'   => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM:SS (UTC). Default now for a new one.'],
				'publish_down' => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM:SS (UTC); empty string = never.'],
				'showdate'     => ['type' => 'boolean'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireUser($actor);

		$id     = (int) ($arguments['id'] ?? 0);
		$fields = [];

		foreach (['title', 'sdescription', 'description'] as $k) {
			if (isset($arguments[$k])) {
				$fields[$k] = trim((string) $arguments[$k]);
			}
		}

		foreach (['published', 'showdate'] as $k) {
			if (isset($arguments[$k])) {
				$fields[$k] = $arguments[$k] ? 1 : 0;
			}
		}

		foreach (['publish_up', 'publish_down'] as $k) {
			if (\array_key_exists($k, $arguments)) {
				$v = trim((string) $arguments[$k]);

				if ($v === '') {
					$fields[$k] = '1000-01-01 00:00:00';
				} else {
					$ts = strtotime($v . (preg_match('/(Z|[+-]\d{2}:?\d{2}|UTC)$/i', $v) ? '' : ' UTC'));

					if ($ts === false) {
						throw new \InvalidArgumentException($k . ' is not a date.');
					}

					$fields[$k] = gmdate('Y-m-d H:i:s', $ts);
				}
			}
		}

		if ($id === 0 && (empty($fields['title']) || !isset($fields['sdescription']))) {
			throw new \InvalidArgumentException('A new announcement needs title and sdescription.');
		}

		$result = $this->kuRun($actor, function () use ($id, $fields): array {
			$announcement = KunenaAnnouncementHelper::get($id);

			if ($id && !$announcement->exists()) {
				return ['error' => 'No Kunena announcement with id ' . $id . '.'];
			}

			if (!$id) {
				$now     = gmdate('Y-m-d H:i:s');
				$fields += ['created' => $now, 'publish_up' => $now, 'publish_down' => '1000-01-01 00:00:00', 'published' => 1, 'showdate' => 1, 'description' => ''];
				$fields['created_by'] = (int) $this->kuMe()->userid;
			}

			$announcement->bind($fields);
			$denied = $announcement->tryAuthorise($id ? 'edit' : 'create', null, false);

			if ($denied) {
				return ['error' => 'Kunena refuses this for this account: ' . $denied->getMessage()];
			}

			$announcement->save();
			$this->kuLog(KunenaLog::TYPE_MODERATION, $id ? KunenaLog::LOG_ANNOUNCEMENT_EDIT : KunenaLog::LOG_ANNOUNCEMENT_CREATE, ['id' => $announcement->id]);

			return ['id' => (int) $announcement->id];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$row = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kunena_announcement') . ' WHERE id = ' . (int) $result['id'])->loadAssoc();

		return ToolResult::json(['ok' => \is_array($row), 'created' => $id === 0, 'announcement' => $row], !\is_array($row));
	}
}
