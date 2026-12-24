<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class ImportPopupsTool extends EngageboxToolBase
{
	public function getName(): string { return 'import_engagebox_popups'; }

	public function getDescription(): string
	{
		return 'Imports EngageBox popups from an export: the "data" text of export_engagebox_popups, or the content of an .ebox file. They come in as new popups, unpublished unless you say otherwise. '
			. 'Everything in the file is checked first; one popup that cannot be stored stops the import. Needs an account whose text filters allow raw HTML, and a Super User when a popup runs PHP. Menu item, module and popup ids in it are those of the other site.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'data'    => ['type' => 'string', 'description' => 'The export text (JSON).'],
			'publish' => ['type' => 'string', 'enum' => ['no', 'yes', 'keep'], 'description' => 'no (default): all unpublished; yes: all published; keep: as in the export. yes and keep need the Edit State permission.'],
			'confirm' => $this->ebAskSchema(),
		], ['data']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.create');
		$publish = $this->ebEnum($arguments['publish'] ?? 'no', 'publish', ['no', 'yes', 'keep']);
		if ($publish !== 'no') {
			$this->ebRequire($actor, 'core.edit.state');
		}
		$items = json_decode($this->ebString($arguments['data'], 'data', 4000000), true, 64);
		if (!is_array($items) || $items === [] || !array_is_list($items) || count($items) > 50) {
			$this->ebBad('data is not an EngageBox export: a JSON list with 1 to 50 popups.');
		}
		$rows = [];
		foreach ($items as $i => $item) {
			$rows[] = $this->ebImportRow($item, 'Popup ' . ($i + 1) . ' of the export', $publish);
		}
		$this->ebAskFirst($arguments, $rows);
		$out = [];
		foreach ($rows as $row) {
			try {
				$row = $this->ebStore($row);
			} catch (\Throwable $e) {
				if ($out === []) {
					throw $e;
				}

				return ToolResult::error('Only the first ' . count($out) . ' of ' . count($rows) . ' popups were imported (ids ' . implode(', ', array_column($out, 'id')) . '); the next one failed: ' . $this->exceptionTextForClient($e, $actor));
			}
			$out[] = $this->ebSummary($row, 0) + $this->ebAdvice($row);
		}

		return ToolResult::json(['ok' => true, 'imported' => count($out), 'popups' => $out]);
	}
}
