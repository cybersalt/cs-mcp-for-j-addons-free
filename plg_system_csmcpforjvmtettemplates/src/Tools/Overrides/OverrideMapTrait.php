<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Overrides;

\defined('_JEXEC') or die;

/**
 * Mapping a template override back to the core file it shadows, and comparing
 * the two.
 *
 * ---------------------------------------------------------------------------
 * WHY THIS IS THE POINT OF THE ADD-ON
 * ---------------------------------------------------------------------------
 *
 * An override under `templates/<element>/html/` is a FROZEN COPY of a core
 * view file. The original keeps evolving; the copy does not. Three things go
 * wrong, in descending order of how often they bite:
 *
 *   1. Silent staleness. VirtueMart adds a feature by editing its own tmpl —
 *      a new custom-field type, a tax display, a stock-notify hook. The
 *      template's override shadows that file, so the feature never appears.
 *      No error, no log entry. The shop is simply missing functionality and
 *      nobody knows.
 *   2. Fatal errors on API change. VirtueMart renames or drops a helper the
 *      override calls. The override now calls a method that does not exist and
 *      the product page white-screens. The PHP 8 `user/edit_address.php` fix
 *      applied across the whole VMT fleet in July 2026 was exactly this.
 *   3. Orphans. VirtueMart removes a view outright and the override is left
 *      shadowing nothing. Highest severity, because it means the template is
 *      pinned to a structure upstream has abandoned.
 *
 * Roughly 69 VMT templates carry about 15 overrides each — on the order of a
 * thousand frozen copies of VirtueMart core files. Nothing in Joomla, in
 * VirtueMart, or in cs-mcp-for-j core will tell you which of them have rotted.
 *
 * ---------------------------------------------------------------------------
 * THE CORE PATHS, AND HOW CONFIDENT WE ARE ABOUT EACH
 * ---------------------------------------------------------------------------
 *
 *   html/com_virtuemart/<view>/<file>.php
 *       -> components/com_virtuemart/views/<view>/tmpl/<file>.php     [high]
 *          VirtueMart 4.x keeps the Joomla 3 view layout on every Joomla
 *          version, which is why its overrides are addressed this way.
 *   html/com_virtuemart/sublayouts/<file>.php
 *       -> components/com_virtuemart/sublayouts/<file>.php            [medium]
 *          Sublayouts are resolved by VirtueMart's own renderer rather than by
 *          Joomla's layout stack, so the parent is the component's sublayouts
 *          folder, not a view tmpl.
 *   html/com_<x>/<view>/<file>.php
 *       -> components/com_<x>/tmpl/<view>/<file>.php                  [high]
 *          Joomla 4+ layout, with the Joomla 3 views/<view>/tmpl/ path tried
 *          as a fallback for a component that has not migrated.
 *   html/mod_<x>/<file>.php
 *       -> modules/mod_<x>/tmpl/<file>.php                            [high]
 *   html/layouts/<path>.php
 *       -> layouts/<path>.php                                         [high]
 *   html/modules.php
 *       -> no counterpart                                             [n/a]
 *          Module chrome. Joomla 3 read a single templates/<t>/html/modules.php;
 *          Joomla 4 moved chrome to layouts/chromes/<name>.php with no
 *          one-to-one parent, so there is nothing to diff it against. Reported
 *          as "unmappable" rather than guessed at.
 *
 * Anything else — plugin overrides in particular, where the group cannot be
 * inferred from the folder name alone — is reported `unmappable` with the
 * reason stated. A wrong parent would produce a confidently wrong drift
 * verdict, which is worse than admitting the gap.
 */
trait OverrideMapTrait
{
	/** Bound on the html/ walk. A tree this large is already pathological. */
	protected const OVERRIDE_ENTRY_CAP = 2000;

	/** Extensions treated as override source. Backups and stubs are skipped. */
	protected const OVERRIDE_EXTENSIONS = ['php'];

