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

final class SetRedirectStateTool extends Fix404ToolBase
{
	protected const NEEDS = ['core.edit.state'];
	protected const HINT  = 'overwrite';

	public function getName(): string { return 'set_fix404_redirect_state'; }

	public function getDescription(): string
	{
		return 'Publish (switch on) or unpublish (switch off) one or more redirects of Fix 404 Error Links. Publishing refuses redirects found to go round in circles or to make more than 20 in a row. Asks for confirm when the home page or a page in a menu would be taken, also when switching one off opens the way for another redirect. All of them change, or none.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 200],
			'state'   => ['type' => 'string', 'enum' => ['published', 'unpublished']],
			'confirm' => ['type' => 'boolean', 'description' => 'true to do it although the home page or a page in a menu is taken after it, or visitors could be sent to other sites.'],
		], ['ids', 'state']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$ids       = $this->fxIds($arguments, 'ids', 200);
		$state     = $this->fxChoice($arguments, 'state', ['published', 'unpublished']) ?? throw $this->fxBad('state is required.');
		$confirmed = $this->fxConfirmed($arguments);
		$rows      = $this->fxRuleRows($ids);
		$new       = $state === 'published' ? 1 : 0;
		$changed   = array_filter($rows, static fn ($r) => (int) $r['state'] !== $new);
		$warnings  = [];
		$ask       = [];
		$before    = $this->fxRules();
		$after     = $before;
		foreach ($changed as $id => $row) {
			$after[$id]['state'] = $new;
		}
		foreach ($new === 1 ? $changed : [] as $id => $row) {
			$this->fxRequirePattern($row);
			$review = $this->fxReview(['state' => 1] + $row, $after);
			if ($review['loop'] !== null) {
				throw $this->fxBad('Redirect ' . $id . ' would send visitors ' . $review['loop'] . '.');
			}
			if ($review['open']) {
				$ask[] = 'Redirect ' . $id . ': ' . self::OPEN;
			}
			foreach ($review['warnings'] as $warning) {
				$warnings[] = 'Redirect ' . $id . ': ' . $warning;
			}
		}
		$impact = $this->fxImpact($before, $after, $changed);
		if ($impact['loop'] !== null) {
			$text = 'After this change redirects would send visitors ' . $impact['loop'] . '.';
			if ($new === 1) {
				throw $this->fxBad($text);
			}
			$ask[] = $text;
		}
		$ask = array_merge($this->fxAsk($impact), $ask);
		if ($ask !== [] && !$confirmed) {
			throw $this->fxBad(implode(' ', $ask) . ' Send confirm: true to do it anyway.');
		}
		if ($changed !== []) {
			$this->fxAtomic(function () use ($changed, $new): void {
				$db    = $this->db;
				$where = $db->quoteName('id') . ' IN (' . implode(',', array_keys($changed)) . ')';
				$db->setQuery($this->fxQuery()->update($db->quoteName('#__fix404errorlinks_redirects'))->set($db->quoteName('state') . ' = ' . $new)->where($where))->execute();
				if ($this->fxCount('#__fix404errorlinks_redirects', $where . ' AND ' . $db->quoteName('state') . ' = ' . $new) !== count($changed)) {
					throw new \RuntimeException('the database did not keep the state as sent. Nothing was changed.');
				}
			});
		}
		$this->fxCleanCache();

		return $this->fxAnswer(['ok' => true, 'state' => $state, 'changed' => array_keys($changed), 'already_so' => array_values(array_diff($ids, array_keys($changed)))]
			+ $this->fxFirst('warnings', array_merge($ask, $warnings)));
	}
}
