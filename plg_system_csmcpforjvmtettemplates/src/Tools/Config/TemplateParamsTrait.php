<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Config;

\defined('_JEXEC') or die;

/**
 * Parsing `<config>` out of templateDetails.xml, and the read-modify-write
 * rules for `#__template_styles.params`.
 *
 * ---------------------------------------------------------------------------
 * THE SCHEMA IS REAL, BUT IT IS PER-TEMPLATE
 * ---------------------------------------------------------------------------
 *
 * There genuinely is a house schema: 86 field names were common to all eight
 * templates sampled, and a Crystal 5.0.2 -> 6.1.3.1 major bump kept 164 of 165
 * field names. But the totals range from 139 fields (Explore) to 375
 * (Dynamic), so a hardcoded allowlist would reject perfectly valid keys on
 * half the fleet. Every validation here therefore reads the INSTALLED
 * template's own `<config>` and validates against that.
 *
 * That validation is the entire reason this exists rather than deferring to
 * core cs-mcp-for-j's update_template_style, whose merge is correct
 * (`UpdateTemplateStyleTool.php:87-101` decodes, patches key by key, deletes
 * on null and re-encodes through Joomla\Registry\Registry) but blind — it will
 * happily write a key the template has never heard of.
 *
 * ---------------------------------------------------------------------------
 * EVERYTHING IS A STRING
 * ---------------------------------------------------------------------------
 *
 * The params blob is a flat JSON object of strings. Radio and checkbox fields
 * store "0" / "1" as strings, and the templates' own PHP compares them with
 * `==` against '1'. Writing a real JSON boolean produces a value that looks
 * right in the database and silently mis-renders. `vmtetCoerceParamValue()`
 * casts every scalar to string on the way in; anything non-scalar is refused
 * rather than serialised into something the template cannot read.
 *
 * ---------------------------------------------------------------------------
 * WHOLE-BLOB WRITES ONLY
 * ---------------------------------------------------------------------------
 *
 * `params` is one JSON column. There is no partial write. Every setter here
 * decodes the whole blob, applies the patch in memory, and re-encodes the
 * whole blob. A failure at any point leaves the stored blob untouched.
 */
trait TemplateParamsTrait
{
	/**
	 * Field types that carry a closed option list, so a value can be checked
	 * against it. Observed type census across Crystal + QStore: 229 text,
	 * 93 list, 80 radio, 39 spacer, 32 checkbox, 20 color, 18 media,
	 * 16 textarea, plus a handful of text/css, text/javascript, template and
	 * menu. All simple scalars — no subforms, no repeatables.
	 */
	protected const OPTION_TYPES = ['list', 'radio'];

	/** Types that are layout furniture, not storage. Never settable. */
	protected const NON_STORAGE_TYPES = ['spacer', 'note'];

	/**
	 * Parse a template's `<config>` into fieldsets and fields.
	 *
	 * @return array{fieldsets:array<int,array<string,mixed>>, fields:array<string,array<string,mixed>>, field_count:int, fieldset_count:int}
	 */
	protected function vmtetParseConfigSchema(\SimpleXMLElement $xml): array
	{
		$fieldsets = [];
		$fields    = [];

		if (!isset($xml->config->fields)) {
			return ['fieldsets' => [], 'fields' => [], 'field_count' => 0, 'fieldset_count' => 0];
		}

		foreach ($xml->config->fields as $fieldsGroup) {
			foreach ($fieldsGroup->fieldset as $fieldset) {
				$fieldsetName = trim((string) $fieldset['name']);
				$names        = [];

				// xpath rather than a child loop: a few manifests nest fields
				// one level deeper inside a <fields> element of their own.
				foreach (($fieldset->xpath('.//field') ?: []) as $field) {
					$parsed = $this->vmtetParseConfigField($field, $fieldsetName);

					if ($parsed['name'] === '') {
						continue;
					}

					$names[] = $parsed['name'];

					// First definition wins. A duplicate name across fieldsets
					// is recorded so a schema dump can flag it rather than
					// pretending the later one does not exist.
					if (isset($fields[$parsed['name']])) {
						$fields[$parsed['name']]['duplicate_in'][] = $fieldsetName;
						continue;
					}

					$fields[$parsed['name']] = $parsed;
				}

				$fieldsets[] = [
					'name'        => $fieldsetName,
					'label'       => trim((string) $fieldset['label']),
					'field_count' => \count($names),
					'field_names' => $names,
				];
			}
		}

		return [
			'fieldsets'      => $fieldsets,
			'fields'         => $fields,
			'field_count'    => \count($fields),
			'fieldset_count' => \count($fieldsets),
		];
	}

