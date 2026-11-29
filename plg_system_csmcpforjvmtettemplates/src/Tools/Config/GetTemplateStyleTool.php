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
 * A style row with its params decoded AND annotated against the template's own
 * `<config>`.
 *
 * Core cs-mcp-for-j's get_template_style returns the params blob as an
 * undifferentiated JSON object. On a template with 375 fields that is a wall
 * of unlabelled key/value pairs with no way to tell a live setting from a key
 * left behind by a version bump. This joins each stored value to its field
 * definition — label, type, legal options, default — and separates the keys
 * that no longer exist in the schema.
 */
final class GetTemplateStyleTool extends AbstractTool
{
	use VmtetBootTrait;
	use TemplateParamsTrait;

	public function getName(): string { return 'get_vmtet_template_style'; }

	public function getDescription(): string
	{
		return 'Return a VMT/ET template style row from #__template_styles with its params decoded and '
			. 'annotated against that template\'s own <config> schema — each stored value paired with its '
			. 'field label, type, default and legal options, and flagged when the stored value is no longer '
			. 'one of them. '
			. 'Unlike core cs-mcp-for-j\'s get_template_style, which returns the params blob raw, this '
			. 'separates: set (value stored and valid), invalid (value stored but not a legal option any '
			. 'more), orphaned (key in params with no matching field — usually left behind by a version '
			. 'bump) and never_saved (field exists in <config> but has no stored value, so the template '
			. 'falls back to its <default>). '
			. 'Identify the style by style_id, or by element to get every style for that template. '
			. 'home="1" marks the site default; in Joomla 4+ home is a varchar and can also hold a '
			. 'language tag for a per-language default, so it is reported as a string. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'style_id' => [
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'A row id from #__template_styles. Takes precedence over element.',
				],
				'element' => [
					'type'        => 'string',
					'description' => 'Template folder name under templates/. Returns every site style for '
						. 'that template.',
				],
				'include_values' => [
					'type'        => 'boolean',
					'description' => 'Include the annotated per-field values. Set false for a summary only '
						. 'on a template with hundreds of fields. Default true.',
				],
				'include_never_saved' => [
					'type'        => 'boolean',
					'description' => 'Include the list of schema fields with no stored value. Can be long. '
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

		$styleId = (int) ($arguments['style_id'] ?? 0);
		$element = trim((string) ($arguments['element'] ?? ''));

		if ($styleId <= 0 && $element === '') {
			return ToolResult::error('Supply either style_id or element.');
		}

		if ($styleId > 0) {
			$row = $this->loadStyleById($styleId);

			if ($row === null) {
				return ToolResult::error('No row in #__template_styles with id ' . $styleId . '.');
			}

			$element = (string) $row['template'];
			$rows    = [$row];
		} else {
			$element = $this->vmtetAssertElement($element);
			$rows    = $this->vmtetStyleRows($element);
		}

		if (($refusal = $this->vmtetRequireVendorTemplate($element)) !== null) {
			return $refusal;
		}

		if ($rows === []) {
			return ToolResult::error(
				'templates/' . $element . ' has no row in #__template_styles. The files are on disk but '
				. 'Joomla has no style for the template, so it cannot be assigned to a menu item or made '
				. 'the default. That usually means the folder was uploaded rather than installed — '
				. 'reinstall it through Joomla, or use Discover.'
			);
		}

		$xml    = $this->vmtetLoadXml($this->vmtetManifestPath($element));
		$schema = $xml === null
			? ['fields' => [], 'fieldsets' => [], 'field_count' => 0, 'fieldset_count' => 0]
			: $this->vmtetParseConfigSchema($xml);

		$includeValues     = (bool) ($arguments['include_values'] ?? true);
		$includeNeverSaved = (bool) ($arguments['include_never_saved'] ?? false);

		$styles = [];

		foreach ($rows as $row) {
			$raw    = (string) ($row['params'] ?? '');
			$params = $this->vmtetDecodeParams($raw);
			$audit  = $this->vmtetAuditParams($params, $schema['fields']);

			$style = [
				'id'             => (int) $row['id'],
				'template'       => (string) $row['template'],
				'title'          => (string) ($row['title'] ?? ''),
				'home'           => (string) ($row['home'] ?? '0'),
				'is_site_default' => (string) ($row['home'] ?? '0') === '1',
				'client_id'      => (int) ($row['client_id'] ?? 0),
				'params_bytes'   => \strlen($raw),
				'params_key_count' => \count($params),
				'decode_note'    => $this->vmtetParamsDecodeNote($raw),
				'summary'        => [
					'schema_fields'  => $schema['field_count'],
					'stored_keys'    => \count($params),
					'orphaned'       => \count($audit['orphaned']),
					'invalid_values' => \count($audit['illegal_values']),
					'never_saved'    => \count($audit['never_saved']),
				],
				'orphaned_keys'   => $audit['orphaned'],
				'invalid_values'  => $audit['illegal_values'],
			];

			if ($includeNeverSaved) {
				$style['never_saved_fields'] = $audit['never_saved'];
			}

			if ($includeValues) {
				$style['values'] = $this->annotate($params, $schema['fields']);
			}

			$styles[] = $style;
		}

		return ToolResult::json([
			'ok'       => true,
			'element'  => $element,
			'count'    => \count($styles),
			'schema_field_count' => $schema['field_count'],
			'styles'   => $styles,
			'warning'  => $this->warning($styles),
			'note'     => 'Every stored value is a STRING. Checkbox and radio fields hold "0" or "1" and '
				. 'these templates compare them with == against \'1\'. An orphaned key is harmless at '
				. 'runtime — nothing reads it — but it is a reliable fingerprint of a template that has '
				. 'been through a version bump that renamed or dropped a field, and it is worth clearing '
				. 'so the next audit is quiet.',
		]);
	}

