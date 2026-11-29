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
use Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\VmtetBootTrait;
use Joomla\CMS\User\User;

/**
 * Site-level orientation: what this add-on can see here, and what it cannot.
 *
 * Call this first on an unfamiliar site. Every other tool assumes you know
 * which templates exist, whether VirtueMart is installed and at what version,
 * and which template is actually serving the front end.
 */
final class GetComponentInfoTool extends AbstractTool
{
	use VmtetBootTrait;

	public function getName(): string { return 'get_vmtet_info'; }

	public function getDescription(): string
	{
		return 'Site-level orientation for the VMT/ET template tools: which of our templates are '
			. 'installed, which is serving the front end, whether VirtueMart is present and at what '
			. 'version, the Joomla version, and whether the environment supports the operations this '
			. 'add-on performs. '
			. 'Call this first on an unfamiliar site. It also states plainly which cs-mcp-for-j core '
			. 'template tools do and do not work against these templates and why, so you are not left '
			. 'guessing when core\'s read_template_file returns "Template not installed at this path". '
			. 'Reports writability of the templates directory, whether PHP syntax checking is available '
			. 'for write_vmtet_template_file, and the VirtueMart core view path the drift tools assume. '
			. 'Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => new \stdClass(),
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->vmtetRequire($actor);

		$templates = $this->vmtetScanTemplates();
		$vmBase    = $this->vmtetVirtueMartBase();
		$vmVersion = $this->vmtetVirtueMartVersion();

		$summary = [];
		$vmCount = 0;

		foreach ($templates as $element => $manifest) {
			$isVm = $this->vmtetIsVirtueMartIntegrated($element);

			if ($isVm) {
				$vmCount++;
			}

			$signals = $this->vmtetVendorSignals($element);
			$styles  = $this->vmtetStyleRows($element);

			$summary[] = [
				'element'                  => $element,
				'brand'                    => $signals['brand'],
				'version'                  => $manifest['version'],
				'is_virtuemart_integrated' => $isVm,
				'style_count'              => \count($styles),
				'is_site_default'          => $this->isDefault($styles),
			];
		}

		$root      = $this->vmtetTemplatesRoot();
		$vmViewDir = JPATH_SITE . '/components/com_virtuemart/views';

		return ToolResult::json([
			'ok'                    => true,
			'addon'                 => 'MCP add-on for Cybersalt VMT and ET templates',
			'joomla_version'        => \defined('JVERSION') ? JVERSION : null,
			'php_version'           => \PHP_VERSION,
			'templates_root'        => 'templates/',
			'templates_root_writable' => is_writable($root),
			'installed_count'       => \count($templates),
			'virtuemart_integrated_count' => $vmCount,
			'templates'             => $summary,
			'virtuemart'            => [
				'installed'      => $vmBase !== null,
				'version'        => $vmVersion,
				'site_component' => $vmBase === null ? null : 'components/com_virtuemart',
				'view_root'      => is_dir($vmViewDir) ? 'components/com_virtuemart/views' : null,
				'view_root_present' => is_dir($vmViewDir),
				'note'           => 'The drift tools resolve a VirtueMart override to '
					. 'components/com_virtuemart/views/<view>/tmpl/<file>.php. VirtueMart 4.x keeps that '
					. 'Joomla 3 view layout on every Joomla version. If view_root_present is false on a '
					. 'site where VirtueMart IS installed, that assumption has been broken by a VirtueMart '
					. 'release and every drift verdict here should be treated as unreliable until the path '
					. 'is re-checked.',
			],
			'capabilities'          => [
				'php_syntax_check' => \function_exists('token_get_all') && \defined('TOKEN_PARSE'),
				'finfo'            => \function_exists('finfo_open'),
				'php_syntax_check_note' => 'write_vmtet_template_file parses .php content with the '
					. 'tokeniser before writing. It does not shell out to `php -l`, because exec() is '
					. 'disabled on most shared hosting and a check that silently does not run is worse '
					. 'than none.',
			],
			'core_tool_interaction' => [
				'list_template_styles'   => 'works — these are ordinary Joomla template styles.',
				'get_template_style'     => 'works, but returns the params blob unlabelled. '
					. 'get_vmtet_template_style annotates it against the template\'s <config>.',
				'update_template_style'  => 'works, and its merge is correct, but it validates nothing. '
					. 'set_vmtet_template_params checks every key and value against <config> first.',
				'set_default_template_style' => 'works — use core\'s, this add-on deliberately does not '
					. 'duplicate it.',
				'list_module_positions'  => 'works — use core\'s, not duplicated here.',
				'list_template_files'    => 'DOES NOT WORK on these templates.',
				'read_template_file'     => 'DOES NOT WORK on these templates.',
				'write_template_file'    => 'DOES NOT WORK on these templates, twice over: the path, and '
					. 'the .php denylist.',
			],
			'note'                  => 'These templates install to the legacy templates/<element>/ path and '
				. 'declare no <media> element, so media/templates/site/<element>/ never exists. Nothing is '
				. 'wrong with the templates — Joomla still supports the legacy path — but it is why three '
				. 'core tools cannot see them.',
			'warning'               => $this->warning(\count($templates), $vmCount, $vmBase !== null),
		] + $this->vmtetCoreGapNotice());
	}

	/** @param array<int,array<string,mixed>> $styles */
	private function isDefault(array $styles): bool
	{
		foreach ($styles as $style) {
			if ((string) ($style['home'] ?? '0') === '1') {
				return true;
			}
		}

		return false;
	}

	private function warning(int $installed, int $vmCount, bool $vmInstalled): ?string
	{
		if ($installed === 0) {
			return 'No VMT or ET template is installed on this site, so every tool in this add-on will '
				. 'refuse. The add-on itself is fine — there is simply nothing here for it to work on.';
		}

		if ($vmCount > 0 && !$vmInstalled) {
			return $vmCount . ' installed template(s) ship a html/com_virtuemart/ override tree but '
				. 'VirtueMart is not installed. Those overrides are inert and check_vmtet_override_drift '
				. 'will report every one of them as an orphan — correctly, but the cause is the missing '
				. 'component, not the templates.';
		}

		return null;
	}
}
