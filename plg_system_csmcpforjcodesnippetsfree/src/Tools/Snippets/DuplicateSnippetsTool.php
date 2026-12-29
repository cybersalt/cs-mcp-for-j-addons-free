<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\CodesnippetsToolBase;
use Joomla\CMS\User\User;

final class DuplicateSnippetsTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'duplicate_code_snippets'; }

	public function getDescription(): string
	{
		return 'Copies code snippets with their code, place, conditions, access level and tags. The copies are unpublished, get a new alias, and so a shortcode of their own, and are named "Copy of …" unless you give a title. A PHP snippet can be copied by a Super User only.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([
			'ids'   => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Snippet ids, at most 25.'],
			'title' => ['type' => 'string', 'description' => 'Title of the copy, with one id only.'],
			'confirm' => $this->csAskSchema(),
		], ['ids']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequire($actor, 'core.create');
		$rows  = $this->csRequireRows($this->csIds($arguments['ids'], 'ids', 25));
		$title = isset($arguments['title']) ? $this->csTitle($arguments['title'], 'title') : null;
		if ($title !== null && count($rows) > 1) {
			$this->csBad('title goes with one id only.');
		}
		$all  = $this->csAll();
		$new  = [];
		foreach ($rows as $row) {
			$this->csRequire($actor, 'core.edit', $row);
			$this->csRequire($actor, 'core.create', $row);
			$copy = [
				'id' => 0, 'asset_id' => 0, 'state' => 0, 'checked_out' => 0, 'ordering' => 0, 'last_error' => null, 'last_error_date' => null,
				'title' => $title ?? mb_substr(\Joomla\CMS\Language\Text::sprintf('COM_TASSOSCODESNIPPETS_COPY_OF', $row['title']), 0, 255),
				'alias' => $this->csFreeAlias((string) $row['alias'], [...$all, ...$new]),
				'tags'  => $this->csTagIds($row['id']),
			] + $row;
			$new[] = $copy;
		}
		$this->csAskFirst($arguments, $new);

		return $this->csStoreAll($new, $actor, 'copied', array_keys($rows));
	}
}
