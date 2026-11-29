<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Config\TemplateParamsTrait;
use Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Overrides\OverrideMapTrait;
use Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\VmtetBootTrait;
use Joomla\CMS\User\User;

/**
 * One call, one verdict per template.
 *
 * Composes the five on-site checks that are individually cheap and jointly
 * cover almost every way a VMT/ET template goes quietly wrong:
 *
 *   1. Override drift — stale and orphaned overrides. The one that matters.
 *   2. Manifest version vs `#__extensions.manifest_cache`. These desync when
 *      files are updated by FTP or rsync without a Joomla reinstall, which is
 *      how fleet patching is actually done. Joomla then reports the cached
 *      version everywhere, including to the update server.
 *   3. Manifest version vs the changelog embedded in `<description>`. A
 *      mismatch means the release pipeline did not run cleanly.
 *   4. Declared `<files>` vs what is on disk — catches half-extracted uploads.
 *   5. Params vs `<config>` — orphaned keys from a version bump, and values
 *      that are no longer legal options.
 */
final class CheckHealthTool extends AbstractTool
{
	use VmtetBootTrait;
	use OverrideMapTrait;
	use TemplateParamsTrait;

	public function getName(): string { return 'check_vmtet_health'; }

	public function getDescription(): string
	{
		return 'Audit one VMT/ET template — or every one installed — and return a single verdict per '
			. 'template with the findings behind it. '
			. 'Checks: (1) override drift, counting stale and orphaned overrides against the core files '
			. 'they shadow; (2) the manifest <version> against the version cached in '
			. '#__extensions.manifest_cache, which desynchronises whenever template files are updated by '
			. 'FTP or rsync without a Joomla reinstall — exactly how fleet patching is done — leaving '
			. 'Joomla reporting a version the site is not running; (3) the manifest <version> against the '
			. 'newest entry in the changelog embedded in <description>, where a mismatch means the release '
			. 'pipeline did not run cleanly; (4) folders and files declared in <files> against what is '
			. 'actually on disk, which catches a half-extracted upload; (5) stored params against the '
			. 'template\'s own <config>, finding keys left behind by a version bump and values that are no '
			. 'longer legal options; and (6) whether the template has any style row at all, without which '
			. 'it cannot be assigned or made default. '
			. 'Verdict is one of ok, review, action_required. Omit element to audit every installed VMT/ET '
			. 'template. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'element' => [
					'type'        => 'string',
					'description' => 'Audit one template. Omit to audit every installed VMT/ET template.',
				],
				'skip_override_drift' => [
					'type'        => 'boolean',
					'description' => 'Skip the override comparison, which hashes every override and its '
						. 'core counterpart. Worth setting when auditing a whole fleet on slow storage. '
						. 'Default false.',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->vmtetRequire($actor);

		$wanted = trim((string) ($arguments['element'] ?? ''));

		if ($wanted !== '') {
			$wanted = $this->vmtetAssertElement($wanted);

			if (($refusal = $this->vmtetRequireVendorTemplate($wanted)) !== null) {
				return $refusal;
			}

			$manifest = $this->vmtetReadManifest($wanted);
			$templates = $manifest === null ? [] : [$wanted => $manifest];
		} else {
			$templates = $this->vmtetScanTemplates();
		}

		if ($templates === []) {
			return $this->vmtetNoTemplatesError();
		}

		$skipDrift = (bool) ($arguments['skip_override_drift'] ?? false);
		$driftNote = null;

		// The override check reads the template's override files, which Joomla
		// shows to Super Users only.
		if (!$skipDrift && !$this->vmtetCanSeeFiles($actor)) {
			$skipDrift = true;
			$driftNote = 'Override drift was skipped: it reads template override files, which Joomla shows to '
				. 'Super Users only.';
		}

		$reports   = [];

		foreach ($templates as $element => $manifest) {
			$reports[] = $this->audit($element, $manifest, $skipDrift);
		}

		$worst = 'ok';

		foreach ($reports as $report) {
			if ($report['verdict'] === 'action_required') {
				$worst = 'action_required';
				break;
			}

			if ($report['verdict'] === 'review') {
				$worst = 'review';
			}
		}

		return ToolResult::json([
			'ok'                   => true,
			'overall_verdict'      => $worst,
			'count'                => \count($reports),
			'virtuemart_installed' => $this->vmtetVirtueMartBase() !== null,
			'virtuemart_version'   => $this->vmtetVirtueMartVersion(),
			'override_drift_checked' => !$skipDrift,
			'override_drift_note'  => $driftNote,
			'templates'            => $reports,
			'note'                 => 'Override drift is the check that finds real breakage; the rest find '
				. 'bookkeeping problems that mislead humans later. Run check_vmtet_override_drift on any '
				. 'template reporting stale or orphaned overrides for the per-file detail, and '
				. 'diff_vmtet_override on the individual files it flags.',
		]);
	}