	/** @return array<string,mixed> */
	private function vmtetParseConfigField(\SimpleXMLElement $field, string $fieldsetName): array
	{
		$type    = strtolower(trim((string) $field['type']));
		$options = [];

		foreach ($field->option as $option) {
			$options[] = [
				'value' => (string) $option['value'],
				'label' => trim((string) $option),
			];
		}

		return [
			'name'         => trim((string) $field['name']),
			'type'         => $type === '' ? 'text' : $type,
			'label'        => trim((string) $field['label']),
			'default'      => isset($field['default']) ? (string) $field['default'] : null,
			'fieldset'     => $fieldsetName,
			'options'      => $options,
			'settable'     => !\in_array($type, self::NON_STORAGE_TYPES, true) && trim((string) $field['name']) !== '',
			'duplicate_in' => [],
		];
	}

	/**
	 * Decode `#__template_styles.params`.
	 *
	 * A style row created by hand or by a broken installer can hold an empty
	 * string or a JSON array rather than an object; both decode to something
	 * that is not a usable map, so they are normalised to an empty map and the
	 * caller is told via `vmtetParamsDecodeNote()`.
	 *
	 * @return array<string,mixed>
	 */
	protected function vmtetDecodeParams(?string $raw): array
	{
		$raw = trim((string) $raw);

		if ($raw === '') {
			return [];
		}

		$decoded = json_decode($raw, true);

		if (!\is_array($decoded)) {
			return [];
		}

		// A JSON array decodes to a list with integer keys; treat that as empty
		// rather than producing params named "0", "1", "2".
		if ($decoded !== [] && array_is_list($decoded)) {
			return [];
		}

		return $decoded;
	}

	protected function vmtetParamsDecodeNote(?string $raw): ?string
	{
		$raw = trim((string) $raw);

		if ($raw === '' || $raw === '{}') {
			return 'This style has never had its template options saved, so params is empty. Every field '
				. 'falls back to the <default> in templateDetails.xml.';
		}

		$decoded = json_decode($raw, true);

		if (!\is_array($decoded)) {
			return 'params does not contain a JSON object (' . json_last_error_msg() . '). It has been '
				. 'treated as empty for reading. A write would replace it wholesale — check the stored '
				. 'value by hand before setting anything.';
		}

		if ($decoded !== [] && array_is_list($decoded)) {
			return 'params contains a JSON ARRAY, not an object. Joomla expects an object of name => value. '
				. 'It has been treated as empty for reading.';
		}

		return null;
	}

	/**
	 * Coerce a patch value to what the params blob actually stores.
	 *
	 * @return array{ok:bool, value:string|null, error:string|null}
	 */
	protected function vmtetCoerceParamValue(mixed $value): array
	{
		if ($value === null) {
			// null is the delete sentinel, handled by the caller.
			return ['ok' => true, 'value' => null, 'error' => null];
		}

		if (\is_bool($value)) {
			return ['ok' => true, 'value' => $value ? '1' : '0', 'error' => null];
		}

		if (\is_int($value) || \is_float($value)) {
			return ['ok' => true, 'value' => (string) $value, 'error' => null];
		}

		if (\is_string($value)) {
			return ['ok' => true, 'value' => $value, 'error' => null];
		}

		return [
			'ok'    => false,
			'value' => null,
			'error' => 'value must be a string, number, boolean or null. Arrays and objects are refused: '
				. 'the params blob is a flat map of strings and every field in these templates is a simple '
				. 'scalar, so a nested value would be stored as something the template\'s PHP cannot read.',
		];
	}

