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

final class GetDashboardTool extends Fix404ToolBase
{
	public function getName(): string { return 'get_fix404_dashboard'; }

	public function getDescription(): string
	{
		return 'The Fix 404 Error Links dashboard: number of logged missing pages and active redirects, the missing pages asked for most, the latest ones, and the redirects used most. Good for "which broken links should I fix first?".';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema(['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'How many per list. Default 10, like the dashboard.']]);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$db    = $this->db;
		$limit = $this->fxInt($arguments, 'limit', 1, 50) ?? 10;
		$logs  = fn (string $order): array => array_map(fn ($r) => $this->fxLogView($r), $db->setQuery(
			$this->fxQuery()->select('*')->from($db->quoteName('#__fix404errorlinks_error404logs'))->order($db->quoteName($order) . ' DESC, ' . $db->quoteName('id') . ' DESC'), 0, $limit)->loadAssocList());
		$used  = $db->setQuery($this->fxQuery()->select('*')->from($db->quoteName('#__fix404errorlinks_redirects'))->where($db->quoteName('state') . ' = 1')
			->order($db->quoteName('hits') . ' DESC, ' . $db->quoteName('id')), 0, $limit)->loadAssocList();

		return ToolResult::json([
			'logged_missing_pages' => $this->fxCount('#__fix404errorlinks_error404logs'),
			'total_hits'           => (int) $db->setQuery($this->fxQuery()->select('SUM(' . $db->quoteName('hits') . ')')->from($db->quoteName('#__fix404errorlinks_error404logs')))->loadResult(),
			'active_redirects'     => $this->fxCount('#__fix404errorlinks_redirects', $db->quoteName('state') . ' = 1'),
			'most_asked_for'       => $logs('hits'),
			'latest'               => $logs('datetime_created'),
			'most_used_redirects'  => array_map(fn ($r) => $this->fxRuleView($r), $used),
			'note'                 => $this->fxLogNote(),
		]);
	}
}
