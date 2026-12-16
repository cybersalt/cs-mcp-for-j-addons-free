<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Styles;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/**
 * The style edit form (phocagalleryef), saved by its model, which writes
 * "source" into the CSS file on every save. So the current CSS is always sent
 * unless new CSS is given; a new style is always a custom one, its file named
 * from the title, as in Phoca Gallery.
 */
final class SetStyleTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use StyleSupportTrait;

	private const MAX_CSS = 1048576;

	public function getName(): string { return 'set_phocagallery_style'; }

	public function getDescription(): string
	{
		return 'Create a custom Phoca Gallery style (no id: a new CSS file in media/com_phocagallery/css/custom, named from the '
			. 'title) or change one: its CSS source, title, published, and the menu items it is limited to ([] = every gallery page). '
			. 'Changing a "main" style\'s CSS works but Phoca Gallery updates replace those files; put your changes in a custom style.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'         => ['type' => 'integer', 'description' => 'Leave out to create a custom style.'],
				'title'      => ['type' => 'string'],
				'source'     => ['type' => 'string', 'description' => 'The whole CSS file.'],
				'published'  => ['type' => 'boolean'],
				'menu_items' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Menu item ids; [] = load on every gallery page.'],
				'language'   => ['type' => 'string'],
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

		$row = $id ? $this->pgStyleRow($id) : null;

		if ($id && !$row) {
			throw new \InvalidArgumentException('No Phoca Gallery style with id ' . $id . '.');
		}

		$data = $row ?? ['id' => 0, 'title' => '', 'alias' => '', 'filename' => '', 'type' => 2, 'published' => 1, 'menulink' => '', 'language' => '*'];

		if (\array_key_exists('title', $arguments)) {
			$data['title'] = trim(strip_tags((string) $arguments['title']));
		}

		if (trim((string) $data['title']) === '') {
			throw new \InvalidArgumentException('title is required.');
		}

		if (\array_key_exists('published', $arguments)) {
			$data['published'] = (int) (bool) $arguments['published'];
		}

		if (\array_key_exists('menu_items', $arguments)) {
			$items = array_values(array_unique(array_filter(array_map('intval', (array) $arguments['menu_items']), static fn (int $i): bool => $i > 0)));

			if ($items) {
				$found = array_map('intval', $this->db->setQuery('SELECT id FROM ' . $this->db->quoteName('#__menu') . ' WHERE client_id = 0 AND id IN (' . implode(',', $items) . ')')->loadColumn() ?: []);

				if ($missing = array_values(array_diff($items, $found))) {
					throw new \InvalidArgumentException('No site menu item with id ' . implode(', ', $missing) . '.');
				}
			}

			$data['menulink'] = implode(',', $items);
		}

		if (\array_key_exists('language', $arguments)) {
			$data['language'] = $this->pgLanguage((string) $arguments['language']);
		}

		// The model writes "source" on every save: never let it blank the file.
		if (\array_key_exists('source', $arguments)) {
			$source = (string) $arguments['source'];

			if (\strlen($source) > self::MAX_CSS) {
				throw new \InvalidArgumentException('source is larger than 1 MB.');
			}

			if (preg_match('/<\?(php|=)?/i', $source)) {
				throw new \InvalidArgumentException('source contains PHP tags; a CSS file must not.');
			}

			$data['source'] = $source;
		} else {
			$file           = $row ? JPATH_ROOT . '/' . $this->pgStylePath($row) : '';
			$data['source'] = $row && is_file($file) ? (string) file_get_contents($file) : '';
		}

		$newId = (int) $this->pgRun($actor, function () use ($data): int {
			$model = $this->pgModel('PhocaGalleryEf');

			if (!$model->save($data)) {
				throw new \RuntimeException('Phoca Gallery did not save the style: ' . $this->pgModelError($model, 'unknown error') . '.');
			}

			return (int) $model->getState($model->getName() . '.id');
		});

		$saved = $this->pgStyleRow($newId ?: $id);

		return ToolResult::json([
			'ok'      => (bool) $saved,
			'created' => !$id,
			'style'   => $saved ? $this->pgFormatStyle($saved) : null,
			'note'    => $saved && (int) $saved['type'] === 1 && \array_key_exists('source', $arguments) ? 'This is a main style: the next Phoca Gallery update will replace this file.' : null,
		], !$saved);
	}
}
