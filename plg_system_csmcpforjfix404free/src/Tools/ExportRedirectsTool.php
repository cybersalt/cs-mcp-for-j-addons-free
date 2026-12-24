<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class ExportRedirectsTool extends Fix404ToolBase
{
	private const COLUMNS = ['id', 'ordering', 'state', 'source_url', 'target_url', 'regex', 'match_type', 'source_match_http_code', 'action_type', 'action_code', 'notes', 'hits'];

	public function getName(): string { return 'export_fix404_redirects'; }

	public function getDescription(): string
	{
		return 'The redirects of Fix 404 Error Links as CSV text, with the same columns as the extension\'s own export, for a backup or to move them to another site with import_fix404_redirects. Up to 1000 per call; go on with offset.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema([
			'state'  => ['type' => 'string', 'enum' => ['published', 'unpublished'], 'description' => 'Leave out for both.'],
			'limit'  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'description' => 'Default 500.'],
			'offset' => ['type' => 'integer', 'minimum' => 0],
		]);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$db              = $this->db;
		[$limit, $start] = $this->fxPage($arguments, 500, 1000);
		$state           = $this->fxChoice($arguments, 'state', ['published', 'unpublished']);
		$where           = $db->quoteName('state') . ' IN (' . ($state === null ? '0,1' : ($state === 'published' ? '1' : '0')) . ')';
		$rows            = $db->setQuery($this->fxQuery()->select($db->quoteName(self::COLUMNS))->from($db->quoteName('#__fix404errorlinks_redirects'))->where($where)->order($db->quoteName('id')), $start, $limit)->loadAssocList();
		$total           = $this->fxCount('#__fix404errorlinks_redirects', $where);
		$guarded         = 0;
		$csv             = $this->fxCsv(array_merge([self::COLUMNS], array_map('array_values', $rows)), $guarded);

		return ToolResult::json(['total' => $total, 'offset' => $start, 'rows' => count($rows)]
			+ ($start + count($rows) < $total ? ['next_offset' => $start + count($rows)] : [])
			+ ['csv' => $csv]
			+ ($guarded > 0 ? ['note' => $guarded . ' cells that a spreadsheet could take for a formula start with an extra \'. import_fix404_redirects takes it off again; the extension\'s own import does not.'] : []));
	}
}
