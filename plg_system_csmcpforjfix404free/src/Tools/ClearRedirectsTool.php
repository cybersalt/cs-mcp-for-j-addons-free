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

final class ClearRedirectsTool extends Fix404ToolBase
{
	protected const NEEDS = ['core.delete'];
	protected const HINT  = 'delete';

	public function getName(): string { return 'clear_fix404_redirects'; }

	public function getDescription(): string
	{
		return 'Delete ALL redirects of Fix 404 Error Links, published and unpublished, for good. Needs confirm: true. Take a copy with export_fix404_redirects first. The 404 log and Joomla\'s own redirects stay.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema(['confirm' => ['type' => 'boolean', 'description' => 'true to delete every redirect.']]);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$count  = $this->fxCount('#__fix404errorlinks_redirects');
		$before = $this->fxRules();
		$then   = $this->fxAsk($this->fxImpact($before, [], $before));
		if (!$this->fxConfirmed($arguments)) {
			throw $this->fxBad('This deletes all ' . $count . ' redirects (' . $this->fxCount('#__fix404errorlinks_redirects', $this->db->quoteName('state') . ' = 1')
				. ' published) for good; visitors of the old addresses get a 404 page again. export_fix404_redirects makes a copy first. ' . ($then !== [] ? implode(' ', $then) . ' ' : '') . 'Send confirm: true to do it.');
		}
		$this->db->setQuery($this->fxQuery()->delete($this->db->quoteName('#__fix404errorlinks_redirects')))->execute();
		$deleted = $this->db->getAffectedRows();
		$this->fxCleanCache();

		return $this->fxAnswer(['ok' => true, 'deleted' => $deleted, 'redirects_left' => $this->fxCount('#__fix404errorlinks_redirects')] + $this->fxFirst('warnings', $then));
	}
}
