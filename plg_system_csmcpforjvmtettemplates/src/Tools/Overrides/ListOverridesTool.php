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
 * Enumerate what a template actually overrides, and what each override
 * shadows.
 *
 * "What does this template touch?" is currently unanswerable without SSH.
 * Remote probing does not work either: Joomla drops an anti-listing
 * `index.html` stub in every directory, so a request for
 * `html/com_virtuemart/` returns 200 with an empty body rather than a
 * listing, and every `.php` override begins `defined('_JEXEC') or die;` so a
 * direct request returns 200 with an empty body whether or not the file does
 * anything. From inside the install `scandir()` gives the real answer.
 */
final class ListOverridesTool extends AbstractTool
{
	use VmtetBootTrait;
	use OverrideMapTrait;

	public function getName(): string { return 'list_vmtet_overrides'; }

	public function getDescription(): string
	{
		return 'List every layout override a VMT/ET template ships under templates/<element>/html/, '
			. 'grouped by the component or module each one shadows, with the resolved core file path it '
			. 'sits in front of. '
			. 'A VMT template carries a large VirtueMart override payload — QStore ships overrides for '
			. 'com_virtuemart plus five VirtueMart modules and three core Joomla ones. A plain ET template '
			. 'such as Crystal ships only mod_menu. ET shop templates such as Captiva carry the VirtueMart '
			. 'payload despite the ET branding, which is why this keys on what is on disk rather than on '
			. 'brand. '
			. 'Returns per override: path, group, size, modified, the core file it shadows, whether that '
			. 'core file currently exists, and how confident the path mapping is. Overrides whose parent '
			. 'cannot be derived (html/modules.php, plugin overrides) are reported as unmappable with the '
			. 'reason, rather than guessed at. '
			. 'This lists; it does not judge. Run check_vmtet_override_drift for the verdict on whether '
			. 'each one has gone stale. Read-only.';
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
					'description' => 'Restrict to one override group, e.g. "com_virtuemart", "mod_menu".',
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
				'ok'        => true,
				'element'   => $element,
				'html_path' => 'templates/' . $element . '/html',
				'exists'    => false,
				'count'     => 0,
				'groups'    => [],
				'overrides' => [],
				'is_virtuemart_integrated' => false,
				'note'      => 'This template has no html/ folder, so it overrides nothing and there is no '
					. 'drift surface at all. That is normal for a plain, non-shop ET template.',
			]);
		}

		$wanted    = trim((string) ($arguments['group'] ?? ''));
		$paths     = $this->vmtetCollectOverrides($htmlDir, $base);
		$truncated = \count($paths) > self::OVERRIDE_ENTRY_CAP;
		$paths     = \array_slice($paths, 0, self::OVERRIDE_ENTRY_CAP);

		$overrides = [];
		$groups    = [];

		foreach ($paths as $relative) {
			$group = $this->groupOf($relative);

			if ($wanted !== '' && $group !== $wanted) {
				continue;
			}

			$absolute = $base . \DIRECTORY_SEPARATOR . str_replace('/', \DIRECTORY_SEPARATOR, $relative);
			$map      = $this->vmtetMapOverrideToCore($relative);

			$coreExists = $map['mappable'] && is_file((string) $map['core_absolute']);

			$overrides[] = [
				'path'             => $relative,
				'site_path'        => 'templates/' . $element . '/' . $relative,
				'group'            => $group,
				'size_bytes'       => (int) @filesize($absolute),
				'modified'         => date('c', (int) @filemtime($absolute)),
				'shadows'          => $map['core_path'],
				'shadows_exists'   => $map['mappable'] ? $coreExists : null,
				'mapping_confidence' => $map['confidence'],
				'mapping_basis'    => $map['basis'],
			];

			$groups[$group] ??= ['group' => $group, 'count' => 0, 'orphan_count' => 0, 'files' => []];
			$groups[$group]['count']++;
			$groups[$group]['files'][] = $relative;

			if ($map['mappable'] && !$coreExists) {
				$groups[$group]['orphan_count']++;
			}
		}

		ksort($groups, \SORT_NATURAL | \SORT_FLAG_CASE);

		$orphans = array_values(array_filter(
			$overrides,
			static fn (array $o): bool => $o['shadows_exists'] === false
		));

		$unmappable = array_values(array_filter(
			$overrides,
			static fn (array $o): bool => $o['shadows'] === null
		));

		return ToolResult::json([
			'ok'                       => true,
			'element'                  => $element,
			'html_path'                => 'templates/' . $element . '/html',
			'exists'                   => true,
			'count'                    => \count($overrides),
			'truncated'                => $truncated,
			'is_virtuemart_integrated' => $this->vmtetIsVirtueMartIntegrated($element),
			'virtuemart_installed'     => $this->vmtetVirtueMartBase() !== null,
			'virtuemart_version'       => $this->vmtetVirtueMartVersion(),
			'orphan_count'             => \count($orphans),
			'orphan_paths'             => array_column($orphans, 'path'),
			'unmappable_count'         => \count($unmappable),
			'groups'                   => array_values($groups),
			'overrides'                => $overrides,
			'warning'                  => $this->warning($element, \count($orphans)),
			'note'                     => 'Only .php files are listed. Joomla\'s anti-listing index.html '
				. 'stubs and any .bak files written by write_vmtet_template_file are skipped — neither is '
				. 'an override.',
		] + $this->vmtetCoreGapNotice());
	}

	private function warning(string $element, int $orphanCount): ?string
	{
		if ($orphanCount === 0) {
			return null;
		}

		return $orphanCount . ' override file(s) in templates/' . $element . '/html/ shadow a core file '
			. 'that does not exist on this site. Either the component was removed or has been upgraded '
			. 'past the view, or it was never installed. An override with no parent renders nothing useful '
			. 'and, if the view was renamed upstream, the template is pinned to a structure that no longer '
			. 'exists. Run check_vmtet_override_drift for the per-file detail.';
	}

	/** The component or module the override belongs to: html/<group>/... */
	private function groupOf(string $relative): string
	{
		$parts = explode('/', $relative);

		return \count($parts) >= 3 ? $parts[1] : '(root)';
	}
}