	/**
	 * @param array<string,mixed>               $params
	 * @param array<string,array<string,mixed>> $fields
	 * @return array<int,array<string,mixed>>
	 */
	private function annotate(array $params, array $fields): array
	{
		$out = [];

		foreach ($params as $name => $value) {
			$name   = (string) $name;
			$field  = $fields[$name] ?? null;
			$scalar = \is_scalar($value) ? (string) $value : null;

			if ($field === null) {
				$out[] = [
					'name'   => $name,
					'value'  => $scalar,
					'status' => 'orphaned',
					'note'   => 'No <field name="' . $name . '"> in this template\'s <config>. Nothing reads '
						. 'this key.',
				];

				continue;
			}

			$status = 'set';
			$note   = null;

			if (\in_array($field['type'], self::OPTION_TYPES, true) && $field['options'] !== []) {
				$legal = array_column($field['options'], 'value');

				if ($scalar === null || !\in_array($scalar, $legal, true)) {
					$status = 'invalid';
					$note   = 'Stored value is not one of the legal options (' . implode(', ', $legal)
						. '). The template will fall through whatever switch or comparison reads it, which '
						. 'usually means the default branch.';
				}
			}

			if ($scalar !== null && $field['default'] !== null && $scalar === $field['default']) {
				$note = trim(($note ?? '') . ' Value equals the manifest <default>.');
			}

			$out[] = [
				'name'     => $name,
				'value'    => $scalar,
				'status'   => $status,
				'type'     => $field['type'],
				'label'    => $field['label'],
				'default'  => $field['default'],
				'fieldset' => $field['fieldset'],
				'options'  => $field['options'] === [] ? null : array_column($field['options'], 'value'),
				'note'     => $note === null ? null : trim($note),
			];
		}

		usort($out, static fn (array $a, array $b): int => strcmp((string) $a['name'], (string) $b['name']));

		return $out;
	}

	/** @param array<int,array<string,mixed>> $styles */
	private function warning(array $styles): ?string
	{
		$orphans = 0;
		$invalid = 0;

		foreach ($styles as $style) {
			$orphans += (int) $style['summary']['orphaned'];
			$invalid += (int) $style['summary']['invalid_values'];
		}

		if ($orphans === 0 && $invalid === 0) {
			return null;
		}

		$parts = [];

		if ($orphans > 0) {
			$parts[] = $orphans . ' stored key(s) have no matching field in the installed <config>. That is '
				. 'the signature of a template that has been updated across a version that renamed or '
				. 'removed fields — the values are inert.';
		}

		if ($invalid > 0) {
			$parts[] = $invalid . ' stored value(s) are not legal options for their field any more, so the '
				. 'template is silently falling back to default behaviour for those settings.';
		}

		return implode(' ', $parts);
	}

	/** @return array<string,mixed>|null */
	private function loadStyleById(int $id): ?array
	{
		$query = $this->db->getQuery(true)
			->select('*')
			->from($this->db->quoteName('#__template_styles'))
			->where($this->db->quoteName('id') . ' = ' . $id);

		$row = $this->db->setQuery($query)->loadAssoc();

		return $row ?: null;
	}
}
