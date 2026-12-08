<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Attachments;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;

/**
 * Kunena's attachment delete (admin AttachmentsController::delete(), and the
 * edit form's "remove"): the attachment's "delete" permission,
 * KunenaAttachment::delete() (row and file), the [attachment] tag removed from
 * the post, the topic's attachment count.
 */
final class DeleteAttachmentsTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'delete_kunena_attachments'; }

	public function getDescription(): string
	{
		return 'Delete Kunena attachments with Kunena\'s own attachment class (the row and the file), take their [attachment] tags '
			. 'out of the posts and correct the topics\' attachment counts. dry_run lists them first.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer']], 'dry_run' => ['type' => 'boolean']],
			'required'             => ['ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireUser($actor);

		$ids  = $this->kuIds($arguments, 'attachment', 100);
		$rows = $this->db->setQuery('SELECT id, mesid, filename, filename_real, folder FROM ' . $this->db->quoteName('#__kunena_attachments') . ' WHERE id IN (' . implode(',', $ids) . ')')->loadAssocList('id') ?: [];

		if (!empty($arguments['dry_run'])) {
			return ToolResult::json(['ok' => true, 'dry_run' => true, 'would_delete' => array_values($rows)]);
		}

		$results = $this->kuRun($actor, function () use ($rows): array {
			$out = [];

			foreach ($rows as $id => $row) {
				$attachment = KunenaAttachmentHelper::get((int) $id);
				$denied     = $attachment->tryAuthorise('delete', null, false);

				if ($denied) {
					$out[] = ['id' => (int) $id, 'ok' => false, 'error' => 'Kunena refuses this for this account: ' . $denied->getMessage()];
					continue;
				}

				$mesid = (int) $attachment->mesid;
				$file  = JPATH_ROOT . '/' . $attachment->folder . '/' . $attachment->filename;
				$attachment->delete();

				// Only ever a file inside Kunena's attachments folder, whatever the row says.
				$real = realpath($file);
				$root = realpath(JPATH_ROOT . '/media/kunena/attachments');

				if ($real !== false && $root !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && is_file($real)) {
					@unlink($real);
				}

				if ($mesid > 0) {
					$message = KunenaMessageHelper::get($mesid, true);

					if ($message->exists()) {
						$text = preg_replace('/\[attachment\=' . (int) $id . '\].*?\[\/attachment\]/u', '', (string) $message->message) ?? (string) $message->message;

						if ($text !== $message->message) {
							$message->message = trim($text);
							$message->save();
						}

						$topic = KunenaTopicHelper::get((int) $message->thread, true);
						$topic->attachments = max(0, (int) $topic->attachments - 1);
						$topic->save(false);

						$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_ATTACHMENT_DELETE, ['id' => (int) $id, 'mesid' => $mesid], $message->getCategory(), $topic);
					}
				}

				$out[] = ['id' => (int) $id, 'ok' => true];
			}

			return $out;
		});

		foreach ($results as &$r) {
			if ($r['ok']) {
				$row     = $rows[$r['id']];
				$r['ok'] = $this->kuCount('kunena_attachments', 'id = ' . $r['id']) === 0 && !is_file(JPATH_ROOT . '/' . $row['folder'] . '/' . $row['filename']);
			}
		}

		unset($r);

		return ToolResult::json(['ok' => !\in_array(false, array_column($results, 'ok'), true), 'results' => $results, 'not_found' => array_values(array_diff($ids, array_map('intval', array_keys($rows))))]);
	}
}
