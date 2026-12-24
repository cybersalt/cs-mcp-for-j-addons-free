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
use Joomla\CMS\User\User;

final class ImportRedirectsTool extends Fix404ToolBase
{
	protected const NEEDS = ['core.create', 'core.edit'];
	protected const HINT  = 'overwrite';

	private const MAX_ROWS = 500;
	private const COLUMNS  = ['id', 'ordering', 'state', 'source_url', 'target_url', 'regex', 'match_type', 'source_match_http_code', 'action_type', 'action_code', 'notes', 'hits'];

	public function getName(): string { return 'import_fix404_redirects'; }

	public function getDescription(): string
	{
		return 'Add redirects to Fix 404 Error Links from CSV text, such as an export of the extension or a list of old and new addresses. The first line names the columns; only source_url is required, and target_url for redirects to an address. A redirect with the same source is changed; empty cells keep what is stored. Without confirm it only shows what would happen; with confirm: true every row is saved, or none when one has an error. live_pages names the rows that take the home page or a page in a menu, open_targets the rows that could be used to send visitors to other sites. A row that says what is stored already is left alone. Publishing or unpublishing through the state column needs the Edit State permission; without it, new rows without a state come in as unpublished. Up to 500 rows.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema([
			'csv'     => ['type' => 'string', 'description' => 'Columns: ' . implode(', ', self::COLUMNS) . '. id and source_match_http_code are ignored; for redirect_to_menu_item, target_url is the menu item id; state is 1 or 0. A new row without ordering gets the next number, so it runs last.'],
			'confirm' => ['type' => 'boolean', 'description' => 'true to save. First call without it and check the answer.'],
		], ['csv']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$text      = $this->fxText($arguments, 'csv', 500000) ?? throw $this->fxBad('csv is required.');
		$confirmed = $this->fxConfirmed($arguments);
		$all       = $this->fxRules();
		$isPro     = $this->fxIsPro();
		$plan      = [];
		$errors    = [];
		$warnings  = [];
		$same      = 0;
		$temp      = 0;
		$before    = $all;
		$next      = $this->fxNextOrder($all);
		$open      = [];
		$off       = 0;
		$lineOf    = [];
		$lines     = $this->lines($text);
		foreach ($lines as $line => $cells) {
			try {
				if ($this->unchanged($cells, $all)) {
					$same++;
					continue;
				}
				$old = $this->existing($cells, $all);
				$row = $this->row($cells, $old, $isPro);
				$off += (int) ($this->fxStateAllowed($row, $old, trim($cells['state'] ?? '') !== '') !== null);
				if ($old === null && trim($cells['ordering'] ?? '') === '') {
					$row['ordering'] = min(2147483647, $next++);
				}
				if ($old !== null && $this->plain($row) == $this->plain($old)) {
					$same++;
					continue;
				}
				if ($old === null || $row['source_url'] !== $old['source_url'] || $row['match_type'] !== $old['match_type'] || (int) $row['regex'] !== (int) $old['regex']) {
					$twin = $this->fxTwin($row, $all);
					if ($twin !== null) {
						throw $this->fxBad($twin < 0 ? 'The same redirect is in the file twice.' : 'Redirect ' . $twin . ' already has this source, match type and regex setting.');
					}
				}
				$review = $this->fxReview($row, $all);
				if ($review['loop'] !== null) {
					throw $this->fxBad('This redirect would send visitors ' . $review['loop'] . '.');
				}
				if ($review['open']) {
					$open[] = ['line' => $line, 'source' => $row['source_url']];
				}
				foreach ($review['warnings'] as $warning) {
					$warnings[] = 'Line ' . $line . ': ' . $warning;
				}
				// New rows get a negative number for now, so later rows are checked against them.
				$key       = $old !== null ? (int) $old['id'] : --$temp;
				$all[$key] = $this->fxPrepared(['id' => $key] + $row);
				$plan[]    = ['line' => $line, 'row' => $row, 'old' => $old, 'new' => $old === null];

				$lineOf[$key] = $line;
				if ($old === null) {
					$this->fxNames[$key] = 'Line ' . $line;
				}
			} catch (McpException $e) {
				$errors[] = 'Line ' . $line . ': ' . str_replace('Nothing was changed. ', '', $e->getMessage());
			}
		}
		$new    = count(array_filter($plan, static fn ($p) => $p['new']));
		$counts = ['rows' => count($lines), 'to_add' => $new, 'to_change' => count($plan) - $new, 'already_so' => $same, 'with_errors' => count($errors)];
		if ($errors !== [] && $confirmed) {
			throw $this->fxBad(count($errors) . ' of ' . count($lines) . ' rows cannot be saved. ' . implode(' ', array_slice($errors, 0, 10)) . (count($errors) > 10 ? ' And ' . (count($errors) - 10) . ' more.' : ''));
		}
		$impact = $this->fxImpact($before, $this->fxSorted($all), array_merge(...array_map(static fn ($p) => $p['new'] ? [$p['row']] : [$p['old'], $p['row']], $plan)));
		$live   = [];
		foreach ($impact['live'] as $id => $pages) {
			$live[] = (isset($lineOf[$id]) ? ['line' => $lineOf[$id], 'source' => $all[$id]['source_url']] : ['redirect' => $id]) + ['takes' => $pages];
		}
		$also = array_merge($this->fxMoved($impact), $impact['options']);
		if ($impact['loop'] !== null) {
			$also[] = 'With these rows redirects send visitors ' . $impact['loop'] . '.';
		}
		if ($off > 0) {
			$also[] = $off . ' new ' . ($off === 1 ? 'redirect is' : 'redirects are') . ' unpublished, because the account this AI app acts for lacks the "core.edit.state" permission on com_fix404errorlinks.';
		}
		$extra = ($live !== [] ? ['live_pages' => $live, 'live_pages_note' => 'These pages open now. Afterwards visitors no longer reach them.'] : [])
			+ ($open !== [] ? ['open_targets' => $open, 'open_targets_note' => self::OPEN] : [])
			+ $this->fxFirst('errors', $errors) + $this->fxFirst('warnings', array_merge($also, $warnings));
		if (!$confirmed) {
			return $this->fxAnswer(['saved' => false] + $counts + ['first_rows' => array_map(fn ($p) => ['line' => $p['line'], 'does' => $p['new'] ? 'add' : 'change redirect ' . $p['row']['id'],
				'source' => $p['row']['source_url'], 'action' => $p['row']['action_type'], 'target' => $p['row']['target_url'], 'http_code' => (int) $p['row']['action_code']], array_slice($plan, 0, 20))]
				+ $extra + ['note' => $errors !== [] ? 'Nothing is saved. Correct the rows with errors first.' : 'Nothing is saved yet. Send the same csv with confirm: true to save.']);
		}
		$ids = $this->fxAtomic(fn (): array => array_map(fn ($p) => $this->fxStore($p['row'], $p['old']), $plan));
		$this->fxCleanCache();

