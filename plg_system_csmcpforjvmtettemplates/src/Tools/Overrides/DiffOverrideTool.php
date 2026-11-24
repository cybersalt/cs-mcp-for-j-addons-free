<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Overrides;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\VmtetBootTrait;
use Joomla\CMS\User\User;

/**
 * Unified diff of one override against the core file it shadows.
 *
 * The question check_vmtet_override_drift raises but cannot answer: is this
 * delta deliberate branding, or is it rotted code that has fallen behind
 * upstream? That needs the actual lines, so this is the one tool that returns
 * file content — bounded, as a diff, and only for a single file at a time.
 *
 * PHP ships no diff function and xdiff is effectively never installed on
 * shared hosting, so the algorithm is here: trim the common prefix and suffix,
 * then run a longest-common-subsequence over what is left. The LCS matrix is
 * O(n*m), so the middle region is capped; past the cap the tool returns the
 * summary and says plainly that it did not diff, rather than exhausting memory
 * on a request that was going to be unreadable anyway.
 */
final class DiffOverrideTool extends AbstractTool
{
	use VmtetBootTrait;
	use OverrideMapTrait;

	/**
	 * Largest middle region either side may have before the LCS is skipped.
	 * 800x800 is 640,000 cells, which PHP holds comfortably; the next power up
	 * would not be, and a diff that size is unreadable regardless.
	 */
	private const LCS_CAP = 800;

	private const DEFAULT_MAX_LINES = 400;
	private const HARD_MAX_LINES    = 4000;

	public function getName(): string { return 'diff_vmtet_override'; }