	/**
	 * @param array<string,mixed> $manifest
	 * @return array<string,mixed>
	 */
	private function audit(string $element, array $manifest, bool $skipDrift): array
	{
		$findings = [];
		$severity = 'ok';

		$escalate = static function (string $current, string $to): string {
			$rank = ['ok' => 0, 'review' => 1, 'action_required' => 2];

			return ($rank[$to] ?? 0) > ($rank[$current] ?? 0) ? $to : $current;
		};

		// 1. Style rows.
		$styles = $this->vmtetStyleRows($element);

		if ($styles === []) {
			$severity   = $escalate($severity, 'action_required');
			$findings[] = [
				'check'    => 'template_style',
				'severity' => 'high',
				'message'  => 'No row in #__template_styles for this template. The files are on disk but '
					. 'Joomla has no style for it, so it cannot be assigned to a menu item or made the '
					. 'site default. This normally means the folder was uploaded rather than installed — '
					. 'reinstall through Joomla, or use Extensions > Manage > Discover.',
			];
		}

		// 2. Manifest version vs manifest_cache.
		$cached = $this->vmtetCachedVersion($element);

		if ($cached === null) {
			$severity   = $escalate($severity, 'review');
			$findings[] = [
				'check'    => 'manifest_cache',
				'severity' => 'medium',
				'message'  => 'No row in #__extensions for this template, or its manifest_cache holds no '
					. 'version. Joomla does not know this template is installed, so it will never be '
					. 'offered an update and cannot be uninstalled cleanly.',
			];
		} elseif ($this->vmtetNormaliseVersion($cached) !== $manifest['version_normalised']) {
			$severity   = $escalate($severity, 'review');
			$findings[] = [
				'check'    => 'manifest_cache',
				'severity' => 'medium',
				'message'  => 'templateDetails.xml says "' . $manifest['version'] . '" but '
					. '#__extensions.manifest_cache says "' . $cached . '". The files were updated without '
					. 'a Joomla reinstall — FTP or rsync, which is how fleet patching is normally done. '
					. 'Joomla reports the CACHED version in the Extensions list and to the update server, '
					. 'so this site believes it is on a version it is not running. Reinstall the template '
					. 'through Joomla to resynchronise.',
				'manifest_version' => $manifest['version'],
				'cached_version'   => $cached,
			];
		}

		// 3. Manifest version vs changelog.
		$changelogVersion = $this->newestChangelogVersion($element);

		if (
			$changelogVersion !== null
			&& $manifest['version_normalised'] !== null
			&& version_compare($changelogVersion, $manifest['version_normalised'], '!=')
		) {
			$severity   = $escalate($severity, 'review');
			$findings[] = [
				'check'    => 'changelog',
				'severity' => 'low',
				'message'  => 'The manifest <version> is "' . $manifest['version'] . '" but the newest '
					. 'entry in the embedded changelog is "' . $changelogVersion . '". Joomla keys on '
					. '<version>, so behaviour is governed by that — but the release pipeline that injects '
					. 'the changelog did not run in step with the version bump, so the shipped files may '
					. 'not be what the changelog describes.',
			];
		}

		// 4. Declared files vs disk.
		$missingFolders = [];
		$base           = $this->vmtetTemplatePath($element);

		foreach ($manifest['declared_folders'] as $folder) {
			if ($folder !== '' && !is_dir($base . '/' . $folder)) {
				$missingFolders[] = $folder;
			}
		}

		$missingFiles = [];

		foreach ($manifest['declared_files'] as $file) {
			if ($file !== '' && !is_file($base . '/' . $file)) {
				$missingFiles[] = $file;
			}
		}

		if ($missingFolders !== [] || $missingFiles !== []) {
			$severity   = $escalate($severity, 'action_required');
			$findings[] = [
				'check'    => 'declared_files',
				'severity' => 'high',
				'message'  => 'templateDetails.xml declares content that is not on disk: '
					. ($missingFolders === [] ? '' : \count($missingFolders) . ' folder(s) ')
					. ($missingFiles === [] ? '' : \count($missingFiles) . ' file(s)')
					. '. This is what a half-extracted or partially-uploaded template looks like. Pages '
					. 'that need the missing files will fail, and which pages those are depends on what is '
					. 'missing.',
				'missing_folders' => $missingFolders,
				'missing_files'   => $missingFiles,
			];
		}

		// 5. Params vs config.
		$xml    = $this->vmtetLoadXml($this->vmtetManifestPath($element));
		$schema = $xml === null
			? ['fields' => [], 'field_count' => 0]
			: $this->vmtetParseConfigSchema($xml);

		$paramFindings = [];

		foreach ($styles as $style) {
			$params = $this->vmtetDecodeParams((string) ($style['params'] ?? ''));
			$auditResult = $this->vmtetAuditParams($params, $schema['fields']);

			if ($auditResult['orphaned'] === [] && $auditResult['illegal_values'] === []) {
				continue;
			}

			$paramFindings[] = [
				'style_id'       => (int) $style['id'],
				'style_title'    => (string) ($style['title'] ?? ''),
				'orphaned_keys'  => $auditResult['orphaned'],
				'invalid_values' => $auditResult['illegal_values'],
			];
		}

		if ($paramFindings !== []) {
			$severity   = $escalate($severity, 'review');
			$findings[] = [
				'check'    => 'params_vs_config',
				'severity' => 'low',
				'message'  => 'Stored params contain keys or values the installed <config> no longer '
					. 'recognises. Orphaned keys are inert — nothing reads them — but they are a reliable '
					. 'fingerprint of a version bump that renamed or dropped fields. An invalid value is '
					. 'worse: the setting silently falls back to default behaviour.',
				'styles'   => $paramFindings,
			];
		}

		// 6. Override drift — the one that matters.
		$driftTotals = null;

		if (!$skipDrift) {
			$driftTotals = $this->driftTotals($element);

			if ($driftTotals['orphan'] > 0) {
				$severity   = $escalate($severity, 'action_required');
				$findings[] = [
					'check'    => 'override_drift',
					'severity' => 'high',
					'message'  => $driftTotals['orphan'] . ' override(s) shadow a core file that does not '
						. 'exist on this site. If the component is installed, the view has been removed or '
						. 'renamed upstream and this template is pinned to a structure that no longer '
						. 'exists. Run check_vmtet_override_drift for the file list.',
				];
			}

			if ($driftTotals['possibly_stale'] > 0) {
				$severity   = $escalate($severity, 'review');
				$findings[] = [
					'check'    => 'override_drift',
					'severity' => 'medium',
					'message'  => $driftTotals['possibly_stale'] . ' override(s) differ from a core file '
						. 'that is newer than they are. This is how a shop silently loses functionality '
						. 'after a VirtueMart update: the override shadows the improved core view and the '
						. 'feature simply never appears. Run check_vmtet_override_drift and check '
						. 'core_only_lines on each.',
				];
			}

			if ($driftTotals['identical'] > 0) {
				$severity   = $escalate($severity, 'review');
				$findings[] = [
					'check'    => 'override_drift',
					'severity' => 'low',
					'message'  => $driftTotals['identical'] . ' override(s) are byte-identical to core and '
						. 'change nothing. They should be deleted — leaving them freezes those views at '
						. 'this version so the next core update stops reaching the site.',
				];
			}
		}

		return [
			'element'                  => $element,
			'verdict'                  => $severity,
			'manifest_name'            => $manifest['name'],
			'version'                  => $manifest['version'],
			'version_normalised'       => $manifest['version_normalised'],
			'is_virtuemart_integrated' => $this->vmtetIsVirtueMartIntegrated($element),
			'style_count'              => \count($styles),
			'schema_field_count'       => $schema['field_count'],
			'override_drift'           => $driftTotals,
			'finding_count'            => \count($findings),
			'findings'                 => $findings,
		];
	}

