<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Config;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\VmtetBootTrait;
use Joomla\CMS\User\User;

/**
 * The template's "Export settings" button, through MCP.
 *
 * Builds the same settings file the style's Export / Import Settings tab
 * downloads, from the style's SAVED params (the tab exports what is on the
 * screen, which is the saved style until someone edits the form). Same
 * allow-list (SettingsTransferTrait), so the file imports in the tab and in
 * import_vmtet_template_settings, and nothing that is text, code, a picture
 * or hidden is ever in it.
 */
final class ExportTemplateSettingsTool extends AbstractTool
{
	use VmtetBootTrait;
	use TemplateParamsTrait;
	use SettingsTransferTrait;

	public function getName(): string { return 'export_vmtet_template_settings'; }

	public function getDescription(): string
	{
		return 'Export a VMT/ET template style\'s design settings as the template\'s own settings file, the same '
			. 'JSON the "Export settings" button on the style\'s Export / Import Settings tab downloads '
			. '({type:"cs-template-settings", formatVersion:1, origin:"export", template, templateName, '
			. 'templateVersion, styleTitle, created, howToUse, settings{name:value}}). Use it as a backup of a '
			. 'design, or to copy the design to another style or another site with the same template: pass the '
			. 'returned `file` unchanged to import_vmtet_template_settings. '
			. 'Only settings the import takes back are in it: list/radio choices (only values the field offers), '
			. 'on/off switches, colours (#rrggbb / #rrggbbaa) and plain numbers in the setting\'s unit. Text '
			. 'fields, links, IDs, code (custom CSS, head/footer code), pictures, hidden fields and multi-selects '
			. 'are never in it, so the file holds nothing secret. Values the import would refuse (an empty '
			. 'colour, a choice that no longer exists) are left out and listed in left_out. '
			. 'Read from the style\'s saved params; a setting the style never saved exports the template\'s '
			. 'default, as the edit screen shows it. Works on every VMT/ET template, whether or not its installed '
			. 'copy has the Export / Import Settings tab (the rules come from its templateDetails.xml). '
			. 'Identify the style by style_id, or by element (the template folder name) for that template\'s '
			. 'default style. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'style_id' => [
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Row id from #__template_styles (list_vmtet_templates or get_vmtet_template_style). '
						. 'Takes precedence over element.',
				],
				'element' => [
					'type'        => 'string',
					'description' => 'Template folder name under templates/. Exports that template\'s default style '
						. '(the one marked home; otherwise its lowest style id).',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->vmtetRequire($actor);

		$styleId  = (int) ($arguments['style_id'] ?? 0);
		$element  = trim((string) ($arguments['element'] ?? ''));
		$pickedBy = 'style_id';

		if ($styleId <= 0 && $element === '') {
			return ToolResult::error('Supply style_id or element.');
		}

		if ($styleId > 0) {
			$row = $this->vmtetLoadStyleRow($styleId);

			if ($row === null) {
				return ToolResult::error('No row in #__template_styles with id ' . $styleId . '.');
			}
		} else {
			$element = $this->vmtetAssertElement($element);
			$rows    = $this->vmtetStyleRows($element);

			if ($rows === []) {
				if (($refusal = $this->vmtetRequireVendorTemplate($element)) !== null) {
					return $refusal;
				}

				return ToolResult::error('templates/' . $element . ' has no site template style, so there is nothing to export.');
			}

			[$row, $pickedBy] = $this->defaultStyle($rows);
		}

		if ((int) ($row['client_id'] ?? 0) !== 0) {
			return ToolResult::error('Style ' . (int) $row['id'] . ' is an administrator template style. VMT and ET templates are site templates.');
		}

		$element = (string) $row['template'];

		if (($refusal = $this->vmtetRequireVendorTemplate($element)) !== null) {
			return $refusal;
		}

		$xml = $this->vmtetLoadXml($this->vmtetManifestPath($element));

		if ($xml === null) {
			return ToolResult::error('templates/' . $element . '/templateDetails.xml is missing or malformed, so the template\'s '
				. 'settings rules can\'t be read. Nothing was exported.');
		}

		$allow  = $this->vmtetSettingsRules($xml, $element);
		$raw    = (string) ($row['params'] ?? '');
		$params = $this->vmtetDecodeParams($raw);

		$settings = [];
		$leftOut  = [];
		$groups   = [];

		foreach ($allow['rules'] as $name => $rule) {
			$now = $this->vmtetSettingNow($name, $params, $rule);
			$why = $now === null ? 'the stored value is not a plain value' : $this->vmtetSettingWhyNot($name, $now, $allow['rules'], $allow['fields']);

			if ($why !== '') {
				// The stored value is shown only for choices and switches: a number
				// or colour setting is a free text field underneath and may hold
				// anything, which must not leave through this tool.
				$leftOut[] = ['name' => $name, 'label' => $rule['label'], 'type' => $rule['type'],
					'value' => \in_array($rule['type'], ['choice', 'check'], true) && $now !== null ? $this->vmtetSafeEcho($now) : null,
					'reason' => $why];
				continue;
			}

			$settings[$name] = $now;
			$key             = $rule['fieldset'];
			$groups[$key]  ??= ['fieldset' => $rule['fieldset'], 'label' => $rule['group'], 'count' => 0];
			$groups[$key]['count']++;
		}

		$name    = ucfirst(trim((string) $xml->name) !== '' ? trim((string) $xml->name) : $element);
		$version = trim((string) $xml->version);
		$created = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');

		if ($settings === []) {
			return ToolResult::json([
				'ok'       => false,
				'error'    => 'This style has no settings that can be exported (no choice, switch, colour or number setting '
					. 'with a valid value).',
				'style_id' => (int) $row['id'],
				'template' => $element,
				'left_out' => $leftOut,
			], true);
		}

		$file = [
			'type'            => 'cs-template-settings',
			'formatVersion'   => 1,
			'origin'          => 'export',
			'template'        => $element,
			'templateName'    => $name,
			'templateVersion' => $version,
			'styleTitle'      => (string) ($row['title'] ?? ''),
			'created'         => $created,
			'howToUse'        => sprintf(
				'Open System, Site Template Styles, the %s template style on the site where you want this design, the Export / '
					. 'Import Settings tab, and choose this file under Import settings. It shows what will change before it saves.',
				$name
			),
			'settings'        => $settings,
		];

		return ToolResult::json([
			'ok'              => true,
			'style_id'        => (int) $row['id'],
			'style_title'     => (string) ($row['title'] ?? ''),
			'style_picked_by' => $pickedBy,
			'is_site_default' => (string) ($row['home'] ?? '0') === '1',
			'template'        => $element,
			'template_version' => $version,
			'summary'         => \count($settings) . ' settings exported'
				. ($leftOut !== [] ? ', ' . \count($leftOut) . ' left out (see left_out)' : '') . ', in '
				. \count($groups) . ' group' . (\count($groups) === 1 ? '' : 's') . ': '
				. implode(', ', array_map(static fn (array $g): string => $g['label'] . ' (' . $g['count'] . ')', array_values($groups))) . '.',
			'settings_count'  => \count($settings),
			'groups'          => array_values($groups),
			'left_out'        => $leftOut,
			'file_name'       => preg_replace('/[^a-z0-9_-]/i', '', $element) . '-settings-' . substr($created, 0, 10) . '.json',
			'file'            => $file,
			'decode_note'     => $this->vmtetParamsDecodeNote($raw),
			'never_in_file'   => 'Text fields (titles, slogans, links, IDs), code (custom CSS, head/footer code), pictures, '
				. 'hidden fields and multi-selects.',
			'next'            => 'To put this design on a style (here or on another site with the ' . $name . ' template), pass '
				. '`file` unchanged to import_vmtet_template_settings with that style_id. It shows what will change '
				. '(dry_run, the default) before anything is saved. The JSON can also be saved as file_name and '
				. 'imported in the style\'s Export / Import Settings tab.',
		]);
	}

	/**
	 * A template's default style: the one marked home="1", else one that is a
	 * per-language default, else the lowest id.
	 *
	 * @param array<int, array<string,mixed>> $rows
	 * @return array{0: array<string,mixed>, 1: string}
	 */
	private function defaultStyle(array $rows): array
	{
		foreach ($rows as $row) {
			if ((string) ($row['home'] ?? '0') === '1') {
				return [$row, 'element: the site default style'];
			}
		}

		foreach ($rows as $row) {
			if ((string) ($row['home'] ?? '0') !== '0') {
				return [$row, 'element: the default style for language ' . (string) $row['home']];
			}
		}

		return [$rows[0], 'element: not the site default, so its lowest style id'];
	}
}
