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

final class ImportSnippetsTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'import_code_snippets'; }

	public function getDescription(): string
	{
		return 'Imports code snippets from an export: the "data" text of export_code_snippets, or the content of a .tcs file. They come in as new snippets, always unpublished. Everything is checked first, with the same rules as in create_code_snippet; one snippet that cannot be stored stops the import. At most 50 snippets and 4000000 characters at a time: split a larger file. '
			. 'Category, access level, menu item and snippet numbers in it are those of the other site: send category_id, access or language to set them for all, and check the display conditions before publishing. Tags are not part of an export.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([
			'data'        => ['type' => 'string', 'description' => 'The export text (JSON): a list of 1 to 50 snippets, at most 4000000 characters.'],
			'category_id' => ['type' => 'integer', 'description' => 'Put them all in this category of Code Snippets.'],
			'access'      => ['type' => 'integer', 'description' => 'Give them all this access level.'],
			'language'    => ['type' => 'string', 'description' => 'Give them all this content language, or *.'],
			'confirm'     => $this->csAskSchema(),
		], ['data']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequire($actor, 'core.create');
		$items = json_decode($this->csString($arguments['data'], 'data', 4000000), true, 64);
		if (!is_array($items) || $items === [] || !array_is_list($items)) {
			$this->csBad('data is not an export of Code Snippets: a JSON list with 1 to 50 snippets.');
		}
		if (count($items) > 50) {
			$this->csBad('data holds ' . count($items) . ' snippets; the limit is 50 at a time. Split the list.');
		}
		$all   = $this->csAll();
		$rows  = $notes = [];
		foreach ($items as $i => $item) {
			$row = $this->csImportRow($item, 'Snippet ' . ($i + 1) . ' of the export', $arguments, [...$all, ...$rows], $notes);
			if ($row['catid'] === 0) {
				$this->csBad('Code Snippets has no category yet. Make one with create_category of MCP4J, extension com_tassoscodesnippets, and send its id as category_id.');
			}
			$this->csRequire($actor, 'core.create', $row);
			$rows[] = $row;
		}
		$this->csAskFirst($arguments, $rows);

		return $this->csStoreAll($rows, $actor, 'imported', [], $notes);
	}

	/** Shown in MCP4J's call log; the code never is. */
	public function getSettingsArguments(): array { return ['category_id', 'access', 'language']; }
}