		return $this->fxAnswer(['ok' => true, 'saved' => true, 'added' => $new, 'changed' => count($plan) - $new, 'already_so' => $same, 'ids' => $ids] + $extra);
	}

	/** @return array<int, array<string, string>> line number => cells by column name */
	private function lines(string $text): array
	{
		$text  = (string) preg_replace('/^\x{FEFF}/u', '', $text);
		$first = strtok($text, "\r\n") ?: '';
		$mark  = !str_contains($first, ',') && str_contains($first, ';') ? ';' : ',';
		$h     = fopen('php://temp', 'r+');
		fwrite($h, $text);
		rewind($h);
		$head = array_map(static fn ($c) => strtolower(trim((string) $c)), fgetcsv($h, null, $mark, '"', '') ?: []);
		if (!in_array('source_url', $head, true)) {
			throw $this->fxBad('The first line must name the columns, with at least source_url.');
		}
		if (array_diff($head, self::COLUMNS) !== [] || count(array_unique($head)) !== count($head)) {
			throw $this->fxBad('The first line has an unknown or double column. Known: ' . implode(', ', self::COLUMNS) . '.');
		}
		$out  = [];
		$line = 1;
		while (($cells = fgetcsv($h, null, $mark, '"', '')) !== false) {
			$line++;
			if ($cells === [null] || implode('', array_map('strval', $cells)) === '') {
				continue;
			}
			if (count($cells) !== count($head)) {
				throw $this->fxBad('Line ' . $line . ' has ' . count($cells) . ' cells; the first line has ' . count($head) . '.');
			}
			// fxCsv() puts a ' in front of cells a spreadsheet could take for a formula.
			$out[$line] = array_combine($head, array_map(static fn ($c) => (string) preg_replace("/^'(?='*[=+\\-@\\t\\r])/", '', (string) $c), $cells));
			if (count($out) > self::MAX_ROWS) {
				throw $this->fxBad('This has more than ' . self::MAX_ROWS . ' rows. Import it in parts.');
			}
		}
		fclose($h);

		return $out !== [] ? $out : throw $this->fxBad('There are no rows below the first line.');
	}

	/** Does a row say what is stored already? Then nothing is checked: the site's own export can always come back. */
	private function unchanged(array $cells, array $stored): bool
	{
		$text  = static fn ($value): string => str_replace("\r\n", "\n", trim((string) $value));
		$cells = array_filter(array_map($text, array_diff_key($cells, ['id' => 0, 'hits' => 0, 'source_match_http_code' => 0])), static fn ($c) => $c !== '');
		foreach ($stored as $rule) {
			if ((int) $rule['id'] > 0 && $text($rule['source_url']) === ($cells['source_url'] ?? null) && array_diff_assoc($cells, array_map($text, array_intersect_key($rule, $cells))) === []) {
				return true;
			}
		}

		return false;
	}

	/** The stored redirect a row is about: the one with the same source. */
	private function existing(array $cells, array $all): ?array
	{
		$source = $this->fxEncoded(trim(html_entity_decode($cells['source_url'], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
		$found  = array_filter($all, static fn ($r) => (int) $r['id'] > 0 && $r['_source'] === $source);
		if (count($found) > 1) {
			$found = array_filter($found, static fn ($r) => ($cells['match_type'] ?? '') === $r['match_type'] && ($cells['regex'] ?? '') === (string) (int) $r['regex']);
			if (count($found) !== 1) {
				throw $this->fxBad('More than one redirect has this source. Change it with update_fix404_redirect.');
			}
		}

		return $found === [] ? null : reset($found);
	}

	private function row(array $cells, ?array $old, bool $isPro): array
	{
		$filled = array_filter($cells, static fn ($c) => trim($c) !== '');
		$action = trim($filled['action_type'] ?? (string) ($old['action_type'] ?? 'redirect_to_url'));
		$args   = ['source' => $cells['source_url'], 'action' => $action];
		foreach (['match_type' => 'match_type', 'notes' => 'notes'] as $column => $key) {
			if (isset($filled[$column])) {
				$args[$key] = $column === 'notes' ? $filled[$column] : trim($filled[$column]);
			}
		}
		foreach (['regex' => ['1' => true, '0' => false], 'state' => ['1' => 'published', '0' => 'unpublished']] as $column => $words) {
			if (isset($filled[$column])) {
				$args[$column] = $words[trim($filled[$column])] ?? throw $this->fxBad($column . ' must be 1 or 0.');
			}
		}
		if ($action === 'redirect_to_menu_item' && isset($filled['target_url'])) {
			$args['target_menu_item'] = trim($filled['target_url']);
		} elseif ($action === 'redirect_to_url' && (isset($filled['target_url']) || $old === null || $old['action_type'] !== $action)) {
			if (!isset($cells['target_url'])) {
				throw $this->fxBad('target_url is missing.');
			}
			$args['target'] = $cells['target_url'];
		}
		if ($action !== 'do_nothing' && isset($filled['action_code'])) {
			$args['http_code'] = trim($filled['action_code']);
		}
		// What is stored already needs no permission of the edition.
		if ($old !== null) {
			foreach (['match_type' => 'match_type', 'action' => 'action_type', 'http_code' => 'action_code'] as $key => $column) {
				if (isset($args[$key]) && $args[$key] === (string) $old[$column] && ($key !== 'http_code' || $action === $old['action_type'])) {
					unset($args[$key]);
				}
			}
		}
		$row = $this->fxRow($args, $old, $isPro);
		if (isset($filled['ordering'])) {
			$row['ordering'] = $this->fxInt(['ordering' => trim($filled['ordering'])], 'ordering', -2147483648, 2147483647);
		}
		if ($old === null && isset($filled['hits'])) {
			$row['hits'] = $this->fxInt(['hits' => trim($filled['hits'])], 'hits', 0, 2147483647);
		}

		return $row;
	}

	private function plain(array $row): array
	{
		return array_map('strval', array_intersect_key($row, array_flip(['ordering', 'state', 'source_url', 'target_url', 'regex', 'match_type', 'action_type', 'action_code', 'notes'])));
	}
}