	public function getDescription(): string
	{
		return 'Return a unified diff of one VMT/ET template override against the core file it shadows on '
			. 'this site, so you can tell deliberate branding from rotted code. '
			. 'This is the follow-up to check_vmtet_override_drift: that tool tells you WHICH overrides '
			. 'look wrong and returns summaries only; this one shows the actual lines for a single file. '
			. 'Lines prefixed "-" are in the core file and missing from the override — those are what a '
			. 'shop loses silently when VirtueMart adds a feature to a view the template overrides. Lines '
			. 'prefixed "+" are in the override and not in core, which is usually the template\'s own '
			. 'branding and markup. '
			. 'Output is capped by max_lines (default ' . self::DEFAULT_MAX_LINES . ', maximum '
			. self::HARD_MAX_LINES . ') and truncated is set when the cap bites. On a file pair too large '
			. 'to diff economically the tool returns the line summary and says so rather than guessing. '
			. 'Set ignore_whitespace:true to suppress hunks that differ only in indentation, which is '
			. 'common after a reformat and is never the reason a shop is broken. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['element', 'path'],
			'properties' => [
				'element' => [
					'type'        => 'string',
					'description' => 'Template folder name under templates/, e.g. "qstore".',
				],
				'path' => [
					'type'        => 'string',
					'description' => 'Override path relative to the template root, e.g. '
						. '"html/com_virtuemart/user/edit_address.php". From list_vmtet_overrides.',
				],
				'context' => [
					'type'        => 'integer',
					'minimum'     => 0,
					'maximum'     => 20,
					'description' => 'Unchanged lines of context around each hunk. Default 3.',
				],
				'max_lines' => [
					'type'        => 'integer',
					'minimum'     => 20,
					'maximum'     => self::HARD_MAX_LINES,
					'description' => 'Maximum diff lines to return. Default ' . self::DEFAULT_MAX_LINES . '.',
				],
				'ignore_whitespace' => [
					'type'        => 'boolean',
					'description' => 'Compare lines with runs of whitespace collapsed. Default false.',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	/** "diff_" is not a verb core knows, so say plainly that this only reads. */
	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->vmtetRequire($actor, 'core.admin');

		$element = $this->vmtetAssertElement($this->requireString($arguments, 'element'));

		if (($refusal = $this->vmtetRequireVendorTemplate($element)) !== null) {
			return $refusal;
		}

		$relative = ltrim(str_replace('\\', '/', $this->requireString($arguments, 'path')), '/');
		$absolute = $this->vmtetResolvePath($element, $relative);

		if (!is_file($absolute)) {
			return ToolResult::error(
				'templates/' . $element . '/' . $relative . ' is not a file. Run list_vmtet_overrides for '
				. 'the paths this template actually ships.'
			);
		}

		$map = $this->vmtetMapOverrideToCore($relative);

		if (!$map['mappable']) {
			return ToolResult::json([
				'ok'      => false,
				'error'   => 'No core counterpart can be derived for ' . $relative . ', so there is nothing '
					. 'to diff it against.',
				'reason'  => $map['basis'],
				'element' => $element,
				'path'    => $relative,
			], true);
		}

		$coreAbsolute = (string) $map['core_absolute'];

		if (!is_file($coreAbsolute)) {
			return ToolResult::json([
				'ok'        => false,
				'error'     => 'ORPHAN: this override shadows ' . $map['core_path'] . ', and no such file '
					. 'exists on this site. There is nothing to diff against.',
				'element'   => $element,
				'path'      => $relative,
				'core_path' => $map['core_path'],
				'severity'  => 'high',
				'meaning'   => 'Either the component that owned this view is not installed, or it has been '
					. 'upgraded past the view and the override is now shadowing a structure that upstream '
					. 'has abandoned.',
			], true);
		}

		$overrideLines = $this->vmtetReadLines($absolute);
		$coreLines     = $this->vmtetReadLines($coreAbsolute);

		$ignoreWhitespace = (bool) ($arguments['ignore_whitespace'] ?? false);
		$context          = max(0, min(20, (int) ($arguments['context'] ?? 3)));
		$maxLines         = max(20, min(self::HARD_MAX_LINES, (int) ($arguments['max_lines'] ?? self::DEFAULT_MAX_LINES)));

		$summary = $this->vmtetLineSummary($absolute, $coreAbsolute);

		$common = [
			'ok'        => true,
			'element'   => $element,
			'path'      => $relative,
			'site_path' => 'templates/' . $element . '/' . $relative,
			'core_path' => $map['core_path'],
			'mapping_confidence' => $map['confidence'],
			'mapping_basis'      => $map['basis'],
			'override_sha256' => (string) @hash_file('sha256', $absolute),
			'core_sha256'     => (string) @hash_file('sha256', $coreAbsolute),
			'override_modified' => date('c', (int) @filemtime($absolute)),
			'core_modified'     => date('c', (int) @filemtime($coreAbsolute)),
		] + $summary;

		if ($common['override_sha256'] === $common['core_sha256']) {
			return ToolResult::json($common + [
				'identical' => true,
				'diff'      => '',
				'note'      => 'The override is byte-identical to core, so the diff is empty. It changes '
					. 'nothing and should be deleted — leaving it freezes this view at the current version, '
					. 'so the next core update silently stops reaching the site.',
			]);
		}

		$diff = $this->diff($coreLines, $overrideLines, $context, $ignoreWhitespace);

		if ($diff === null) {
			return ToolResult::json($common + [
				'identical' => false,
				'diff'      => null,
				'diffed'    => false,
				'reason'    => 'The differing region is larger than ' . self::LCS_CAP . ' lines on one or '
					. 'both sides. Computing a line-level diff at that size needs a matrix this tool will '
					. 'not allocate, and the result would be unreadable anyway. The line summary above is '
					. 'still accurate: core_only_lines is the count of substantive lines present upstream '
					. 'and absent here. Read both files with read_vmtet_template_file if you need the '
					. 'detail.',
			]);
		}

		$lines     = explode("\n", $diff);
		$truncated = \count($lines) > $maxLines;

		if ($truncated) {
			$lines = \array_slice($lines, 0, $maxLines);
		}

		return ToolResult::json($common + [
			'identical'  => false,
			'diffed'     => true,
			'diff_lines' => \count($lines),
			'truncated'  => $truncated,
			'diff'       => implode("\n", $lines),
			'legend'     => '"-" lines exist in the core file and are MISSING from this override — that is '
				. 'the feature the site is silently not getting. "+" lines exist only in the override and '
				. 'are usually the template\'s own branding. " " lines are context.',
			'ignore_whitespace' => $ignoreWhitespace,
		] + $this->vmtetCoreGapNotice());
	}

	/**
	 * Unified diff of core (a) against the override (b).
	 *
	 * @param array<int,string> $a
	 * @param array<int,string> $b
	 * @return string|null null when the differing region exceeds the LCS cap
	 */
	private function diff(array $a, array $b, int $context, bool $ignoreWhitespace): ?string
	{
		$key = $ignoreWhitespace
			? fn (string $line): string => $this->vmtetNormaliseLine($line)
			: static fn (string $line): string => $line;

		$aKeys = array_map($key, $a);
		$bKeys = array_map($key, $b);

		// Trim the identical head and tail. Overrides are branded copies of
		// core, so these are usually large and this is what keeps the LCS
		// region small enough to be affordable.
		$head = 0;
		$maxHead = min(\count($aKeys), \count($bKeys));

		while ($head < $maxHead && $aKeys[$head] === $bKeys[$head]) {
			$head++;
		}

		$tail = 0;
		$maxTail = min(\count($aKeys), \count($bKeys)) - $head;

		while ($tail < $maxTail && $aKeys[\count($aKeys) - 1 - $tail] === $bKeys[\count($bKeys) - 1 - $tail]) {
			$tail++;
		}

		$aMiddle = \array_slice($aKeys, $head, \count($aKeys) - $head - $tail);
		$bMiddle = \array_slice($bKeys, $head, \count($bKeys) - $head - $tail);

		if (\count($aMiddle) > self::LCS_CAP || \count($bMiddle) > self::LCS_CAP) {
			return null;
		}

		$operations = $this->lcsOperations($aMiddle, $bMiddle);

		// Re-expand into full-file operations so line numbers are real.
		$all = [];

		for ($i = 0; $i < $head; $i++) {
			$all[] = ['op' => ' ', 'a' => $i, 'b' => $i];
		}

		foreach ($operations as $operation) {
			$all[] = [
				'op' => $operation['op'],
				'a'  => $operation['a'] === null ? null : $operation['a'] + $head,
				'b'  => $operation['b'] === null ? null : $operation['b'] + $head,
			];
		}

		for ($i = 0; $i < $tail; $i++) {
			$all[] = [
				'op' => ' ',
				'a'  => \count($aKeys) - $tail + $i,
				'b'  => \count($bKeys) - $tail + $i,
			];
		}

		return $this->render($all, $a, $b, $context);
	}

	/**
	 * Classic LCS over two line-key arrays, emitting one operation per line.
	 *
	 * @param array<int,string> $a
	 * @param array<int,string> $b
	 * @return array<int,array{op:string, a:?int, b:?int}>
	 */
	private function lcsOperations(array $a, array $b): array
	{
		$n = \count($a);
		$m = \count($b);

		if ($n === 0 && $m === 0) {
			return [];
		}

		// Length matrix. Only reachable because the caller capped n and m.
		$lengths = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));

		for ($i = $n - 1; $i >= 0; $i--) {
			for ($j = $m - 1; $j >= 0; $j--) {
				$lengths[$i][$j] = $a[$i] === $b[$j]
					? $lengths[$i + 1][$j + 1] + 1
					: max($lengths[$i + 1][$j], $lengths[$i][$j + 1]);
			}
		}

		$operations = [];
		$i = 0;
		$j = 0;

		while ($i < $n && $j < $m) {
			if ($a[$i] === $b[$j]) {
				$operations[] = ['op' => ' ', 'a' => $i, 'b' => $j];
				$i++;
				$j++;
			} elseif ($lengths[$i + 1][$j] >= $lengths[$i][$j + 1]) {
				$operations[] = ['op' => '-', 'a' => $i, 'b' => null];
				$i++;
			} else {
				$operations[] = ['op' => '+', 'a' => null, 'b' => $j];
				$j++;
			}
		}

		while ($i < $n) {
			$operations[] = ['op' => '-', 'a' => $i, 'b' => null];
			$i++;
		}

		while ($j < $m) {
			$operations[] = ['op' => '+', 'a' => null, 'b' => $j];
			$j++;
		}

		return $operations;
	}

