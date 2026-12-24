<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;

final class ImportCoreRedirectsTool extends Fix404ToolBase
{
	protected const NEEDS = ['core.create', 'core.edit'];
	protected const HINT  = 'overwrite';

	public function getName(): string { return 'import_fix404_core_redirects'; }

	public function getDescription(): string
	{
		return 'Copy the redirects of Joomla\'s own Redirects component into Fix 404 Error Links. Joomla\'s list stays as it is. Without confirm it only shows what would happen. Entries without a new address, and ones Fix 404 Error Links cannot use, are skipped with the reason. live_pages names the entries that take the home page or a page in a menu. Without the Edit State permission new ones come in as unpublished. Up to 500 per call; go on with offset.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema([
			'which'            => ['type' => 'string', 'enum' => ['published', 'all'], 'description' => 'Default published. With all, the others come in as unpublished.'],
			'replace_existing' => ['type' => 'boolean', 'description' => 'true: a redirect that is there already gets the target, code and state of Joomla\'s, and becomes a redirect if it was an error page or "do nothing"; its notes stay. Default false: it is skipped.'],
			'limit'            => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'Default 500.'],
			'offset'           => ['type' => 'integer', 'minimum' => 0],
			'confirm'          => ['type' => 'boolean', 'description' => 'true to save. First call without it and check the answer.'],
		]);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$db = $this->db;
		if ($this->fxExtension('component', 'com_redirect') === null) {
			throw new McpException(-32001, 'Joomla\'s Redirects component is not installed on this site.');
		}
		$this->fxRequire('core.manage', 'com_redirect');
		[$limit, $start] = $this->fxPage($arguments, 500, 500);
		$which           = $this->fxChoice($arguments, 'which', ['published', 'all']) ?? 'published';
		$replace         = $this->fxBool($arguments, 'replace_existing') ?? false;
		$confirmed       = $this->fxConfirmed($arguments);
		$where           = $which === 'published' ? $db->quoteName('published') . ' = 1' : '';
		$query           = $this->fxQuery()->select($db->quoteName(['id', 'old_url', 'new_url', 'published', 'header']))->from($db->quoteName('#__redirect_links'))->order($db->quoteName('id'));
		if ($where !== '') {
			$query->where($where);
		}
		$links    = $db->setQuery($query, $start, $limit)->loadAssocList();
		$total    = $this->fxCount('#__redirect_links', $where);
		$all      = $this->fxRules();
		$notes    = 'Imported from com_redirect on ' . Factory::getDate()->toSql();
		$plan     = [];
		$skipped  = [];
		$warnings = [];
		$temp     = 0;
		$before   = $all;
		$next     = $this->fxNextOrder($all);
		$sourceOf = [];
		$off      = 0;
		foreach ($links as $link) {
			try {
				if (trim((string) $link['new_url']) === '') {
					throw $this->fxBad('has no new address.');
				}
				if (preg_match('#^\s*[/\\\\]{2}#', (string) $link['new_url'])) {
					throw $this->fxBad('has a new address that starts with //, which means another site. Add https: to it, or take one slash away.');
				}
				$source = rawurldecode($this->inside((string) $link['old_url']));
				$args   = ['source' => $source, 'action' => 'redirect_to_url', 'target' => $this->inside((string) $link['new_url']), 'http_code' => (int) $link['header'] ?: 301,
					'state' => (int) $link['published'] === 1 ? 'published' : 'unpublished', 'notes' => $notes];
				$same   = $this->fxEncoded($source);
				$twins  = array_filter($all, static fn ($r) => $r['_source'] === $same && $r['match_type'] === 'full_url' && (int) $r['regex'] === 0);
				$old    = $twins === [] ? null : reset($twins);
				if ($old !== null && ($old['id'] < 0 || !$replace)) {
					throw $this->fxBad($old['id'] < 0 ? 'is in Joomla\'s list twice.' : 'is there already as redirect ' . $old['id'] . '.');
				}
				if ($old !== null) {
					unset($args['notes']);
				}
				$row  = $this->fxRow($args, $old, true);
				$off += (int) ($this->fxStateAllowed($row, $old, $old !== null) !== null);
				if ($old === null) {
					$row['ordering'] = min(2147483647, $next++);
				}
				$review = $this->fxReview($row, $all);
				if ($review['loop'] !== null) {
					throw $this->fxBad('would send visitors ' . $review['loop'] . '.');
				}
				foreach ($review['warnings'] as $warning) {
					$warnings[] = $this->fxShow($source) . ': ' . $warning;
				}
				$key       = $old !== null ? (int) $old['id'] : --$temp;
				$all[$key] = $this->fxPrepared(['id' => $key] + $row);
				$plan[]    = ['row' => $row, 'old' => $old];

				$sourceOf[$key] = $row['source_url'];
				if ($old === null) {
					$this->fxNames[$key] = 'The entry ' . $this->fxShow((string) $row['source_url']);
				}
			} catch (McpException $e) {
				$skipped[] = ['id' => (int) $link['id'], 'old_url' => (string) $link['old_url'], 'reason' => str_replace('Nothing was changed. ', '', $e->getMessage())];
			}
		}
		$new    = count(array_filter($plan, static fn ($p) => $p['old'] === null));
		$answer = ['in_joomla' => $total, 'looked_at' => count($links)] + ($start + count($links) < $total ? ['next_offset' => $start + count($links)] : []);
		$impact = $this->fxImpact($before, $this->fxSorted($all), array_merge(...array_map(static fn ($p) => $p['old'] === null ? [$p['row']] : [$p['old'], $p['row']], $plan)));
		$live   = [];
		foreach ($impact['live'] as $id => $pages) {
			$live[] = (isset($sourceOf[$id]) ? ['source' => $sourceOf[$id]] : ['redirect' => $id]) + ['takes' => $pages];
		}
		$also = array_merge($this->fxMoved($impact), $impact['options']);
		if ($impact['loop'] !== null) {
			$also[] = 'With these entries redirects send visitors ' . $impact['loop'] . '.';
		}
		if ($off > 0) {
			$also[] = $off . ' new ' . ($off === 1 ? 'redirect is' : 'redirects are') . ' unpublished, because the account this AI app acts for lacks the "core.edit.state" permission on com_fix404errorlinks.';
		}
		$extra = ($live !== [] ? ['live_pages' => $live, 'live_pages_note' => 'These pages open now. Afterwards visitors no longer reach them.'] : [])
			+ ['skipped' => count($skipped)] + ($skipped !== [] ? ['skipped_first' => array_slice($skipped, 0, 20)] : []) + $this->fxFirst('warnings', array_merge($also, $warnings));
		if (!$confirmed) {
			return $this->fxAnswer(['saved' => false] + $answer + ['to_add' => $new, 'to_change' => count($plan) - $new,
				'first_rows' => array_map(fn ($p) => ['source' => $p['row']['source_url'], 'target' => $p['row']['target_url'], 'http_code' => (int) $p['row']['action_code'], 'state' => $this->fxStateName((int) $p['row']['state']),
					'does' => $p['old'] === null ? 'add' : 'change redirect ' . $p['old']['id']] + ($p['old'] !== null && $p['old']['action_type'] !== 'redirect_to_url' ? ['action_now' => $p['old']['action_type'], 'action_then' => 'redirect_to_url'] : []), array_slice($plan, 0, 20))]
				+ $extra + ['note' => 'Nothing is saved yet.' . ($plan !== [] ? ' Send confirm: true to save.' : '')]);
		}
		$ids = $this->fxAtomic(fn (): array => array_map(fn ($p) => $this->fxStore($p['row'], $p['old']), $plan));
		$this->fxCleanCache();

		return $this->fxAnswer(['ok' => true, 'saved' => true] + $answer + ['added' => $new, 'changed' => count($plan) - $new, 'ids' => $ids] + $extra);
	}

	/** An address of Joomla's list without this site's own address in front. */
	private function inside(string $url): string
	{
		$url = trim($url);

		return (string) preg_replace('#^/#', '', $this->fxInside($url) ?? $url);
	}
}
