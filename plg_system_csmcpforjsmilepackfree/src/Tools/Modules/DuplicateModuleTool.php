<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Modules;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\SmilepackToolBase;
use Joomla\CMS\User\User;

final class DuplicateModuleTool extends SmilepackToolBase
{
	public function getName(): string { return 'duplicate_smilepack_module'; }

	public function getDescription(): string
	{
		return 'Copies a Smile Pack module with all its settings, pictures, panels or markers. The copy is always unpublished, on the same pages, and a gallery\'s copy gets its own picture files.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'id' => ['type' => 'integer', 'description' => 'The module.'],
			'title' => ['type' => 'string', 'description' => 'Title of the copy. Without one Joomla adds a number to the title.'],
		], ['id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row = $this->spModule($arguments['id']);
		$this->spRequire($actor, 'com_modules', 'core.create');
		$title = isset($arguments['title']) ? $this->spTitle($arguments['title']) : '';
		if ($title !== '' && !$actor->authorise('core.edit', 'com_modules')) {
			$this->spRefuse('core.edit', 'com_modules');
		}
		if ($row['module'] === 'mod_spgallery') {
			$this->spNeedsPlugin('it copies the picture files of a gallery');
		}
		$app   = \Joomla\CMS\Factory::getApplication();
		$input = $app->getInput();
		$task  = $input->get('task', null, 'raw');
		$model = $app->bootComponent('com_modules')->getMVCFactory()->createModel('Module', 'Administrator', ['ignore_request' => true]);
		if (method_exists($model, 'setCurrentUser')) {
			$model->setCurrentUser($actor);
		}
		$ids = [$row['id']];
		\Joomla\CMS\Plugin\PluginHelper::importPlugin('extension');
		try {
			// Smile Pack's plugin copies the files only when the task says that this is a copy.
			$input->set('task', 'duplicate');
			[$ok, $new] = $this->spWatchNew($row['module'], static fn () => $model->duplicate($ids));
		} finally {
			$input->set('task', $task);
		}
		if (!$ok || $new === 0) {
			$this->spUndoNew($new);
			throw new McpException(-32603, 'Joomla did not copy the module, and nothing of a copy was kept. A plugin on this site may have stopped it.');
		}
		$copy = $this->spModule($new);
		if ($title !== '') {
			try {
				$copy['title'] = $title;
				$copy          = $this->spStore($copy);
			} catch (McpException) {
				$this->spUndoNew($new);
				throw new McpException(-32603, 'Joomla copied the module but did not save the title of the copy, so the copy was taken away again. A plugin on this site may have stopped it.');
			}
		}
		$type   = $this->spTypeOf($copy);
		$shared = 0;
		if ($type === 'gallery') {
			$theirs = array_merge([], ...array_map([$this, 'spPictureFiles'], $this->spRawItems($type, $row['params'])));
			$shared = count(array_intersect($theirs, array_merge([], ...array_map([$this, 'spPictureFiles'], $this->spRawItems($type, $copy['params'])))));
		}

		return ToolResult::json(array_filter([
			'ok'    => true,
			'id'    => $copy['id'],
			'title' => $copy['title'],
			'type'  => $type,
			'state' => self::$spStates[(int) $copy['published']],
			'pages' => $this->spPages($copy['id']),
			'copied_from' => $row['id'],
			self::$spItemWords[$type][1] ?? 'holds' => isset(self::$spItemWords[$type]) ? count($this->spRawItems($type, $copy['params'])) : null,
		], static fn ($v) => $v !== null) + $this->spAdvice($copy, $shared > 0 ? [$this->spCount($shared, 'picture file') . ' could not be copied, so both modules use the same ' . ($shared === 1 ? 'one.' : 'ones.')] : []));
	}
}
