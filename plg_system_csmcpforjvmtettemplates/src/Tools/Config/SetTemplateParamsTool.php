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
 * Set template style params, validated against the template's own `<config>`.
 *
 * The validation is the whole point. Core cs-mcp-for-j's update_template_style
 * merges correctly — `UpdateTemplateStyleTool.php:87-101` decodes the existing
 * JSON, patches key by key, deletes on null and re-encodes through
 * Joomla\Registry\Registry — but it merges BLIND. Write "sitenamecolour"
 * instead of "sitenamecolor" and it stores the typo happily; nothing reads it,
 * nothing errors, and the setting appears not to work for reasons nobody can
 * see. This tool refuses the whole call in that situation.
 *
 * Two further rules, both learned the hard way:
 *
 *   - Everything is coerced to string. The blob holds strings; a JSON boolean
 *     `true` is not `'1'` and the templates compare with == against '1'.
 *   - Whole-blob writes only. `params` is one JSON column, so there is no
 *     partial write to get wrong. If validation fails, nothing is written at
 *     all — the call is refused rather than half-applied.
 */
final class SetTemplateParamsTool extends AbstractTool
{
	use VmtetBootTrait;
	use TemplateParamsTrait;
	use SettingsTransferTrait;

	public function getName(): string { return 'set_vmtet_template_params'; }

