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
 * Dump a template's `<config>` field schema.
 *
 * The lookup layer set_vmtet_template_params validates against. Exposed on its
 * own because "what can I even set on this template" is otherwise unanswerable
 * without opening a 130 KB XML file, and because field counts vary enough
 * across the fleet (139 on Explore, 375 on Dynamic) that assuming a shared
 * list is wrong.
 */
final class GetTemplateSchemaTool extends AbstractTool
{
	use VmtetBootTrait;
	use TemplateParamsTrait;

	public function getName(): string { return 'get_vmtet_template_schema'; }

	public function getDescription(): string
	{
		return 'Return the parsed <config> field schema from a VMT/ET template\'s templateDetails.xml: '
			. 'fieldsets, and for each field its name, type, label, default and legal options. '
			. 'This is what set_vmtet_template_params validates against, and it is per-template on purpose. '
			. 'There IS a house schema — 86 field names were common to all eight templates sampled, and a '
			. 'Crystal 5.0.2 to 6.1.3.1 major bump kept 164 of 165 field names, the one casualty being the '
			. 'fieldset marker communitysettings renamed to socialicons — but the totals range from 139 '
			. 'fields to 375, so a hardcoded list would reject valid keys on half the fleet. '
			. 'Field types across the fleet are all simple scalars: text, list, radio, spacer, checkbox, '
			. 'color, media, textarea, plus a few text/css, text/javascript, template and menu. There are '
			. 'no subforms or repeatable groups. '
			. 'Fields of type spacer and note are marked settable:false — they are layout furniture and '
			. 'store nothing. Pass fieldset to narrow the dump, or names_only:true for just the names. '
			. 'Read-only.';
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
				'fieldset' => [
					'type'        => 'string',
					'description' => 'Restrict to one fieldset, e.g. "basics", "slideshowsettings", '
						. '"vmtproductslider". Case-sensitive, matching the manifest.',
				],
				'names_only' => [
					'type'        => 'boolean',
					'description' => 'Return only field names grouped by fieldset. Much smaller on a '
						. 'template with 375 fields. Default false.',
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

		$element = $this->vmtetAssertElement($this->requireString($arguments, 'element'));

		if (($refusal = $this->vmtetRequireVendorTemplate($element)) !== null) {
			return $refusal;
		}

		$xml = $this->vmtetLoadXml($this->vmtetManifestPath($element));

		if ($xml === null) {
			return ToolResult::error(
				'templates/' . $element . '/templateDetails.xml is missing or is not well-formed XML.'
			);
		}

		$schema = $this->vmtetParseConfigSchema($xml);

		if ($schema['field_count'] === 0) {
			return ToolResult::json([
				'ok'      => true,
				'element' => $element,
				'fieldsets' => [],
				'fields'    => [],
				'field_count' => 0,
				'note'    => 'This template declares no <config> fields, so it has no template options and '
					. 'set_vmtet_template_params will refuse every key. That is unusual for a VMT/ET '
					. 'template and may mean the manifest is truncated.',
			]);
		}

		$wanted = trim((string) ($arguments['fieldset'] ?? ''));

		if ($wanted !== '') {
			$known = array_column($schema['fieldsets'], 'name');

			if (!\in_array($wanted, $known, true)) {
				return ToolResult::error(
					'No fieldset named "' . $wanted . '" in templates/' . $element . '. This template has: '
					. implode(', ', $known) . '.'
				);
			}

			$schema['fieldsets'] = array_values(array_filter(
				$schema['fieldsets'],
				static fn (array $fs): bool => $fs['name'] === $wanted
			));

			$schema['fields'] = array_filter(
				$schema['fields'],
				static fn (array $f): bool => $f['fieldset'] === $wanted
			);
		}

		$namesOnly = (bool) ($arguments['names_only'] ?? false);

		$payload = [
			'ok'             => true,
			'element'        => $element,
			'manifest_path'  => 'templates/' . $element . '/templateDetails.xml',
			'fieldset_count' => \count($schema['fieldsets']),
			'field_count'    => \count($schema['fields']),
			'fieldsets'      => $namesOnly
				? $schema['fieldsets']
				: array_map(
					static fn (array $fs): array => [
						'name'        => $fs['name'],
						'label'       => $fs['label'],
						'field_count' => $fs['field_count'],
					],
					$schema['fieldsets']
				),
		];

		if (!$namesOnly) {
			$payload['fields'] = array_map(
				static function (array $field): array {
					$out = [
						'name'     => $field['name'],
						'type'     => $field['type'],
						'label'    => $field['label'],
						'default'  => $field['default'],
						'fieldset' => $field['fieldset'],
						'settable' => $field['settable'],
					];

					if ($field['options'] !== []) {
						$out['options'] = $field['options'];
					}

					if ($field['duplicate_in'] !== []) {
						$out['duplicate_in'] = $field['duplicate_in'];
						$out['note']         = 'This field name appears in more than one fieldset. Joomla '
							. 'stores params in a flat map, so the definitions share a single stored value '
							. 'and the last form control rendered wins on save.';
					}

					return $out;
				},
				$schema['fields']
			);
		}

		$duplicates = array_keys(array_filter(
			$schema['fields'],
			static fn (array $f): bool => $f['duplicate_in'] !== []
		));

		$payload['duplicate_field_names'] = array_values($duplicates);
		$payload['house_fieldsets_present'] = array_values(array_intersect(
			self::HOUSE_FIELDSETS,
			array_column($schema['fieldsets'], 'name')
		));
		$payload['note'] = 'Every value in #__template_styles.params is stored as a STRING, including '
			. 'checkbox and radio fields, which hold "0" or "1" and are compared with == against \'1\' by '
			. 'the templates\' own PHP. A real JSON boolean written into params looks correct in the '
			. 'database and silently mis-renders. set_vmtet_template_params coerces scalars to string for '
			. 'exactly this reason.';

		return ToolResult::json($payload);
	}
}
