<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\VmtetBootTrait;
use Joomla\CMS\User\User;

/**
 * The entry point: which VMT/ET templates are on this site, and what each one
 * is.
 *
 * Reports `is_virtuemart_integrated` from a filesystem probe rather than from
 * the brand, because the brand boundary leaks — ET/Captiva is an ET-branded
 * VirtueMart template and there are at least a dozen more like it. Every other
 * tool in this add-on takes the `element` this returns.
 */
final class ListTemplatesTool extends AbstractTool
{
	use VmtetBootTrait;

	public function getName(): string { return 'list_vmtet_templates'; }

	public function getDescription(): string
	{
		return 'List every Cybersalt VMT (VirtueMartTemplates.net) and ET (EnergizeThemes.com) template '
			. 'installed on this site, with the element name every other tool in this add-on takes. '
			. 'Returns per template: element (the folder name under templates/ — this is the reliable key, '
			. 'and it is NOT the manifest <name>, which is unreliable: live Avant ships <name>Avant</name> '
			. 'from folder "avant" and ET/Captiva ships <name>captivashop</name>), manifest_name, version '
			. 'and version_normalised, brand, detection basis, whether the template is VirtueMart-'
			. 'integrated, override and position counts, config field and fieldset counts, its style rows '
			. 'from #__template_styles with which is the site default, and whether the version in '
			. 'templateDetails.xml matches the one cached in #__extensions. '
			. 'is_virtuemart_integrated comes from probing for templates/<element>/html/com_virtuemart/, '
			. 'NOT from the brand. ET shop templates such as Captiva, EvoStore and ElectraShop are '
			. 'VirtueMart templates despite the ET branding, and plain ET templates such as Crystal ship '
			. 'only a mod_menu override. Branching on brand would mis-handle every one of them. '
			. 'These templates install to the LEGACY templates/<element>/ path, not '
			. 'media/templates/site/<element>/, and their manifests declare no <media> element so that '
			. 'directory never exists. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'virtuemart_only' => [
					'type'        => 'boolean',
					'description' => 'Return only templates that ship a html/com_virtuemart/ override tree. '
						. 'Default false.',
				],
				'include_positions' => [
					'type'        => 'boolean',
					'description' => 'Include the full <positions> list per template. QStore declares 75, so '
						. 'this is off by default. Default false.',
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

		$templates = $this->vmtetScanTemplates();

		if ($templates === []) {
			return $this->vmtetNoTemplatesError();
		}

		$vmOnly           = (bool) ($arguments['virtuemart_only'] ?? false);
		$includePositions = (bool) ($arguments['include_positions'] ?? false);

		$rows            = [];
		$vmCount         = 0;
		$versionSkew     = [];
		$noStyle         = [];
		$distinctVersion = [];

		foreach ($templates as $element => $manifest) {
			$isVm = $this->vmtetIsVirtueMartIntegrated($element);

			if ($isVm) {
				$vmCount++;
			}

			if ($vmOnly && !$isVm) {
				continue;
			}

			$signals = $this->vmtetVendorSignals($element);
			$styles  = $this->vmtetStyleRows($element);
			$cached  = $this->vmtetCachedVersion($element);

			$skew = $cached !== null
				&& $this->vmtetNormaliseVersion($cached) !== $manifest['version_normalised'];

			if ($skew) {
				$versionSkew[] = $element;
			}

			if ($styles === []) {
				$noStyle[] = $element;
			}

			if ($manifest['version_normalised'] !== null) {
				$distinctVersion[$manifest['version_normalised']] = true;
			}

			$row = [
				'element'                  => $element,
				'manifest_name'            => $manifest['name'],
				'version'                  => $manifest['version'],
				'version_normalised'       => $manifest['version_normalised'],
				'manifest_cache_version'   => $cached,
				'version_skew'             => $skew,
				'brand'                    => $signals['brand'],
				'detection_basis'          => $signals['basis'],
				'creation_date'            => $manifest['creation_date'],
				'author'                   => $manifest['author'],
				'is_virtuemart_integrated' => $isVm,
				'override_dirs'            => $this->overrideDirs($element),
				'override_file_count'      => $this->overrideFileCount($element),
				'position_count'           => $manifest['position_count'],
				'fieldset_count'           => \count($manifest['fieldsets']),
				'field_count'              => $manifest['field_count'],
				'declared_folders'         => $manifest['declared_folders'],
				'path'                     => 'templates/' . $element,
				'styles'                   => array_map(
					fn (array $style): array => [
						'id'         => (int) $style['id'],
						'title'      => (string) ($style['title'] ?? ''),
						'home'       => (string) ($style['home'] ?? '0'),
						'is_default' => (string) ($style['home'] ?? '0') === '1',
						'params_bytes' => \strlen((string) ($style['params'] ?? '')),
					],
					$styles
				),
			];

			if ($includePositions) {
				$row['positions'] = $manifest['positions'];
			}

			$rows[] = $row;
		}

		return ToolResult::json([
			'ok'                    => true,
			'count'                 => \count($rows),
			'total_installed'       => \count($templates),
			'virtuemart_integrated' => $vmCount,
			'virtuemart_installed'  => $this->vmtetVirtueMartBase() !== null,
			'virtuemart_version'    => $this->vmtetVirtueMartVersion(),
			'templates'             => $rows,
			'version_skew'          => $versionSkew,
			'templates_without_style' => $noStyle,
			'distinct_versions'     => array_keys($distinctVersion),
			'warning'               => $this->warning($versionSkew, $noStyle, $vmCount),
			'note'                  => 'Brand is display metadata only. Nothing in this add-on branches on '
				. 'it — is_virtuemart_integrated is the probe that matters, and it is a directory check '
				. 'against templates/<element>/html/com_virtuemart/. VMT and ET are also on separate '
				. 'release trains (the VMT fleet sits at 5.4.x, ET at 6.1.x), so distinct_versions having '
				. 'more than one entry is expected on a mixed site and is not by itself a problem.',
		]);
	}

