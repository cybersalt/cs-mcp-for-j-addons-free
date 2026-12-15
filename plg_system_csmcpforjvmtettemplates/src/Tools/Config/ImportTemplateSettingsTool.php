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
 * The template's "Import settings" box, through MCP.
 *
 * Takes a settings file (an export from a style of the same template, made in
 * the tab or with export_vmtet_template_settings, or a "Download these
 * settings" file from the template's demo) and checks it exactly as the tab
 * does: right template, known settings, only values the field offers, never
 * text, code or pictures. A dry run (the default) returns the Now -> After
 * table and the not-imported list with reasons. With dry_run:false it saves
 * ONLY the settings that change, into that one style's params, and touches
 * nothing else.
 *
 * The tab saves through Joomla's own Save, which needs Edit permission on
 * Templates; this needs the same (core.edit on com_templates).
 */
final class ImportTemplateSettingsTool extends AbstractTool
{
	use VmtetBootTrait;
	use TemplateParamsTrait;
	use SettingsTransferTrait;

	/** writeSettings(): the stored params already are the result. */
	private const SAVE_SAME = "\0same";

	public function getName(): string { return 'import_vmtet_template_settings'; }

	public function getDescription(): string
	{
		return 'Import a template settings file into a VMT/ET template style: the same checks and result as the '
			. '"Import settings" box on the style\'s Export / Import Settings tab. The file is the JSON that '
			. 'export_vmtet_template_settings returns as `file` (or the tab\'s Export settings button, or the '
			. 'template demo\'s "Download these settings"): {type:"cs-template-settings", formatVersion:1, '
			. 'template, settings{name:value}, ...}. Pass it as `file` (an object) or `file_json` (the file\'s text). '
			. 'Refused outright: not a settings file, or a file made for another template. Then each setting is '
			. 'checked against this template\'s templateDetails.xml: only list/radio choices the field offers, '
			. 'on/off switches, colours (#rrggbb / #rrggbbaa) and plain numbers in the setting\'s unit are taken. '
			. 'Text fields, links, IDs, code (custom CSS, head/footer code), pictures, hidden fields, '
			. 'multi-selects, settings this template doesn\'t have and values it doesn\'t offer are never '
			. 'imported; each is listed in not_imported with the reason. '
			. 'dry_run defaults to TRUE: it returns the Now -> After table (changes) and writes nothing. Call '
			. 'again with dry_run:false to save: only the settings that change are written into that style\'s '
			. 'params (read-modify-write of the stored params; every other setting is left exactly as it was), '
			. 'and Joomla\'s template caches are cleared as its own Save does. '
			. 'Needs Edit permission on Templates, as the style edit screen does. Works on every VMT/ET template, '
			. 'whether or not its installed copy has the Export / Import Settings tab.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['style_id'],
			'properties' => [
				'style_id' => [
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Row id from #__template_styles of the style to import into.',
				],
				'file' => [
					'type'        => 'object',
					'description' => 'The settings file as a JSON object, e.g. the `file` that '
						. 'export_vmtet_template_settings returned. Give file or file_json, not both.',
				],
				'file_json' => [
					'type'        => 'string',
					'description' => 'The settings file\'s text (a JSON document, at most 200000 bytes). Give file or '
						. 'file_json, not both.',
				],
				'dry_run' => [
					'type'        => 'boolean',
					'description' => 'Default true: show what would change and write nothing. Set false to save.',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	// destructiveHint: it overwrites existing setting values (dry_run is the default, but clients should still confirm).
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments, 'Nothing was imported.');
		$this->vmtetRequire($actor, 'core.edit');

		$styleId = $this->requirePositiveInt($arguments, 'style_id');
		$dryRun  = !\array_key_exists('dry_run', $arguments) || $arguments['dry_run'] !== false;

		if (\array_key_exists('dry_run', $arguments) && !\is_bool($arguments['dry_run'])) {
			return ToolResult::error('dry_run must be true or false. Nothing was imported.');
		}

		// ---- The file ----
		$hasFile = \array_key_exists('file', $arguments) && $arguments['file'] !== null;
		$hasJson = \array_key_exists('file_json', $arguments) && $arguments['file_json'] !== null;

		if ($hasFile === $hasJson) {
			return ToolResult::error('Give the settings file as file (an object) or as file_json (its text), one of the two. Nothing was imported.');
		}

		if ($hasJson) {
			if (!\is_string($arguments['file_json'])) {
				return ToolResult::error('file_json must be the file\'s text. Nothing was imported.');
			}

			if (\strlen($arguments['file_json']) > self::SETTINGS_FILE_MAX_BYTES) {
				return ToolResult::error('That file is too big to be a template settings file. Nothing was imported.');
			}

			try {
				// Decoded as objects first, so {"settings": {"0": …}} (an object, which the tab takes)
				// can be told apart from a JSON list, then as arrays for the checks below.
				$object = json_decode($arguments['file_json'], false, 32, \JSON_THROW_ON_ERROR);
				$file   = json_decode($arguments['file_json'], true, 32, \JSON_THROW_ON_ERROR);

				if (!$object instanceof \stdClass || !isset($object->settings) || !$object->settings instanceof \stdClass) {
					$file = null;
				}
			} catch (\JsonException) {
				$file = null;
			}
		} else {
			$file = $arguments['file'];

			try {
				$size = \is_array($file) ? \strlen(json_encode($file, \JSON_THROW_ON_ERROR)) : 0;
			} catch (\JsonException) {
				$size = \PHP_INT_MAX;
			}

			if ($size > self::SETTINGS_FILE_MAX_BYTES) {
				return ToolResult::error('That file is too big (or not valid JSON) to be a template settings file. Nothing was imported.');
			}
		}

		// ---- The style ----
		$row = $this->vmtetLoadStyleRow($styleId);

		if ($row === null) {
			return ToolResult::error('No row in #__template_styles with id ' . $styleId . '. Nothing was imported.');
		}

		if ((int) ($row['client_id'] ?? 0) !== 0) {
			return ToolResult::error('Style ' . $styleId . ' is an administrator template style. VMT and ET templates are site templates. Nothing was imported.');
		}

		$element = (string) $row['template'];

		if (($refusal = $this->vmtetRequireVendorTemplate($element)) !== null) {
			return $refusal;
		}

		// Joomla 4-6 template styles have no check-out columns; honour them if a site has them.
		$checkedOut = (int) ($row['checked_out'] ?? 0);

		if ($checkedOut > 0 && $checkedOut !== (int) $actor->id) {
			return ToolResult::error('Style ' . $styleId . ' is checked out by another user (id ' . $checkedOut . '). '
				. 'Joomla doesn\'t let anyone else save it until it is checked in. Nothing was imported.');
		}

		$xml = $this->vmtetLoadXml($this->vmtetManifestPath($element));

		if ($xml === null) {
			return ToolResult::error('templates/' . $element . '/templateDetails.xml is missing or malformed, so the template\'s '
				. 'settings rules can\'t be read. Nothing was imported.');
		}

		$name    = ucfirst(trim((string) $xml->name) !== '' ? trim((string) $xml->name) : $element);
		$version = trim((string) $xml->version);

		// ---- The tab's checks, in the tab's order ----
		if (!\is_array($file) || ($file['type'] ?? null) !== 'cs-template-settings'
			|| !\array_key_exists('settings', $file) || !\is_array($file['settings'])
			|| ($hasFile && $file['settings'] !== [] && array_is_list($file['settings']))) {
			return ToolResult::json([
				'ok'       => false,
				'error'    => 'This is not a template settings file. Use a file made with "Export settings" on a style of the '
					. $name . ' template (export_vmtet_template_settings, or the style\'s Export / Import Settings tab), or '
					. 'with "Download these settings" in the Preview template options tab on the ' . $name . ' demo. '
					. 'Nothing was imported.',
				'style_id' => $styleId,
				'template' => $element,
			], true);
		}

		$exported = ($file['origin'] ?? null) === 'export';

		if (($file['template'] ?? null) !== $element) {
			$for = $this->vmtetSafeEcho($file['templateName'] ?? ($file['template'] ?? ''));

			return ToolResult::json([
				'ok'       => false,
				'error'    => 'This file was made for the ' . ($for !== '' ? $for : 'another') . ' template, so it can\'t be '
					. 'imported into ' . $name . '. ' . ($exported
						? 'Use a file exported from the ' . $name . ' template instead.'
						: 'Download the settings from the ' . $name . ' demo instead.') . ' Nothing was imported.',
				'style_id' => $styleId,
				'template' => $element,
				'file_template' => $this->vmtetSafeEcho($file['template'] ?? ''),
			], true);
		}

		$allow  = $this->vmtetSettingsRules($xml, $element);
		$raw    = (string) ($row['params'] ?? '');
		$params = $this->vmtetDecodeParams($raw);

		$take        = [];
		$notImported = [];
		$unknown     = [];

		foreach ($file['settings'] as $key => $value) {
			$key  = (string) $key;
			$why  = $this->vmtetSettingWhyNot($key, $value, $allow['rules'], $allow['fields']);
			$rule = $allow['rules'][$key] ?? null;

			if ($why === '' && $this->vmtetSettingNow($key, $params, $rule) === null) {
				$why = 'its stored value on this style is not a plain value';
			}

			if ($why !== '' && !isset($allow['fields'][$key])) {
				// Not a field of this template: the name is the file's text, not the
				// template's, so only a count and a few tidy names go back.
				$unknown[] = $key;
				continue;
			}

			if ($why !== '') {
				$notImported[] = ['name' => $key, 'label' => $rule['label'] ?? null, 'reason' => $why];
				continue;
			}

			$value = $this->vmtetSettingString($value);

			// A switch is on (its own value) or off (empty), whatever "off" the file used.
			$take[$key] = $rule['type'] === 'check' ? ($value === $rule['on'] ? (string) $rule['on'] : '') : $value;
		}

		if ($unknown !== []) {
			$shown = array_slice(array_values(array_filter(
				$unknown,
				static fn (string $k): bool => preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $k) === 1
			)), 0, 10);

			$notImported[] = [
				'name'   => \count($unknown) . ' setting' . (\count($unknown) === 1 ? '' : 's') . ' this template doesn\'t have'
					. ($shown !== [] ? ': ' . implode(', ', $shown) . (\count($unknown) > \count($shown) ? ', …' : '') : ''),
				'label'  => null,
				'reason' => 'not a setting of this template',
			];
		}

		$from = $exported
			? 'Exported from the style "' . $this->vmtetSafeEcho($file['styleTitle'] ?? '?') . '"'
				. ($this->fileDate($file['created'] ?? null) !== '' ? ' on ' . $this->fileDate($file['created'] ?? null) : '') . '.'
			: 'From the ' . $name . ' demo.';

		$fileVersion = \is_scalar($file['templateVersion'] ?? null) ? (string) $file['templateVersion'] : '';
		$versionNote = $fileVersion !== '' && $version !== '' && $fileVersion !== $version
			? 'The file was made with version ' . $this->vmtetSafeEcho($fileVersion) . ' of the template; this site has ' . $version . '.'
			: null;

		$changes = [];

		foreach ($take as $key => $after) {
			$rule = $allow['rules'][$key];
			$now  = (string) $this->vmtetSettingNow($key, $params, $rule);

			if ($now === $after) {
				continue;
			}

			$shown = static fn (string $v): string => $rule['type'] === 'check' ? ($v === (string) $rule['on'] ? 'On' : 'Off') : $v;

			$changes[$key] = [
				'name'        => $key,
				'label'       => $rule['label'],
				'group'       => $rule['group'],
				'type'        => $rule['type'],
				'now'         => $shown($now),
				'after'       => $shown($after),
				'now_stored'  => \array_key_exists($key, $params) && \is_scalar($params[$key]) ? (string) $params[$key] : null,
				'after_stored' => $rule['type'] === 'check' ? $this->vmtetSwitchStoreValue($after !== '', $rule) : $after,
			];
		}

		$base = [
			'style_id'        => $styleId,
			'style_title'     => (string) ($row['title'] ?? ''),
			'is_site_default' => (string) ($row['home'] ?? '0') === '1',
			'template'        => $element,
			'from'            => $from,
			'version_note'    => $versionNote,
			'importable'      => \count($take),
			'already_same'    => \count($take) - \count($changes),
			'not_imported'    => $notImported,
		];

		if ($take === []) {
			return ToolResult::json(['ok' => false, 'dry_run' => $dryRun, 'written' => false,
				'error' => $from . ' Nothing in this file can be imported into ' . $name . '. Nothing was imported.',
				'changes' => []] + $base, true);
		}

		if ($changes === []) {
			return ToolResult::json(['ok' => true, 'dry_run' => $dryRun, 'written' => false,
				'summary' => $from . ' This style already has every setting in the file. Nothing to change.',
				'changes' => []] + $base);
		}

		$summary = $from . ' ' . \count($changes) . ' setting' . (\count($changes) === 1 ? '' : 's')
			. ($dryRun ? ' will change' : ' changed')
			. (\count($take) > \count($changes) ? ' (' . (\count($take) - \count($changes)) . ' already the same)' : '') . '.'
			. ($versionNote !== null ? ' ' . $versionNote : '');

		if ($dryRun) {
			return ToolResult::json(['ok' => true, 'dry_run' => true, 'written' => false,
				'summary' => $summary . ' Nothing is saved until you call again with dry_run:false.',
				'changes' => array_values($changes)] + $base);
		}

		// ---- Save: only the settings that change, nothing else ----
		$write = [];

		foreach ($changes as $key => $change) {
			$write[$key] = $change['after_stored'];
		}

		$saved = $this->writeSettings($styleId, $raw, $write);

		if ($saved === self::SAVE_SAME) {
			// The stored bytes already equal the result (and still equal what was read).
			return ToolResult::json(['ok' => true, 'dry_run' => false, 'written' => false,
				'summary' => $from . ' The stored params already hold these values. Nothing was written.',
				'changes' => array_values($changes)] + $base);
		}

		if ($saved !== null) {
			return ToolResult::json(['ok' => false, 'dry_run' => false, 'written' => false,
				'error' => $saved . ' Nothing was imported.', 'changes' => array_values($changes)] + $base, true);
		}

		return ToolResult::json(['ok' => true, 'dry_run' => false, 'written' => true,
			'summary'       => $summary,
			'action_logged' => $this->vmtetLogStyleSave($styleId, (string) ($row['title'] ?? ''), $actor),
			'changes'       => array_values($changes),
			'cache_cleared' => $this->vmtetClearTemplateCaches(),
			'takes_effect'  => 'Now. Joomla\'s template caches were cleared, as its own Save does. Clear a page cache '
				. '(System - Page Cache, a CDN) if the site runs one.',
			'undo'          => 'Export before importing next time; to go back now, import a file of the old values '
				. '(each change\'s now/now_stored is the value before).'] + $base);
	}

	/**
	 * Read-modify-write of the style's params: the stored JSON is decoded as an
	 * object (so {} stays {} and nothing is re-shaped), only the given keys are
	 * set, every other key is checked to be unchanged, and the row is updated
	 * only if its params are still what was read (another save in between
	 * makes this refuse instead of overwriting it).
	 *
	 * @param array<string, string> $write
	 * @return string|null null when saved, SAVE_SAME when the stored params already
	 *                     hold exactly this (nothing written), else why not
	 */
	private function writeSettings(int $styleId, string $raw, array $write): ?string
	{
		$trimmed = trim($raw);

		if ($trimmed === '' || $trimmed === '[]') {
			$object = new \stdClass();
		} else {
			$object = json_decode($raw, false, 512);

			if (!$object instanceof \stdClass) {
				return 'Style ' . $styleId . '\'s stored params are not a JSON object, so they were left alone rather than replaced.';
			}
		}

		// What is stored now, decoded straight from the column (not from $object),
		// so the check below compares the new params with the real old ones.
		$before = $trimmed === '' || $trimmed === '[]' ? [] : (array) json_decode($raw, true, 512);

		foreach ($write as $key => $value) {
			$object->{$key} = $value;
		}

		$encoded = json_encode($object, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

		if ($encoded === false) {
			return 'The new params could not be encoded.';
		}

		$after = (array) json_decode($encoded, true);

		foreach ($before as $key => $value) {
			if (!\array_key_exists($key, $write) && (!\array_key_exists($key, $after) || $after[$key] !== $value)) {
				return 'Safety check: setting "' . $this->vmtetSafeEcho($key) . '" would have changed although it is not in the import.';
			}
		}

		foreach ($write as $key => $value) {
			if (!\array_key_exists($key, $after) || $after[$key] !== $value) {
				return 'Safety check: setting "' . $key . '" did not come out as "' . $value . '".';
			}
		}

		if ($encoded === $raw) {
			// Nothing differs byte for byte, so an UPDATE would change 0 rows.
			// Still make sure nobody saved in between before saying so.
			$still = (int) $this->db->setQuery(
				$this->db->getQuery(true)
					->select('COUNT(*)')
					->from($this->db->quoteName('#__template_styles'))
					->where($this->db->quoteName('id') . ' = ' . $styleId)
					->where('MD5(' . $this->db->quoteName('params') . ') = ' . $this->db->quote(md5($raw)))
			)->loadResult();

			return $still > 0 ? self::SAVE_SAME : 'Style ' . $styleId . ' was changed by someone else while this import was '
				. 'being checked. Run the import again (dry run first) to see the changes against the style as it is now.';
		}

		$query = $this->db->getQuery(true)
			->update($this->db->quoteName('#__template_styles'))
			->set($this->db->quoteName('params') . ' = ' . $this->db->quote($encoded))
			->where($this->db->quoteName('id') . ' = ' . $styleId)
			// MD5, not "params = raw": a case-insensitive collation would call
			// #AABBCC and #aabbcc the same params.
			->where('MD5(' . $this->db->quoteName('params') . ') = ' . $this->db->quote(md5($raw)));

		$this->db->setQuery($query)->execute();

		if ($this->db->getAffectedRows() < 1) {
			return 'Style ' . $styleId . ' was changed by someone else while this import was being checked. Run the import '
				. 'again (dry run first) to see the changes against the style as it is now.';
		}

		return null;
	}

	/** The file's `created` as Y-m-d, or '' when it isn't a date. */
	private function fileDate(mixed $created): string
	{
		if (!\is_string($created) || \strlen($created) > 40) {
			return '';
		}

		try {
			return (new \DateTimeImmutable($created))->format('Y-m-d');
		} catch (\Throwable) {
			return '';
		}
	}
}
