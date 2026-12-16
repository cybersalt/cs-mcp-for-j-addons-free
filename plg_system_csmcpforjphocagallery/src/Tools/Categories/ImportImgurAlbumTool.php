<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/**
 * The category form's "Import Imgur images" button: the category model's own
 * loadExtImagesI().
 *
 * ⚠️ Phoca Gallery's storeImage() first deletes EVERY image row in the
 * category (its query matches local images too: "even 0 as exttype for
 * internal images"), leaving their tags, comments, ratings and thumbnails
 * behind. So this refuses while the category holds local images, unless
 * replace_local_images is true, and always lists what will go.
 */
final class ImportImgurAlbumTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'import_phocagallery_imgur_album'; }

	public function getDescription(): string
	{
		return 'Import an Imgur album into a Phoca Gallery category, as the category form\'s Imgur import does (images stay on '
			. 'Imgur and show from there). WARNING, Phoca Gallery\'s own behaviour: the import first removes every image in the '
			. 'category, uploaded ones included, so it refuses while the category has uploaded images unless replace_local_images '
			. 'is true. Without confirm: true it only reports what would be removed. Needs an Imgur API client id.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'category_id'          => ['type' => 'integer'],
				'album'                => ['type' => 'string', 'description' => 'Imgur album id (from imgur.com/a/<id>). Default: the one saved on the category.'],
				'client_id'            => ['type' => 'string', 'description' => 'Imgur API client id. Default: the one saved on the category. Saved on the category, never shown back.'],
				'replace_local_images' => ['type' => 'boolean', 'description' => 'Allow the import even though it removes the category\'s uploaded images.'],
				'confirm'              => ['type' => 'boolean'],
			],
			'required'   => ['category_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => true]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor, 'core.create', 'core.edit', 'core.delete');

		$db   = $this->db;
		$id   = $this->requirePositiveInt($arguments, 'category_id');
		$cat  = $this->pgCategoryRow($id);

		if (!$cat) {
			throw new \InvalidArgumentException('No Phoca Gallery category with id ' . $id . '.');
		}

		$album  = trim((string) ($arguments['album'] ?? $cat['imguralbum']));
		$client = trim((string) ($arguments['client_id'] ?? $cat['imgurclient']));

		if ($album === '' || !preg_match('/^[A-Za-z0-9]{3,20}$/', $album)) {
			throw new \InvalidArgumentException('album is required: the Imgur album id (letters and digits, from imgur.com/a/<id>).');
		}

		if ($client === '') {
			throw new \InvalidArgumentException('client_id is required: an Imgur API client id (api.imgur.com/oauth2/addclient), or save one on the category first.');
		}

		$existing = $db->setQuery(
			'SELECT id, title, filename, extid FROM ' . $db->quoteName('#__phocagallery') . ' WHERE catid = ' . $id . ' ORDER BY ordering'
		)->loadAssocList() ?: [];
		$local = array_values(array_filter($existing, fn (array $r): bool => !$this->pgIsExternal($r)));

		$report = [
			'category'           => ['id' => $id, 'title' => (string) $cat['title']],
			'album'              => $album,
			'will_remove'        => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'title' => (string) $r['title']], $existing),
			'uploaded_images_among_them' => \count($local),
		];

		if ($local && empty($arguments['replace_local_images'])) {
			return ToolResult::json($report + [
				'ok'    => false,
				'error' => 'This category has ' . \count($local) . ' uploaded image(s). Phoca Gallery\'s Imgur import removes every image in the category first. Import into an empty category, or send replace_local_images: true.',
			], true);
		}

		if (empty($arguments['confirm'])) {
			return ToolResult::json($report + ['dry_run' => true, 'note' => 'Call again with confirm: true to import.']);
		}

		// Save the album and client id on the category, as the form does.
		$db->setQuery(
			'UPDATE ' . $db->quoteName('#__phocagallery_categories') . ' SET imguralbum = ' . $db->quote($album) . ', imgurclient = ' . $db->quote($client) . ' WHERE id = ' . $id
		)->execute();

		$message = '';
		$ok      = (bool) $this->pgRun($actor, function () use ($id, $album, $client, $cat, &$message): bool {
			$model = $this->pgModel('PhocaGalleryC');

			return (bool) $model->loadExtImagesI($id, ['imgurclient' => $client, 'imguralbum' => $album, 'language' => (string) $cat['language']], $message);
		});

		// Imgur's titles and descriptions are someone else's text, and Phoca Gallery
		// stores them raw and prints the description unescaped: keep plain text only.
		// Image addresses must be Imgur's; an image with any other address stays unpublished.
		$unpublished = [];

		foreach ($db->setQuery(
			'SELECT id, title, description, extl, extm, exts, exto FROM ' . $db->quoteName('#__phocagallery') . ' WHERE catid = ' . $id
		)->loadAssocList() ?: [] as $row) {
			$clean = static fn (string $s): string => trim(htmlspecialchars_decode(strip_tags($s), ENT_QUOTES));
			$fields = [
				'title'       => str_replace(['"', '<', '>'], '', $clean((string) $row['title'])),
				'description' => htmlspecialchars($clean((string) $row['description']), ENT_QUOTES, 'UTF-8'),
				'exto'        => preg_match('#^https://(i\.)?imgur\.com/[^\s"\'<>]*$#', (string) $row['exto']) ? (string) $row['exto'] : '',
			];
			$badUrl = false;

			foreach (['extl', 'extm', 'exts'] as $col) {
				if ((string) $row[$col] !== '' && !preg_match('#^https://i\.imgur\.com/[^\s"\'<>]*$#', (string) $row[$col])) {
					$fields[$col] = '';
					$badUrl       = true;
				}
			}

			if ($fields['title'] === '') {
				$fields['title'] = 'Imgur image ' . (int) $row['id'];
			}

			$query = $db->getQuery(true)->update($db->quoteName('#__phocagallery'))->where('id = ' . (int) $row['id']);

			foreach ($fields as $col => $value) {
				$query->set($db->quoteName($col) . ' = ' . $db->quote($value));
			}

			if ($badUrl) {
				$query->set('published = 0');
				$unpublished[] = (int) $row['id'];
			}

			$db->setQuery($query)->execute();
		}

		$after = $db->setQuery(
			'SELECT id, title, exts, extl FROM ' . $db->quoteName('#__phocagallery') . ' WHERE catid = ' . $id . ' ORDER BY ordering'
		)->loadAssocList() ?: [];

		return ToolResult::json([
			'ok'       => $ok,
			'message'  => trim(strip_tags(str_replace('<br />', ' ', (string) $message))),
			'removed'  => $report['will_remove'],
			'imported' => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'small' => (string) $r['exts'], 'large' => (string) $r['extl']], $after),
			'unpublished_not_imgur_addresses' => $unpublished ?: null,
			'note'     => $existing ? 'Phoca Gallery does not remove the tags, comments, ratings or thumbnails of the images it replaced.' : null,
		], !$ok);
	}
}