	/** @return array<string,int> */
	private function driftTotals(string $element): array
	{
		$totals = [
			'orphan'         => 0,
			'possibly_stale' => 0,
			'diverged'       => 0,
			'identical'      => 0,
			'unmappable'     => 0,
			'total'          => 0,
		];

		$base    = realpath($this->vmtetTemplatePath($element));
		$htmlDir = $base === false ? '' : $base . \DIRECTORY_SEPARATOR . 'html';

		if ($base === false || !is_dir($htmlDir)) {
			return $totals;
		}

		$paths = \array_slice($this->vmtetCollectOverrides($htmlDir, $base), 0, self::OVERRIDE_ENTRY_CAP);

		foreach ($paths as $relative) {
			$absolute = $base . \DIRECTORY_SEPARATOR . str_replace('/', \DIRECTORY_SEPARATOR, $relative);
			$verdict  = $this->vmtetClassifyOverride($absolute, $this->vmtetMapOverrideToCore($relative));

			$totals[$verdict['verdict']] = ($totals[$verdict['verdict']] ?? 0) + 1;
			$totals['total']++;
		}

		return $totals;
	}

	/**
	 * Newest version mentioned in the embedded changelog.
	 *
	 * Deliberately a narrower parse than get_vmtet_changelog's — only the
	 * first heading is needed here, so the whole description is not walked.
	 */
	private function newestChangelogVersion(string $element): ?string
	{
		$description = $this->vmtetReadDescription($element);

		if (trim($description) === '') {
			return null;
		}

		if (preg_match_all('#<(h[1-6]|p)\b([^>]*)>(.*?)</\1\s*>#is', $description, $matches, \PREG_SET_ORDER) === false) {
			return null;
		}

		foreach ($matches as $match) {
			$tag = strtolower($match[1]);

			if ($tag === 'p' && stripos($match[2], 'version') === false) {
				continue;
			}

			$text = html_entity_decode(strip_tags($match[3]), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

			if (preg_match('/\b(\d+(?:\.\d+){1,3})\b/', $text, $versionMatch) === 1) {
				return $versionMatch[1];
			}
		}

		return null;
	}
}