	/**
	 * Validate a patch against a parsed schema.
	 *
	 * @param array<string,mixed>                     $patch
	 * @param array<string,array<string,mixed>>       $schemaFields
	 * @return array{errors:array<int,string>, warnings:array<int,string>, resolved:array<string,string|null>}
	 */
	protected function vmtetValidateParamPatch(array $patch, array $schemaFields): array
	{
		$errors   = [];
		$warnings = [];
		$resolved = [];

		foreach ($patch as $key => $raw) {
			$key = (string) $key;

			if (!isset($schemaFields[$key])) {
				$errors[] = sprintf(
					'"%s" is not a field in this template\'s <config>. Refusing rather than writing a key '
						. 'the template will never read. Run get_vmtet_template_schema for the %d field '
						. 'names it does accept.',
					$key,
					\count($schemaFields)
				);
				continue;
			}

			$field = $schemaFields[$key];

			if (!$field['settable']) {
				$errors[] = sprintf(
					'"%s" is a <field type="%s"> — layout furniture, not a stored value. Setting it would '
						. 'add a key nothing reads.',
					$key,
					$field['type']
				);
				continue;
			}

			$coerced = $this->vmtetCoerceParamValue($raw);

			if (!$coerced['ok']) {
				$errors[] = sprintf('"%s": %s', $key, (string) $coerced['error']);
				continue;
			}

			$value = $coerced['value'];

			if ($value !== null && \in_array($field['type'], self::OPTION_TYPES, true) && $field['options'] !== []) {
				$legal = array_column($field['options'], 'value');

				if (!\in_array($value, $legal, true)) {
					$errors[] = sprintf(
						'"%s" = "%s" is not one of the %d legal options for this <field type="%s">: %s.',
						$key,
						$value,
						\count($legal),
						$field['type'],
						implode(', ', array_map(static fn ($v) => '"' . $v . '"', $legal))
					);
					continue;
				}
			}

			if ($value !== null && $field['type'] === 'checkbox' && !\in_array($value, ['0', '1'], true)) {
				$warnings[] = sprintf(
					'"%s" is a checkbox and these templates compare it with == against \'1\'. "%s" is '
						. 'neither "0" nor "1", so the template will treat it as falsy.',
					$key,
					$value
				);
			}

			if ($value !== null && \is_bool($raw)) {
				$warnings[] = sprintf(
					'"%s" was given as a JSON boolean and has been stored as the string "%s". The params '
						. 'blob holds strings only; a real boolean would silently mis-render.',
					$key,
					$value
				);
			}

			$resolved[$key] = $value;
		}

		return ['errors' => $errors, 'warnings' => $warnings, 'resolved' => $resolved];
	}

	/**
	 * Apply a validated patch to the decoded blob and report what changed.
	 *
	 * A null value deletes the key, matching core's convention. Deleting a key
	 * that is not present is a no-op, not an error.
	 *
	 * @param array<string,mixed>       $existing
	 * @param array<string,string|null> $resolved
	 * @return array{params:array<string,mixed>, changes:array<int,array<string,mixed>>}
	 */
	protected function vmtetApplyParamPatch(array $existing, array $resolved): array
	{
		$params  = $existing;
		$changes = [];

		foreach ($resolved as $key => $value) {
			$had      = \array_key_exists($key, $params);
			$previous = $had ? $params[$key] : null;

			if ($value === null) {
				if ($had) {
					unset($params[$key]);
				}

				$changes[] = [
					'name'     => $key,
					'action'   => $had ? 'deleted' : 'no_change',
					'previous' => $had ? (string) $previous : null,
					'new'      => null,
				];

				continue;
			}

			if ($had && (string) $previous === $value) {
				$changes[] = [
					'name'     => $key,
					'action'   => 'no_change',
					'previous' => (string) $previous,
					'new'      => $value,
				];

				continue;
			}

			$params[$key] = $value;

			$changes[] = [
				'name'     => $key,
				'action'   => $had ? 'updated' : 'added',
				'previous' => $had ? (string) $previous : null,
				'new'      => $value,
			];
		}

		return ['params' => $params, 'changes' => $changes];
	}

	/**
	 * Encode the whole blob back for storage.
	 *
	 * Slashes are left unescaped because these params hold URLs and CSS paths
	 * and Joomla's own Registry writes them that way; escaping them would
	 * produce a diff on every save even when nothing changed.
	 */
	protected function vmtetEncodeParams(array $params): string
	{
		return (string) json_encode($params, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
	}

	/**
	 * Compare stored params against the schema.
	 *
	 * @param array<string,mixed>               $params
	 * @param array<string,array<string,mixed>> $schemaFields
	 * @return array{orphaned:array<int,string>, never_saved:array<int,string>, illegal_values:array<int,string>}
	 */
	protected function vmtetAuditParams(array $params, array $schemaFields): array
	{
		$orphaned   = [];
		$illegal    = [];
		$neverSaved = [];

		foreach ($params as $key => $value) {
			$key = (string) $key;

			if (!isset($schemaFields[$key])) {
				$orphaned[] = $key;
				continue;
			}

			$field = $schemaFields[$key];

			if (!\in_array($field['type'], self::OPTION_TYPES, true) || $field['options'] === []) {
				continue;
			}

			$legal = array_column($field['options'], 'value');

			if (!\is_scalar($value) || \in_array((string) $value, $legal, true)) {
				continue;
			}

			$illegal[] = sprintf('%s = "%s" (legal: %s)', $key, (string) $value, implode(', ', $legal));
		}

		foreach ($schemaFields as $name => $field) {
			if ($field['settable'] && !\array_key_exists($name, $params)) {
				$neverSaved[] = (string) $name;
			}
		}

		sort($orphaned);
		sort($neverSaved);
		sort($illegal);

		return [
			'orphaned'       => $orphaned,
			'never_saved'    => $neverSaved,
			'illegal_values' => $illegal,
		];
	}
}