	/**
	 * Resolve the core file an override shadows.
	 *
	 * @return array{core_path:?string, core_absolute:?string, confidence:string, basis:string, mappable:bool}
	 */
	protected function vmtetMapOverrideToCore(string $relative): array
	{
		$relative = ltrim(str_replace('\\', '/', $relative), '/');
		$parts    = explode('/', $relative);

		if (($parts[0] ?? '') !== 'html') {
			return $this->vmtetUnmappable('Not under html/, so it is not a layout override at all.');
		}

		$segments = \array_slice($parts, 1);

		if ($segments === []) {
			return $this->vmtetUnmappable('Path is html/ itself.');
		}

		// html/modules.php — Joomla 3 module chrome.
		if (\count($segments) === 1) {
			if ($segments[0] === 'modules.php') {
				return $this->vmtetUnmappable(
					'html/modules.php is Joomla 3 module chrome. Joomla 4 moved chrome to '
					. 'layouts/chromes/<name>.php with no single parent file, so there is nothing to diff '
					. 'this against. On Joomla 4+ it is also largely inert: the core chromes are used '
					. 'unless a module explicitly asks for one defined here.'
				);
			}

			return $this->vmtetUnmappable('A loose file directly under html/ with no known core parent.');
		}

		$group = $segments[0];
		$rest  = \array_slice($segments, 1);
		$tail  = implode('/', $rest);

		if ($group === 'com_virtuemart') {
			return $this->vmtetMapVirtueMart($rest, $tail);
		}

		if ($group === 'layouts') {
			return $this->vmtetCandidate(
				['layouts/' . $tail],
				'high',
				'Joomla layout override; the parent is the same path under the site layouts/ folder.'
			);
		}

		if (str_starts_with($group, 'com_')) {
			return $this->vmtetCandidate(
				[
					'components/' . $group . '/tmpl/' . $tail,
					'components/' . $group . '/views/' . $tail,
				],
				'high',
				'Component view override. Joomla 4+ stores view templates at components/<com>/tmpl/<view>/; '
				. 'the Joomla 3 components/<com>/views/<view>/tmpl/ path is tried as a fallback.'
			);
		}

		if (str_starts_with($group, 'mod_')) {
			return $this->vmtetCandidate(
				[
					'modules/' . $group . '/tmpl/' . $tail,
					'administrator/modules/' . $group . '/tmpl/' . $tail,
				],
				'high',
				'Module layout override; the parent is modules/<mod>/tmpl/.'
			);
		}

		if (str_starts_with($group, 'plg_')) {
			return $this->vmtetUnmappable(
				'Plugin overrides are addressed html/plg_<group>_<element>/, but the folder name does not '
				. 'reliably split back into group and element (both can contain underscores), so the core '
				. 'path under plugins/<group>/<element>/tmpl/ cannot be derived with confidence. Guessing '
				. 'would produce a confidently wrong drift verdict.'
			);
		}

		return $this->vmtetUnmappable('Unrecognised override group "' . $group . '".');
	}

	/**
	 * @param array<int,string> $rest
	 * @return array{core_path:?string, core_absolute:?string, confidence:string, basis:string, mappable:bool}
	 */
	private function vmtetMapVirtueMart(array $rest, string $tail): array
	{
		if (($rest[0] ?? '') === 'sublayouts') {
			return $this->vmtetCandidate(
				['components/com_virtuemart/' . $tail],
				'medium',
				'VirtueMart sublayout. Sublayouts are resolved by VirtueMart\'s own renderer from '
				. 'components/com_virtuemart/sublayouts/, not through Joomla\'s view/tmpl stack. Confidence '
				. 'is medium because that resolution order is a VirtueMart implementation detail rather '
				. 'than a documented contract.'
			);
		}

		if (\count($rest) < 2) {
			return $this->vmtetUnmappable(
				'Expected html/com_virtuemart/<view>/<file>.php but got only one segment after the '
				. 'component.'
			);
		}

		$view = $rest[0];
		$file = implode('/', \array_slice($rest, 1));

		return $this->vmtetCandidate(
			['components/com_virtuemart/views/' . $view . '/tmpl/' . $file],
			'high',
			'VirtueMart 4.x keeps the Joomla 3 view layout — components/com_virtuemart/views/<view>/tmpl/ — '
			. 'on every Joomla version, which is why its overrides are addressed by view name.'
		);
	}