	/**
	 * Render operations as unified-diff hunks.
	 *
	 * @param array<int,array{op:string, a:?int, b:?int}> $operations
	 * @param array<int,string>                           $a
	 * @param array<int,string>                           $b
	 */
	private function render(array $operations, array $a, array $b, int $context): string
	{
		$changed = [];

		foreach ($operations as $index => $operation) {
			if ($operation['op'] !== ' ') {
				$changed[$index] = true;
			}
		}

		if ($changed === []) {
			return '';
		}

		// Group changed operations into hunks, merging any that are within
		// 2*context of each other so the context does not overlap.
		$indices = array_keys($changed);
		$hunks   = [];
		$start   = $indices[0];
		$end     = $indices[0];

		foreach (\array_slice($indices, 1) as $index) {
			if ($index - $end <= 2 * $context + 1) {
				$end = $index;
				continue;
			}

			$hunks[] = [$start, $end];
			$start   = $index;
			$end     = $index;
		}

		$hunks[] = [$start, $end];

		$out   = [];
		$total = \count($operations);

		foreach ($hunks as [$from, $to]) {
			$from = max(0, $from - $context);
			$to   = min($total - 1, $to + $context);

			$aStart = null;
			$bStart = null;
			$aCount = 0;
			$bCount = 0;
			$body   = [];

			for ($i = $from; $i <= $to; $i++) {
				$operation = $operations[$i];

				if ($operation['a'] !== null) {
					$aStart ??= $operation['a'];
					$aCount++;
				}

				if ($operation['b'] !== null) {
					$bStart ??= $operation['b'];
					$bCount++;
				}

				$line = $operation['op'] === '+'
					? $b[$operation['b']] ?? ''
					: $a[$operation['a']] ?? '';

				$body[] = $operation['op'] . $line;
			}

			$out[] = sprintf(
				'@@ -%d,%d +%d,%d @@',
				($aStart ?? 0) + 1,
				$aCount,
				($bStart ?? 0) + 1,
				$bCount
			);

			foreach ($body as $line) {
				$out[] = $line;
			}
		}

		return implode("\n", $out);
	}
}