	/**
	 * @param array<int,string> $versionSkew
	 * @param array<int,string> $noStyle
	 */
	private function warning(array $versionSkew, array $noStyle, int $vmCount): ?string
	{
		$parts = [];

		if ($versionSkew !== []) {
			$parts[] = 'templateDetails.xml and the version cached in #__extensions disagree for: '
				. implode(', ', $versionSkew) . '. That happens when template files are updated by FTP or '
				. 'rsync without a Joomla reinstall, which is how fleet patching is usually done. Joomla '
				. 'will report the cached version in the Extensions list and in update checks, so the site '
				. 'can silently believe it is on an older build than it is running.';
		}

		if ($noStyle !== []) {
			$parts[] = 'No row in #__template_styles for: ' . implode(', ', $noStyle) . '. The files are on '
				. 'disk but Joomla has no style for the template, so it cannot be assigned to a menu item '
				. 'or made the default. This usually means the folder was uploaded rather than installed.';
		}

		if ($vmCount > 0 && $this->vmtetVirtueMartBase() === null) {
			$parts[] = $vmCount . ' template(s) ship a html/com_virtuemart/ override tree but VirtueMart is '
				. 'not installed on this site. Every one of those overrides is an orphan — run '
				. 'check_vmtet_override_drift for the detail.';
		}

		return $parts === [] ? null : implode(' ', $parts);
	}

	/** @return array<int,string> */
	private function overrideDirs(string $element): array
	{
		$htmlDir = $this->vmtetTemplatePath($element) . '/html';

		if (!is_dir($htmlDir)) {
			return [];
		}

		$out = [];

		foreach ((array) @scandir($htmlDir) as $entry) {
			if ($entry === '.' || $entry === '..' || !\is_string($entry)) {
				continue;
			}

			if (is_dir($htmlDir . '/' . $entry)) {
				$out[] = $entry;
			}
		}

		sort($out);

		return $out;
	}

	private function overrideFileCount(string $element): int
	{
		$htmlDir = $this->vmtetTemplatePath($element) . '/html';

		if (!is_dir($htmlDir)) {
			return 0;
		}

		$count    = 0;
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($htmlDir, \FilesystemIterator::SKIP_DOTS)
		);

		foreach ($iterator as $file) {
			if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
				$count++;
			}
		}

		return $count;
	}
}
