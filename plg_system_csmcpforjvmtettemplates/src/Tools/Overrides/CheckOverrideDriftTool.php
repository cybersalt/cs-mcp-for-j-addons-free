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
 * The flagship. Compare every override a template ships against the core file
 * it shadows, and say which ones have rotted.
 *
 * The failure this catches is silent by construction. VirtueMart adds a
 * feature by editing its own view template; the frozen copy in
 * templates/<element>/html/com_virtuemart/ shadows it; the shop simply never
 * gains the feature. No error, no log, no clue. Multiply by roughly 69 VMT
 * templates carrying about 15 overrides each and it is on the order of a
 * thousand frozen copies of VirtueMart core files across the fleet, all
 * quietly diverging.
 *
 * Returns a diff SUMMARY, never file contents. diff_vmtet_override is where
 * you go once this points at something.
 */
final class CheckOverrideDriftTool extends AbstractTool
{
	use VmtetBootTrait;
	use OverrideMapTrait;

	public function getName(): string { return 'check_vmtet_override_drift'; }

	public function getDescription(): string
	{
		return 'Compare every layout override a VMT/ET template ships under templates/<element>/html/ '
			. 'against the core file it shadows on this same site, and report which ones have gone stale, '
			. 'diverged, or been orphaned. THIS IS THE TOOL THIS ADD-ON EXISTS FOR. '
			. 'An override is a frozen copy of a core view file. VirtueMart keeps editing its originals; '
			. 'the copy does not change. When VirtueMart adds a feature by editing a tmpl the template '
			. 'overrides, the shop never gets that feature — no error, no log entry, the functionality is '
			. 'just missing. When VirtueMart renames a helper an override calls, the product page white-'
			. 'screens; the fleet-wide PHP 8 user/edit_address.php fix was exactly that. '
			. 'Verdicts per file: orphan (the core file is gone — highest severity, the template shadows a '
			. 'view upstream has removed), possibly_stale (differs from core AND the core file is newer), '
			. 'diverged (differs, core not newer — the normal healthy state for a branded override), '
			. 'identical (byte-identical, so the override changes nothing and should be deleted before it '
			. 'freezes the view at this version), unmappable (no core parent can be derived, e.g. '
			. 'html/modules.php or a plugin override). '
			. 'possibly_stale is deliberately hedged: mtime is a weak signal because a deploy or Joomla '
			. 'update rewrites timestamps wholesale. Weigh core_only_lines more heavily — it counts '
			. 'substantive lines present in the core file and absent from the override, which is what "the '
			. 'shop is missing a feature" actually looks like. '
			. 'Returns a summary per file, never file contents. Use diff_vmtet_override on anything this '
			. 'flags. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['element'],
			'properties' => [
				'element' => [
					'type'        => 'string',
					'description' => 'Template folder name under templates/, e.g. "qstore".',
				],
				'group' => [
					'type'        => 'string',
					'description' => 'Restrict to one override group, e.g. "com_virtuemart".',
				],
				'verdict' => [
					'type'        => 'string',
					'enum'        => ['orphan', 'possibly_stale', 'diverged', 'identical', 'unmappable', 'attention'],
					'description' => 'Return only files with this verdict. "attention" is shorthand for '
						. 'orphan + possibly_stale + identical — everything worth a human look.',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->vmtetRequire($actor, 'core.admin');

		$element = $this->vmtetAssertElement($this->requireString($arguments, 'element'));

		if (($refusal = $this->vmtetRequireVendorTemplate($element)) !== null) {
			return $refusal;
		}

		$base    = (string) realpath($this->vmtetTemplatePath($element));
		$htmlDir = $base . \DIRECTORY_SEPARATOR . 'html';

		if (!is_dir($htmlDir)) {
			return ToolResult::json([
				'ok'       => true,
				'element'  => $element,
				'count'    => 0,
				'findings' => [],
				'totals'   => $this->emptyTotals(),
				'note'     => 'This template ships no html/ folder, so it overrides nothing and cannot '
					. 'drift. Normal for a plain, non-shop ET template.',
			]);
		}

		$isVm  = $this->vmtetIsVirtueMartIntegrated($element);
		$vmBase = $this->vmtetVirtueMartBase();

		if ($isVm && $vmBase === null) {
			// Still worth running — every VirtueMart override will come back an
			// orphan, which is the correct and useful answer — but the caller
			// needs to know why before reading a wall of orphans.
			$vmMissing = 'This template ships a html/com_virtuemart/ override tree but VirtueMart is NOT '
				. 'installed on this site. Every VirtueMart override below is therefore reported as an '
				. 'orphan because its parent genuinely is not there. That is a fact about the site, not '
				. 'about the template — install VirtueMart before treating these as template faults.';
		} else {
			$vmMissing = null;
		}

		$wantedGroup   = trim((string) ($arguments['group'] ?? ''));
		$wantedVerdict = trim((string) ($arguments['verdict'] ?? ''));

		$paths     = $this->vmtetCollectOverrides($htmlDir, $base);
		$truncated = \count($paths) > self::OVERRIDE_ENTRY_CAP;
		$paths     = \array_slice($paths, 0, self::OVERRIDE_ENTRY_CAP);

		$findings = [];
		$totals   = $this->emptyTotals();

		foreach ($paths as $relative) {
			$group = $this->groupOf($relative);

			if ($wantedGroup !== '' && $group !== $wantedGroup) {
				continue;
			}

			$absolute = $base . \DIRECTORY_SEPARATOR . str_replace('/', \DIRECTORY_SEPARATOR, $relative);
			$map      = $this->vmtetMapOverrideToCore($relative);
			$verdict  = $this->vmtetClassifyOverride($absolute, $map);

			$totals[$verdict['verdict']] = ($totals[$verdict['verdict']] ?? 0) + 1;

			if (!$this->matchesFilter($verdict['verdict'], $wantedVerdict)) {
				continue;
			}

			$findings[] = [
				'path'      => $relative,
				'site_path' => 'templates/' . $element . '/' . $relative,
				'group'     => $group,
				'mapping_confidence' => $map['confidence'],
				'size_bytes' => (int) @filesize($absolute),
			] + $verdict;
		}

		// Worst first: an orphan is actionable today, a diverged file usually
		// is not.
		$rank = ['orphan' => 0, 'possibly_stale' => 1, 'identical' => 2, 'diverged' => 3, 'unmappable' => 4];

		usort($findings, static function (array $a, array $b) use ($rank): int {
			$byRank = ($rank[$a['verdict']] ?? 9) <=> ($rank[$b['verdict']] ?? 9);

			if ($byRank !== 0) {
				return $byRank;
			}

			return ($b['core_only_lines'] ?? 0) <=> ($a['core_only_lines'] ?? 0);
		});

		return ToolResult::json([
			'ok'                       => true,
			'element'                  => $element,
			'is_virtuemart_integrated' => $isVm,
			'virtuemart_installed'     => $vmBase !== null,
			'virtuemart_version'       => $this->vmtetVirtueMartVersion(),
			'joomla_version'           => \defined('JVERSION') ? JVERSION : null,
			'scanned'                  => \count($paths),
			'count'                    => \count($findings),
			'truncated'                => $truncated,
			'totals'                   => $totals,
			'findings'                 => $findings,
			'verdict'                  => $this->overallVerdict($totals),
			'warning'                  => $this->warning($element, $totals, $vmMissing),
			'method'                   => 'Each override is mapped to the core file it shadows, then '
				. 'compared: sha256 for identity, mtime for a staleness hint, and a whitespace-normalised '
				. 'line set-difference for substance. core_only_lines counts non-blank lines present in '
				. 'core and absent from the override; override_only_lines the reverse. Neither is a real '
				. 'diff — run diff_vmtet_override for that.',
			'limits'                   => 'mtime is unreliable after a full deploy, rsync or Joomla update, '
				. 'so possibly_stale both over- and under-reports. Line counts are order-insensitive, so a '
				. 'pure reordering reads as no change. Nothing here knows the VirtueMart version an '
				. 'override was frozen against — there is no upstream history on the site to compare with, '
				. 'only the currently installed files.',
		] + $this->vmtetCoreGapNotice());
	}

	/** @return array<string,int> */
	private function emptyTotals(): array
	{
		return [
			'orphan'         => 0,
			'possibly_stale' => 0,
			'diverged'       => 0,
			'identical'      => 0,
			'unmappable'     => 0,
		];
	}

	private function matchesFilter(string $verdict, string $wanted): bool
	{
		if ($wanted === '') {
			return true;
		}

		if ($wanted === 'attention') {
			return \in_array($verdict, ['orphan', 'possibly_stale', 'identical'], true);
		}

		return $verdict === $wanted;
	}

	/** @param array<string,int> $totals */
	private function overallVerdict(array $totals): string
	{
		if ($totals['orphan'] > 0) {
			return 'action_required';
		}

		if ($totals['possibly_stale'] > 0) {
			return 'review';
		}

		if ($totals['identical'] > 0) {
			return 'tidy_up';
		}

		return 'ok';
	}

	/** @param array<string,int> $totals */
	private function warning(string $element, array $totals, ?string $vmMissing): ?string
	{
		$parts = [];

		if ($vmMissing !== null) {
			$parts[] = $vmMissing;
		}

		if ($totals['orphan'] > 0) {
			$parts[] = $totals['orphan'] . ' override(s) shadow a core file that is not on this site. If '
				. 'the component is installed, the view has been removed or renamed upstream and the '
				. 'template is pinned to a structure that no longer exists — that override is at best dead '
				. 'weight and at worst hiding a page that should now render from a different file.';
		}

		if ($totals['possibly_stale'] > 0) {
			$parts[] = $totals['possibly_stale'] . ' override(s) differ from a core file that is NEWER '
				. 'than they are. Check core_only_lines on each: a high count means upstream has code this '
				. 'override does not, which is how a shop silently loses a feature after a VirtueMart '
				. 'update. Run diff_vmtet_override to see what is actually missing.';
		}

		if ($totals['identical'] > 0) {
			$parts[] = $totals['identical'] . ' override(s) are byte-identical to core and change nothing. '
				. 'They should be deleted: leaving them freezes those views at the current version, so the '
				. 'next core update silently stops reaching the site.';
		}

		return $parts === [] ? null : implode(' ', $parts);
	}

	private function groupOf(string $relative): string
	{
		$parts = explode('/', $relative);

		return \count($parts) >= 3 ? $parts[1] : '(root)';
	}
}
