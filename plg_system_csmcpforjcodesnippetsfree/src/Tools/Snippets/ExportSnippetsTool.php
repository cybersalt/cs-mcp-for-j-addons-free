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

final class ExportSnippetsTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'export_code_snippets'; }

	public function getDescription(): string
	{
		return 'Exports code snippets in Code Snippets\' own format, the content of the .tcs file its Export button makes, with the code: "data" can be saved as a file or sent to import_code_snippets on another site. Needs the right to edit each snippet, and a Super User for PHP snippets. The answer can hold keys and tracking ids.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema([
			'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Snippet ids, at most 25 at a time.'],
		], ['ids']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequire($actor, 'core.edit');
		$rows = $this->csRequireRows($this->csIds($arguments['ids'], 'ids', 25));
		foreach ($rows as $row) {
			$this->csRequire($actor, 'core.edit', $row);
			if (!$this->csActorIsSuper() && $this->csHasPhp($row)) {
				$this->csDeny('Nothing was exported. ' . $this->csName($row) . ' holds PHP code, which only a Super User can export.');
			}
		}

		return ToolResult::json([
			'snippets'  => array_values(array_map(static fn ($r) => ['id' => $r['id'], 'title' => (string) $r['title']], $rows)),
			'file_name' => (count($rows) === 1 ? (trim((string) preg_replace('#[^\pL\pN ._-]+#u', '_', (string) reset($rows)['title'])) ?: 'snippet') : 'snippets-' . date('Y-m-d')) . '.tcs',
			'note'      => 'Joomla tags, the order and the permissions of a snippet are not part of the export. Category, access level, menu item and snippet numbers in it are those of this site.',
			'data'      => (string) json_encode(array_map(fn ($r) => $this->csExportRow($r), array_values($rows)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
		]);
	}
}
