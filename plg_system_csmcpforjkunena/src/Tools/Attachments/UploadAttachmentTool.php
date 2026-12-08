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
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Image\KunenaImageHelper;

/**
 * Attach a file to an existing post, the way Kunena's upload + edit do: the
 * post's "edit" permission, the category's createimage / createfile
 * permission, Kunena's allowed extensions and size limits for this account,
 * KunenaImageHelper::isSafeFile() for images, KunenaAttachment::saveFile()
 * (Kunena picks the stored name; a protected forum gets a random one), then
 * the post's [attachment] tag and the topic's attachment count.
 */
final class UploadAttachmentTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'upload_kunena_attachment'; }

	public function getDescription(): string
	{
		return 'Attach a file (base64) to an existing Kunena post through Kunena\'s own attachment class, with Kunena\'s allowed '
			. 'file types and size limits for this account and its category permissions. inline: true also puts the '
			. '[attachment] tag at the end of the post\'s text so it shows in place. Your own posts, or any post as a moderator. '
			. 'Files that can run code (php, html, svg, js...) are always refused.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'message_id'     => ['type' => 'integer'],
				'filename'       => ['type' => 'string', 'description' => 'Name shown to readers, with extension.'],
				'content_base64' => ['type' => 'string'],
				'caption'        => ['type' => 'string'],
				'inline'         => ['type' => 'boolean', 'description' => 'Add the [attachment] tag to the post text.'],
			],
			'required'             => ['message_id', 'filename', 'content_base64'],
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

		$mesid = $this->requirePositiveInt($arguments, 'message_id');
		$name  = basename(str_replace('\\', '/', trim((string) ($arguments['filename'] ?? ''))));

		if ($name === '' || !str_contains($name, '.')) {
			throw new \InvalidArgumentException('filename needs a name and an extension.');
		}

		$ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		$base = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', pathinfo($name, PATHINFO_FILENAME)) ?: 'file');

		if ($this->kuActiveExtension($ext)) {
			throw new \InvalidArgumentException('".' . $ext . '" files can run on the server or in a visitor\'s browser, so they are never attached here, whatever Kunena\'s settings allow. Nothing was saved.');
		}

		// Kunena's largest allowed size (KB), checked before decoding anything.
		$params = $this->kuParams();
		$capKb  = max(1, (int) $params->get('imageSize', 150), (int) $params->get('fileSize', 150));
		$b64    = (string) ($arguments['content_base64'] ?? '');

		if (\strlen($b64) > (int) ceil($capKb * 1024 / 3) * 4 + 8) {
			throw new \InvalidArgumentException('The file is larger than Kunena allows (' . $capKb . ' KB at most). Nothing was saved.');
		}

		$data = base64_decode($b64, true);

		if ($data === false || $data === '') {
			throw new \InvalidArgumentException('content_base64 is empty or not base64.');
		}

		$tmp = rtrim((string) Factory::getApplication()->get('tmp_path', JPATH_ROOT . '/tmp'), '/') . '/kunena-mcp-' . bin2hex(random_bytes(8)) . '.tmp';

		try {
			$result = $this->kuRun($actor, function () use ($mesid, $name, $ext, $base, $tmp, $data, $arguments): array {
				$message = KunenaMessageHelper::get($mesid);

				if (!$message->exists()) {
					return ['error' => 'No Kunena post with id ' . $mesid . '.'];
				}

				$denied = $message->tryAuthorise('edit', null, false);

				if ($denied) {
					return ['error' => 'Kunena refuses editing this post for this account: ' . $denied->getMessage()];
				}

				// Written only once the account may edit the post, under a name that cannot run.
				if (file_put_contents($tmp, $data) === false) {
					return ['error' => 'Could not write the file to Joomla\'s tmp folder.'];
				}

				$category = $message->getCategory();
				$mime     = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
				$isImage  = str_starts_with($mime, 'image/');
				$allowed  = $isImage ? KunenaAttachmentHelper::getImageExtensions($category) : KunenaAttachmentHelper::getFileExtensions($category);

				if ($allowed === false || !\in_array($ext, array_map('strtolower', (array) $allowed), true)) {
					return ['error' => 'Kunena does not allow ".' . $ext . '" ' . ($isImage ? 'images' : 'files') . ' for this account in this category (allowed: ' . implode(', ', (array) $allowed) . ').'];
				}

				$denied = $category->tryAuthorise($isImage ? 'topic.post.attachment.createimage' : 'topic.post.attachment.createfile', null, false);

				if ($denied) {
					return ['error' => 'Kunena refuses this attachment: ' . $denied->getMessage()];
				}

				$limitKb = (int) $this->kuSetting($isImage ? 'imageSize' : 'fileSize', 0);

				if ($limitKb > 0 && \strlen($data) > $limitKb * 1024) {
					return ['error' => 'The file is ' . round(\strlen($data) / 1024) . ' KB; Kunena allows ' . $limitKb . ' KB for ' . ($isImage ? 'images' : 'files') . '.'];
				}

				if ($isImage && !KunenaImageHelper::isSafeFile($tmp)) {
					return ['error' => 'Kunena\'s image check refused this image (too many pixels or not a real image).'];
				}

				$attachment                = new KunenaAttachment();
				$attachment->userid        = (int) $message->userid ?: (int) $this->kuMe()->userid;
				$attachment->mesid         = $mesid;
				$attachment->filename_real = KunenaAttachmentHelper::getClientFilename($name);
				$attachment->filetype      = $mime;
				$attachment->size          = \strlen($data);
				$attachment->hash          = md5($data);
				$attachment->caption       = trim((string) ($arguments['caption'] ?? ''));
				$attachment->inline        = !empty($arguments['inline']) ? 1 : 0;
				$attachment->status        = 1;
				$attachment->saveFile($tmp, $base, $ext, true);

				if (!empty($arguments['inline'])) {
					$message->message = rtrim((string) $message->message) . "\n[attachment=" . (int) $attachment->id . ']' . $attachment->filename . '[/attachment]';
					$message->save();
				}

				$topic = KunenaTopicHelper::get((int) $message->thread, true);
				$topic->attachments++;
				$topic->save(false);
				$this->kuClearCache();

				return ['id' => (int) $attachment->id, 'stored_as' => $attachment->folder . '/' . $attachment->filename, 'type' => $mime];
			});
		} finally {
			if (is_file($tmp)) {
				@unlink($tmp);
			}
		}

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$row = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kunena_attachments') . ' WHERE id = ' . (int) $result['id'])->loadAssoc();
		$ok  = $row && (int) $row['mesid'] === $mesid && is_file(JPATH_ROOT . '/' . $row['folder'] . '/' . $row['filename']);

		return ToolResult::json(['ok' => $ok, 'attachment' => $result, 'checks' => ['row' => (bool) $row, 'file_on_disk' => $ok]], !$ok);
	}
}