	/**
	 * Pick the first candidate that exists on disk; if none does, keep the
	 * first as the expected-but-absent path so an orphan can be reported
	 * against something concrete.
	 *
	 * @param array<int,string> $candidates
	 * @return array{core_path:?string, core_absolute:?string, confidence:string, basis:string, mappable:bool}
	 */
	private function vmtetCandidate(array $candidates, string $confidence, string $basis): array
	{
		foreach ($candidates as $candidate) {
			$absolute = JPATH_SITE . '/' . $candidate;

			if (is_file($absolute)) {
				return [
					'core_path'     => $candidate,
					'core_absolute' => $absolute,
					'confidence'    => $confidence,
					'basis'         => $basis,
					'mappable'      => true,
				];
			}
		}

		return [
			'core_path'     => $candidates[0],
			'core_absolute' => JPATH_SITE . '/' . $candidates[0],
			'confidence'    => $confidence,
			'basis'         => $basis . ' No file exists at ' . implode(' or ', $candidates) . '.',
			'mappable'      => true,
		];
	}

	/** @return array{core_path:null, core_absolute:null, confidence:string, basis:string, mappable:false} */
	private function vmtetUnmappable(string $reason): array
	{
		return [
			'core_path'     => null,
			'core_absolute' => null,
			'confidence'    => 'none',
			'basis'         => $reason,
			'mappable'      => false,
		];
	}

	/**
	 * Classify one override against its core parent.
	 *
	 * Verdicts:
	 *   unmappable        — no core parent can be derived; nothing to compare
	 *   orphan            — a parent path is known but no file is there. The
	 *                       override shadows a view upstream has removed.
	 *   identical         — byte-identical to core. The override adds nothing
	 *                       and is a candidate for deletion.
	 *   diverged          — differs from core, and core is not newer. This is
	 *                       the normal, healthy state for a branded override.
	 *   possibly_stale    — differs from core AND the core file's mtime is
	 *                       newer than the override's. Suggests core has moved
	 *                       on since the override was frozen.
	 *
	 * `possibly_stale` is deliberately hedged. mtime is a weak signal: a full
	 * rsync, a git checkout or a Joomla update rewrites timestamps wholesale,
	 * so it produces both false positives and false negatives. The line
	 * counts alongside it are the stronger evidence — `core_only_lines` in
	 * particular counts substantive lines present upstream and absent from the
	 * override, which is what "the shop is missing a feature" looks like.
	 *
	 * @return array<string,mixed>
	 */
	protected function vmtetClassifyOverride(string $overrideAbsolute, array $map): array
	{
		if (!$map['mappable']) {
			return [
				'verdict'    => 'unmappable',
				'severity'   => 'info',
				'reason'     => $map['basis'],
				'core_path'  => null,
			];
		}

		$coreAbsolute = (string) $map['core_absolute'];

		if (!is_file($coreAbsolute)) {
			return [
				'verdict'   => 'orphan',
				'severity'  => 'high',
				'reason'    => 'This override shadows ' . $map['core_path'] . ', and no such file exists on '
					. 'this site. Either the component that owned the view has been removed or upgraded past '
					. 'it, or the component is not installed. An override with no parent is dead weight at '
					. 'best; if the view was renamed upstream, the template is rendering an abandoned '
					. 'structure.',
				'core_path' => $map['core_path'],
			];
		}

		$overrideHash = (string) @hash_file('sha256', $overrideAbsolute);
		$coreHash     = (string) @hash_file('sha256', $coreAbsolute);

		if ($overrideHash !== '' && $overrideHash === $coreHash) {
			return [
				'verdict'   => 'identical',
				'severity'  => 'low',
				'reason'    => 'Byte-identical to ' . $map['core_path'] . '. The override changes nothing, so '
					. 'it can be deleted — and should be, because leaving it there freezes this view at the '
					. 'current core version and it will silently stop tracking the next update.',
				'core_path' => $map['core_path'],
			];
		}

		$overrideTime = (int) @filemtime($overrideAbsolute);
		$coreTime     = (int) @filemtime($coreAbsolute);
		$coreNewer    = $coreTime > $overrideTime;

		$summary = $this->vmtetLineSummary($overrideAbsolute, $coreAbsolute);

		return [
			'verdict'   => $coreNewer ? 'possibly_stale' : 'diverged',
			'severity'  => $coreNewer ? 'medium' : 'low',
			'reason'    => $coreNewer
				? 'Differs from ' . $map['core_path'] . ', and the core file was modified '
					. date('Y-m-d', $coreTime) . ' while this override was last touched '
					. date('Y-m-d', $overrideTime) . '. Core may have moved on since the override was '
					. 'frozen. Treat mtime as a hint only — a full deploy or Joomla update rewrites '
					. 'timestamps wholesale. The line counts below are the stronger signal.'
				: 'Differs from ' . $map['core_path'] . ', which is the normal state for an override that '
					. 'exists to change something. Nothing suggests it has fallen behind.',
			'core_path' => $map['core_path'],
		] + $summary + [
			'override_modified' => date('c', $overrideTime),
			'core_modified'     => date('c', $coreTime),
			'core_is_newer'     => $coreNewer,
			'override_sha256'   => $overrideHash,
			'core_sha256'       => $coreHash,
		];
	}

