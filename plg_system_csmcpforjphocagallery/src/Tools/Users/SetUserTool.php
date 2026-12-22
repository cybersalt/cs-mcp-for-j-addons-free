<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Users;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;

/**
 * Phoca Gallery's Users screen (publish, approve the avatar, "delete" which
 * clears the avatar) and the user panel's avatar upload (site
 * user.uploadavatar: canUpload(), a random file name in avatars/, thumbnails,
 * the user row, the old avatar removed from disk), with the same checks on the
 * file's bytes as upload_phocagallery_image.
 */
final class SetUserTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'set_phocagallery_user'; }

	public function getDescription(): string
	{
		return 'Change a member\'s Phoca Gallery profile: approve or disapprove their avatar, publish / unpublish them, clear the '
			. 'avatar (Phoca Gallery\'s "delete" on its Users screen), or upload a new avatar (base64, checked by Phoca Gallery\'s '
			. 'upload code, as its user panel does, and refused with PHP or script code in it). Creates the profile if the member has none.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'user_id'          => ['type' => 'integer', 'description' => 'Joomla user id.'],
				'approved'         => ['type' => 'boolean'],
				'published'        => ['type' => 'boolean'],
				'clear_avatar'     => ['type' => 'boolean'],
				'avatar_file_name' => ['type' => 'string', 'description' => 'With avatar_base64, e.g. "me.jpg" (only the extension is used).'],
				'avatar_base64'    => ['type' => 'string'],
			],
			'required'   => ['user_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$userId = $this->requirePositiveInt($arguments, 'user_id');
		$own    = $userId === (int) $actor->id;
		$state  = \array_key_exists('approved', $arguments) || \array_key_exists('published', $arguments);

		// Your own avatar is a front-end right; anyone else's is an administrator edit.
		// Clearing someone else's avatar is Phoca Gallery's Users "delete": core.delete.
		$this->pgRequire($actor, ...array_merge(
			$own && !$state ? [] : ['core.edit'],
			$state ? ['core.edit.state'] : [],
			!$own && !empty($arguments['clear_avatar']) ? ['core.delete'] : []
		));

		if (!$this->pgUsers([$userId])) {
			throw new \InvalidArgumentException('No Joomla user with id ' . $userId . '.');
		}

		$db  = $this->db;
		$row = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__phocagallery_user') . ' WHERE userid = ' . $userId)->loadAssoc();

		if (!empty($arguments['clear_avatar']) && !empty($arguments['avatar_base64'])) {
			throw new \InvalidArgumentException('Send clear_avatar or a new avatar, not both.');
		}

		$did = [];

		// New avatar.
		if (!empty($arguments['avatar_base64'])) {
			$ext = strtolower(pathinfo((string) ($arguments['avatar_file_name'] ?? ''), PATHINFO_EXTENSION));

			if (!\in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) {
				throw new \InvalidArgumentException('avatar_file_name must end in jpg, jpeg, png, gif, webp or avif.');
			}

			if (!(int) $this->pgParams()->get('enable_upload_avatar', 1) && !$actor->authorise('core.edit', 'com_phocagallery')) {
				throw new \RuntimeException('Avatar upload is switched off in Phoca Gallery\'s Options.');
			}

			$encoded = preg_replace('/\s+/', '', (string) $arguments['avatar_base64']);
			$limit   = (int) $this->pgParams()->get('upload_maxsize', 3145728);
			$limit   = $limit > 0 ? min($limit, 10485760) : 10485760;

			if (\strlen($encoded) > (int) ceil($limit / 3) * 4 + 4) {
				throw new \InvalidArgumentException('The avatar is larger than the upload limit (' . $limit . ' bytes).');
			}

			$bytes = base64_decode($encoded, true);

			if ($bytes === false || $bytes === '') {
				throw new \InvalidArgumentException('avatar_base64 is not valid base64.');
			}

			$tmpDir = (string) Factory::getApplication()->get('tmp_path', JPATH_ROOT . '/tmp');
			$tmp    = @tempnam(is_dir($tmpDir) && is_writable($tmpDir) ? $tmpDir : sys_get_temp_dir(), 'pgav');

			if ($tmp === false || file_put_contents($tmp, $bytes) !== \strlen($bytes)) {
				throw new \RuntimeException('Could not write the temporary file.');
			}

			unset($bytes);

			try {
				$this->pgCheckImageHeader($tmp, $ext);

				$name = $this->pgRun($actor, function () use ($tmp, $ext): string {
					$name = md5(uniqid((string) time(), true)) . '.' . $ext;
					$file = ['name' => $name, 'tmp_name' => $tmp, 'size' => (int) filesize($tmp), 'type' => '', 'error' => 0];
					$err  = '';

					if (!\PhocaGalleryFileUpload::canUpload($file, $err, 0)) {
						throw new \InvalidArgumentException('Phoca Gallery refused the avatar: ' . strip_tags(\Joomla\CMS\Language\Text::_((string) $err)) . '.');
					}

					$this->pgCheckImageContent($tmp, $name);
					$this->pgMakeFolder('avatars');

					if (!@copy($tmp, $this->pgImagesRoot() . '/avatars/' . $name)) {
						throw new \RuntimeException('Could not write the avatar into images/phocagallery/avatars.');
					}

					\PhocaGalleryFileThumbnail::getOrCreateThumbnail('avatars/' . $name, '', 1, 1, 1, 1);

					return $name;
				});
			} finally {
				@unlink($tmp);
			}

			$old = $row ? (string) $row['avatar'] : '';

			if ($row) {
				$db->setQuery('UPDATE ' . $db->quoteName('#__phocagallery_user') . ' SET avatar = ' . $db->quote($name) . ' WHERE id = ' . (int) $row['id'])->execute();
			} else {
				$approved = (int) $this->pgParams()->get('enable_avatar_approve', 0) ? 0 : 1;
				$ordering = (int) $db->setQuery('SELECT MAX(ordering) FROM ' . $db->quoteName('#__phocagallery_user'))->loadResult() + 1;
				$db->setQuery(
					'INSERT INTO ' . $db->quoteName('#__phocagallery_user') . ' (userid, avatar, published, approved, ordering, params, language) VALUES ('
					. $userId . ', ' . $db->quote($name) . ', 1, ' . $approved . ', ' . $ordering . ", '', '*')"
				)->execute();
			}

			if ($old !== '' && $old !== $name) {
				$this->removeAvatarFiles($actor, $old);
			}

			$did[] = 'avatar uploaded';
		}

		if (!empty($arguments['clear_avatar'])) {
			if ($row) {
				$this->pgRun($actor, function () use ($row): void {
					$model = $this->pgModel('PhocaGalleryUser');
					$cid   = [(int) $row['id']];
					$model->delete($cid);
				});
				$did[] = 'avatar cleared (Phoca Gallery keeps the file)';
			}
		}

		$row = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__phocagallery_user') . ' WHERE userid = ' . $userId)->loadAssoc();

		if ($state) {
			if (!$row) {
				$ordering = (int) $db->setQuery('SELECT MAX(ordering) FROM ' . $db->quoteName('#__phocagallery_user'))->loadResult() + 1;
				$db->setQuery(
					'INSERT INTO ' . $db->quoteName('#__phocagallery_user') . " (userid, avatar, published, approved, ordering, params, language) VALUES ("
					. $userId . ", '', 1, 0, " . $ordering . ", '', '*')"
				)->execute();
				$row = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__phocagallery_user') . ' WHERE userid = ' . $userId)->loadAssoc();
			}

			$this->pgRun($actor, function () use ($row, $arguments): void {
				$model = $this->pgModel('PhocaGalleryUser');

				if (\array_key_exists('approved', $arguments)) {
					$pks = [(int) $row['id']];

					if (!$model->approve($pks, (int) (bool) $arguments['approved'])) {
						throw new \RuntimeException('Phoca Gallery did not change the approval: ' . $this->pgModelError($model, 'unknown error') . '.');
					}
				}

				if (\array_key_exists('published', $arguments)) {
					$pks = [(int) $row['id']];

					if (!$model->publish($pks, (int) (bool) $arguments['published'])) {
						throw new \RuntimeException('Phoca Gallery did not change the published state: ' . $this->pgModelError($model, 'unknown error') . '.');
					}
				}
			});

			$did[] = 'state changed';
		}

		if (!$did) {
			throw new \InvalidArgumentException('Nothing to do: send approved, published, clear_avatar or a new avatar.');
		}

		$row = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__phocagallery_user') . ' WHERE userid = ' . $userId)->loadAssoc();

		return ToolResult::json(['ok' => true, 'done' => $did, 'user' => $row ? [
			'id' => (int) $row['id'], 'user_id' => (int) $row['userid'], 'published' => (int) $row['published'], 'approved' => (int) $row['approved'],
			'avatar' => (string) $row['avatar'] !== '' ? 'images/phocagallery/avatars/' . $row['avatar'] : null,
		] : null]);
	}

	/** The old avatar and its thumbnails, only ever inside images/phocagallery/avatars. */
	private function removeAvatarFiles(User $actor, string $old): void
	{
		$old = basename($old);

		if ($old === '' || !preg_match('/^[A-Za-z0-9_-]+\.(jpe?g|png|gif|webp|avif)$/i', $old) || $old[0] === '.') {
			return;
		}

		$this->pgRun($actor, function () use ($old): void {
			\PhocaGalleryFileThumbnail::deleteFileThumbnail('avatars/' . $old, 1, 1, 1);

			if (is_file($this->pgImagesRoot() . '/avatars/' . $old)) {
				@unlink($this->pgImagesRoot() . '/avatars/' . $old);
			}
		});
	}
}
