<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Tags;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** The tag edit form (phocagallerytag), saved by its AdminModel. */
final class SetTagTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'set_phocagallery_tag'; }

	public function getDescription(): string
	{
		return 'Create a Phoca Gallery tag (no id) or change one: title, alias, what the tag links to (a gallery category, or an '
			. 'outside http(s) URL), description, published, language. Give images tags with update_phocagallery_image.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'               => ['type' => 'integer', 'description' => 'Leave out to create.'],
				'title'            => ['type' => 'string'],
				'alias'            => ['type' => 'string'],
				'link_category_id' => ['type' => 'integer', 'description' => 'Gallery category the tag links to; 0 = none.'],
				'link_url'         => ['type' => 'string', 'description' => 'Outside http(s) URL the tag links to; "" = none.'],
				'description'      => ['type' => 'string'],
				'published'        => ['type' => 'boolean'],
				'language'         => ['type' => 'string'],
			],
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

		$id = (int) ($arguments['id'] ?? 0);
		$this->pgRequire($actor, $id ? 'core.edit' : 'core.create', ...(\array_key_exists('published', $arguments) ? ['core.edit.state'] : []));

		$db       = $this->db;
		$existing = $id ? $db->setQuery('SELECT * FROM ' . $db->quoteName('#__phocagallery_tags') . ' WHERE id = ' . $id)->loadAssoc() : null;

		if ($id && !$existing) {
			throw new \InvalidArgumentException('No Phoca Gallery tag with id ' . $id . '.');
		}

		$data = $existing ?? ['id' => 0, 'title' => '', 'alias' => '', 'link_cat' => 0, 'link_ext' => '', 'description' => '', 'published' => 1, 'language' => '*'];

		foreach (['title' => 'title', 'alias' => 'alias', 'description' => 'description'] as $arg => $col) {
			if (\array_key_exists($arg, $arguments)) {
				$data[$col] = $col === 'title' ? $this->pgPlain((string) $arguments[$arg]) : trim((string) $arguments[$arg]);
			}
		}

		if (trim((string) $data['title']) === '' || mb_strlen((string) $data['title']) > 255) {
			throw new \InvalidArgumentException('title is required (max 255 characters).');
		}

		if (\array_key_exists('link_category_id', $arguments)) {
			$cat = (int) $arguments['link_category_id'];

			if ($cat > 0 && !$this->pgCategoryRow($cat)) {
				throw new \InvalidArgumentException('No Phoca Gallery category with id ' . $cat . '.');
			}

			$data['link_cat'] = $cat;
		}

		if (\array_key_exists('link_url', $arguments)) {
			$url = trim((string) $arguments['link_url']);

			if ($url !== '' && (!preg_match('#^https?://[^\s"\'<>]+$#i', $url) || !filter_var($url, FILTER_VALIDATE_URL))) {
				throw new \InvalidArgumentException('link_url must be an http(s) URL.');
			}

			$data['link_ext'] = $url;
		}

		if (\array_key_exists('published', $arguments)) {
			$data['published'] = (int) (bool) $arguments['published'];
		}

		if (\array_key_exists('language', $arguments)) {
			$data['language'] = $this->pgLanguage((string) $arguments['language']);
		}

		$newId = (int) $this->pgRun($actor, function () use ($data): int {
			$model = $this->pgModel('PhocaGalleryTag');
			$data  = $this->pgFilterText($data, ['description']);

			if (!$model->save($data)) {
				throw new \RuntimeException('Phoca Gallery did not save the tag: ' . $this->pgModelError($model, 'unknown error') . '.');
			}

			return (int) $model->getState($model->getName() . '.id');
		});

		$saved = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__phocagallery_tags') . ' WHERE id = ' . ($newId ?: $id))->loadAssoc();

		return ToolResult::json(['ok' => (bool) $saved, 'created' => !$id, 'tag' => $saved], !$saved);
	}
}