	public function getDescription(): string
	{
		return 'Set one or more template options on a VMT/ET template style, validating every key and '
			. 'value against that template\'s own <config> in templateDetails.xml before writing anything. '
			. 'THIS IS THE DIFFERENCE FROM core cs-mcp-for-j\'s update_template_style: that tool merges '
			. 'blind, so a mistyped field name is stored as a key nothing reads and the setting silently '
			. 'appears not to work. This one refuses the entire call if any key is not a real field, if a '
			. 'list or radio value is not one of the field\'s legal options, or if a value is an array or '
			. 'object. Nothing is written unless everything validates. '
			. 'Pass params as an object of name => value. A null value DELETES that key. All scalars are '
			. 'coerced to string, because #__template_styles.params is a flat map of strings and these '
			. 'templates compare checkbox and radio values with == against \'1\' — writing a real JSON '
			. 'boolean produces a value that looks right in the database and silently mis-renders. '
			. 'The whole params blob is read, patched in memory and written back as one value; there is no '
			. 'partial write. Set dry_run:true to see exactly what would change without writing. '
			. 'Get the legal field names from get_vmtet_template_schema.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['style_id', 'params'],
			'properties' => [
				'style_id' => [
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Row id from #__template_styles. Get it from list_vmtet_templates or '
						. 'get_vmtet_template_style.',
				],
				'params' => [
					'type'        => 'object',
					'description' => 'Object of field name => value. Values may be string, number or '
						. 'boolean (all stored as strings), or null to delete the key. Every name must be a '
						. 'real <field> in this template\'s <config>.',
				],
				'dry_run' => [
					'type'        => 'boolean',
					'description' => 'Validate and report the changes without writing. Default false.',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	// destructiveHint: it overwrites (and with null, deletes) stored option values.
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->vmtetRequire($actor, 'core.edit');

		$styleId = $this->requirePositiveInt($arguments, 'style_id');
		$patch   = $arguments['params'] ?? null;

		if (!\is_array($patch)) {
			return ToolResult::error('params must be an object of field name => value.');
		}

		if ($patch === []) {
			return ToolResult::error('params is empty — nothing to do.');
		}

		if (array_is_list($patch)) {
			return ToolResult::error(
				'params was given as an array. It must be an OBJECT of field name => value, e.g. '
				. '{"sitenamecolor": "#ffffff", "usedropdown": "1"}.'
			);
		}

		$row = $this->loadStyle($styleId);

		if ($row === null) {
			return ToolResult::error('No row in #__template_styles with id ' . $styleId . '.');
		}

		$element = (string) $row['template'];

		if (($refusal = $this->vmtetRequireVendorTemplate($element)) !== null) {
			return $refusal;
		}

		$xml = $this->vmtetLoadXml($this->vmtetManifestPath($element));

		if ($xml === null) {
			return ToolResult::error(
				'templates/' . $element . '/templateDetails.xml is missing or malformed, so there is no '
				. 'schema to validate against. Refusing to write params blind — that is precisely what '
				. 'this tool exists to avoid.'
			);
		}

		$schema = $this->vmtetParseConfigSchema($xml);

		if ($schema['field_count'] === 0) {
			return ToolResult::error(
				'templates/' . $element . ' declares no <config> fields, so there is nothing valid to set. '
				. 'A VMT/ET template with no config block usually means a truncated manifest.'
			);
		}

		$validation = $this->vmtetValidateParamPatch($patch, $schema['fields']);

		if ($validation['errors'] !== []) {
			return ToolResult::json([
				'ok'      => false,
				'error'   => 'Refused: ' . \count($validation['errors']) . ' of ' . \count($patch)
					. ' key(s) failed validation against templates/' . $element
					. '/templateDetails.xml. Nothing was written.',
				'errors'  => $validation['errors'],
				'element' => $element,
				'style_id' => $styleId,
				'schema_field_count' => $schema['field_count'],
				'why_refused_wholesale' => 'params is a single JSON column, so applying the valid half '
					. 'would leave the style in a state neither the caller nor the next reader asked for. '
					. 'Fix the names and call again.',
				'hint'    => 'Run get_vmtet_template_schema with names_only:true for the exact field names '
					. 'this template accepts.',
			], true);
		}

		// Joomla's style form strips HTML from every field without filter="raw". This write
		// skips that form, so refuse HTML there instead. Super Users are not limited.
		if (!$actor->authorise('core.admin')) {
			foreach ($validation['resolved'] as $name => $value) {
				$field = $xml->xpath('//config//field[@name="' . str_replace('"', '', (string) $name) . '"]');

				if (strtolower((string) ($field[0]['filter'] ?? '')) !== 'raw'
					&& \is_string($value) && strip_tags($value) !== $value) {
					return ToolResult::error(
						'Refused: ' . $name . ' holds HTML, which Joomla\'s template style form strips from this field. '
						. 'Send plain text. Nothing was written.'
					);
				}
			}
		}

		$rawParams = (string) ($row['params'] ?? '');
		$existing  = $this->vmtetDecodeParams($rawParams);
		$decodeNote = $this->vmtetParamsDecodeNote($rawParams);

		$applied = $this->vmtetApplyParamPatch($existing, $validation['resolved']);
		$encoded = $this->vmtetEncodeParams($applied['params']);

		$effective = array_values(array_filter(
			$applied['changes'],
			static fn (array $c): bool => $c['action'] !== 'no_change'
		));

		$dryRun = (bool) ($arguments['dry_run'] ?? false);

		$cacheCleared = null;
		$logged       = null;

		if (!$dryRun && $effective !== []) {
			$this->writeParams($styleId, $encoded);
			$logged = $this->vmtetLogStyleSave($styleId, (string) ($row['title'] ?? ''), $actor);

			// Joomla's own style Save clears these; with caching on, the site
			// would otherwise keep the old params until the cache expired.
			$cacheCleared = $this->vmtetClearTemplateCaches();
		}

		return ToolResult::json([
			'ok'                 => true,
			'dry_run'            => $dryRun,
			'written'            => !$dryRun && $effective !== [],
			'element'            => $element,
			'style_id'           => $styleId,
			'style_title'        => (string) ($row['title'] ?? ''),
			'is_site_default'    => (string) ($row['home'] ?? '0') === '1',
			'changes'            => $applied['changes'],
			'changed_count'      => \count($effective),
			'unchanged_count'    => \count($applied['changes']) - \count($effective),
			'keys_before'        => \count($existing),
			'keys_after'         => \count($applied['params']),
			'params_bytes_before' => \strlen($rawParams),
			'params_bytes_after' => \strlen($encoded),
			'warnings'           => $validation['warnings'],
			'decode_note'        => $decodeNote,
			'cache_cleared'      => $cacheCleared,
			'action_logged'      => $logged,
			'takes_effect'       => $dryRun ? 'nothing_written' : 'immediately',
			'takes_effect_note'  => $dryRun
				? 'dry_run was set, so the database was not touched.'
				: 'Template params are read on every page render, so this is live now. Joomla\'s template '
					. 'caches were cleared, as its own Save does. Clear a page cache (System - Page Cache, a CDN) '
					. 'if the site runs one — the setting has changed but a cached page has not.',
			'note'               => 'The whole params blob was rewritten as one value; that is the only way '
				. 'to write a JSON column safely. Values are stored as strings — see the changes list for '
				. 'exactly what went in.',
			'editor_note'        => 'Joomla\'s own Template Styles editor writes the same column from its '
				. 'rendered form. If someone opens this style in the admin and saves it, every field on '
				. 'the form is written from the form\'s state, so a key this tool added that has no form '
				. 'control (there should be none, since every key was validated against <config>) would be '
				. 'dropped.',
		]);
	}

	private function writeParams(int $styleId, string $encoded): void
	{
		$query = $this->db->getQuery(true)
			->update($this->db->quoteName('#__template_styles'))
			->set($this->db->quoteName('params') . ' = ' . $this->db->quote($encoded))
			->where($this->db->quoteName('id') . ' = ' . $styleId);

		$this->db->setQuery($query)->execute();
	}

	/** @return array<string,mixed>|null */
	private function loadStyle(int $id): ?array
	{
		$query = $this->db->getQuery(true)
			->select('*')
			->from($this->db->quoteName('#__template_styles'))
			->where($this->db->quoteName('id') . ' = ' . $id);

		$row = $this->db->setQuery($query)->loadAssoc();

		return $row ?: null;
	}
}
