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

final class GetRedirectTool extends Fix404ToolBase
{
	public function getName(): string { return 'get_fix404_redirect'; }

	public function getDescription(): string
	{
		return 'One redirect of Fix 404 Error Links with all its settings, and warnings about loops, live pages it takes, and other problems.';
	}

	public function getInputSchema(): array { return $this->fxSchema(['id' => ['type' => 'integer']], ['id']); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$id     = $this->fxInt($arguments, 'id', 1, 4294967295) ?? throw $this->fxBad('id is required.');
		$row    = $this->fxRuleRows([$id])[$id];
		$rules  = $this->fxRules();
		$review = $this->fxReview($row, $rules);
		$takes  = $this->fxTaken([], $rules)[$id] ?? null;
		if ($review['open']) {
			$review['warnings'][] = self::OPEN;
		}
		if ($review['loop'] !== null) {
			$review['warnings'][] = 'This redirect sends visitors ' . $review['loop'] . '.';
		}
		if ($takes !== null) {
			$review['warnings'][] = 'This redirect takes pages that are live now: ' . $takes . '.';
		}

		return $this->fxAnswer(['redirect' => $this->fxRuleView($row)] + ($review['warnings'] !== [] ? ['warnings' => $review['warnings']] : []));
	}
}
