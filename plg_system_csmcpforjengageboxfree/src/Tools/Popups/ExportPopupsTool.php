<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class ExportPopupsTool extends EngageboxToolBase
{
	public function getName(): string { return 'export_engagebox_popups'; }

	public function getDescription(): string
	{
		return 'Exports EngageBox popups in EngageBox\'s own format, the content of the .ebox file its Export button makes: the "data" text can be saved as a file or sent to import_engagebox_popups on another site. A popup with PHP code in it can be exported by a Super User only.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Popup ids, at most 25 at a time.'],
		], ['ids']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.edit.state');
		$this->ebRequire($actor, 'core.edit');
		$ids  = $this->ebIds($arguments['ids'], 'ids', 25);
		$rows = $this->ebRequireRows($ids);
		$db   = $this->db;
		$out  = [];
		foreach ($rows as $row) {
			if (!$this->ebActorIsSuper() && ($php = $this->ebPhpParts($row)) !== []) {
				throw new McpException(-32002, 'Nothing was exported. ' . $this->ebName($row) . ' holds PHP code (' . implode(', ', $php) . '), which only a Super User can export.');
			}
		}
		$out = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName('#__rstbox'))->whereIn($db->quoteName('id'), $ids)->order($db->quoteName('id')))->loadAssocList();

		return ToolResult::json([
			'popups'    => array_map(static fn ($r) => ['id' => (int) $r['id'], 'name' => $r['name']], $out),
			'file_name' => count($out) === 1 ? 'EngageBox Item (' . (trim((string) preg_replace('#[^a-z0-9-]+#', '_', strtolower($out[0]['name'])), '_-') ?: 'popup') . ').ebox' : 'EngageBox Items.ebox',
			'note'      => 'Images, modules, menu items and other popups these popups use are not part of the export.',
			'data'      => (string) json_encode($out),
		]);
	}
}