	/**
	 * Cheap set-difference summary of two files, whitespace-normalised.
	 *
	 * Not a diff — a diff is what diff_vmtet_override is for. This exists so a
	 * fleet-wide report can be produced without shipping whole files back, and
	 * so `core_only_lines` gives a number that means "substantive lines
	 * upstream that this override does not contain".
	 *
	 * @return array<string,int|bool>
	 */
	protected function vmtetLineSummary(string $overrideAbsolute, string $coreAbsolute): array
	{
		$overrideLines = $this->vmtetReadLines($overrideAbsolute);
		$coreLines     = $this->vmtetReadLines($coreAbsolute);

		$overrideSet = array_count_values(array_filter(array_map(
			[$this, 'vmtetNormaliseLine'],
			$overrideLines
		), static fn (string $l): bool => $l !== ''));

		$coreSet = array_count_values(array_filter(array_map(
			[$this, 'vmtetNormaliseLine'],
			$coreLines
		), static fn (string $l): bool => $l !== ''));

		$coreOnly     = 0;
		$overrideOnly = 0;

		foreach ($coreSet as $line => $count) {
			$coreOnly += max(0, $count - ($overrideSet[$line] ?? 0));
		}

		foreach ($overrideSet as $line => $count) {
			$overrideOnly += max(0, $count - ($coreSet[$line] ?? 0));
		}

		return [
			'override_lines'    => \count($overrideLines),
			'core_lines'        => \count($coreLines),
			'core_only_lines'   => $coreOnly,
			'override_only_lines' => $overrideOnly,
		];
	}

	/** @return array<int,string> */
	protected function vmtetReadLines(string $absolute): array
	{
		$raw = (string) @file_get_contents($absolute);

		if ($raw === '') {
			return [];
		}

		return explode("\n", str_replace(["\r\n", "\r"], "\n", $raw));
	}

	/** Whitespace-insensitive comparison key for a line. */
	protected function vmtetNormaliseLine(string $line): string
	{
		return trim((string) preg_replace('/\s+/', ' ', $line));
	}

	/**
	 * Walk a template's html/ tree, returning template-root-relative paths.
	 *
	 * `index.html` stubs are skipped — Joomla drops one in every directory as
	 * an anti-listing measure and they are not overrides. `.bak` files written
	 * by write_vmtet_template_file are skipped for the same reason.
	 *
	 * @return array<int,string>
	 */
	protected function vmtetCollectOverrides(string $absoluteDir, string $baseAbsolute): array
	{
		$names = @scandir($absoluteDir);

		if ($names === false) {
			return [];
		}

		sort($names, \SORT_NATURAL | \SORT_FLAG_CASE);

		$out = [];

		foreach ($names as $entry) {
			if ($entry === '.' || $entry === '..') {
				continue;
			}

			$path = $absoluteDir . \DIRECTORY_SEPARATOR . $entry;

			// A symlink pointing out of the template is not part of it.
			if (!$this->vmtetPathInsideTemplate($path, $baseAbsolute)) {
				continue;
			}

			if (is_dir($path)) {
				foreach ($this->vmtetCollectOverrides($path, $baseAbsolute) as $nested) {
					$out[] = $nested;
				}

				continue;
			}

			$extension = strtolower(pathinfo($entry, \PATHINFO_EXTENSION));

			if (!\in_array($extension, self::OVERRIDE_EXTENSIONS, true)) {
				continue;
			}

			$out[] = ltrim(str_replace('\\', '/', substr($path, \strlen($baseAbsolute))), '/');
		}

		return $out;
	}
}
