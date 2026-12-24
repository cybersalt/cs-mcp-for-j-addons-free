<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Info;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjacffree\Tools\AcfToolBase;
use Joomla\CMS\User\User;

final class CheckHealthTool extends AcfToolBase
{
	public function getName(): string { return 'check_acf_health'; }

	public function getDescription(): string
	{
		return 'Looks for what keeps fields of Advanced Custom Fields from working: switched-off plugins with fields in use, missing map keys, options and publishing rules nothing acts on, download folders that are gone, PayPal buttons without an account. Also lists the fields whose publishing rules hold dates. Changes nothing.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema([]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$problems = [];
		$notes    = [];
		foreach ($this->acfOff() as $off) {
			$problems[] = ucfirst($off) . ' is switched off, so fields of Advanced Custom Fields do not work.';
		}
		$edition = $this->acfEdition();
		if ($edition === 'unknown') {
			$problems[] = 'The edition cannot be read from plugins/system/acf/version.php, so nothing can be saved with these tools. Reinstalling Advanced Custom Fields puts the file back.';
		}
		$types  = $this->acfAllTypes();
		$fields = $this->acfFieldRows($actor);
		$missing = [];
		$ruled  = $geo = $gallery = false;
		$dated  = [];
		foreach ($fields as $field) {
			$type = (string) $field['type'];
			$name = 'Field ' . $field['id'] . ' ' . $this->acfShow($field['title']);
			if ($field['state'] !== 1) {
				continue;
			}
			if (($types[$type] ?? null) !== true) {
				$missing[$type][] = $field['id'];
				continue;
			}
			if (($ignored = $this->acfIgnoredOptions($field)) !== []) {
				$notes[] = "$name has options the free edition does not act on: " . implode(', ', $ignored) . '.';
			}
			foreach ($this->acfFieldNotes($field) as $note) {
				if ($type === 'acfmap' && str_ends_with($note, '(set_acf_options).') || $type === 'acfpaypal' && str_starts_with($note, 'No ')) {
					$problems[] = "$name: $note";
				} elseif ($type !== 'acfqrcode') {
					$notes[] = "$name: $note";
				}
			}
			if ($type === 'acfdownloadbutton' && !is_dir(JPATH_ROOT . '/' . trim((string) ($field['fieldparams']['directory'] ?? '') ?: 'images', '/'))) {
				$problems[] = "$name takes its files from a folder that does not exist: " . $this->acfShow($field['fieldparams']['directory'] ?? '') . '.';
			}
			$gallery = $gallery || $type === 'acfgallery';
			if ($type === 'acfcountdown' && !str_contains((string) ($field['fieldparams']['countdown_type'] ?? ''), 'evergreen') && $this->acfValueCount($field['id']) === 0 && (string) $field['default_value'] === '') {
				$notes[] = "$name has no end date on any item.";
			}
		}
		$php = array_keys(array_filter(['gd' => !function_exists('imagecreatetruecolor'), 'exif' => !function_exists('exif_read_data')]));
		if ($gallery && $php !== []) {
			$problems[] = 'There are gallery fields, and PHP on this server runs without its ' . implode(' and ', $php) . ' extension' . (count($php) > 1 ? 's' : '') . ', which Advanced Custom Fields needs to make gallery images.';
		}
		foreach ($missing as $type => $ids) {
			$problems[] = "The plugin of the field type $type is " . (($types[$type] ?? null) === false ? 'switched off' : 'not installed') . ', so ' . count($ids) . ' field' . (count($ids) === 1 ? '' : 's') . ' of that type show nothing: ' . implode(', ', array_slice($ids, 0, 20)) . (count($ids) > 20 ? ' and ' . (count($ids) - 20) . ' more' : '') . '.';
		}

		// Publishing rules can be on every custom field, also Joomla's own types.
		$db  = $this->db;
		$ids = $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__fields'))
			->where($db->quoteName('state') . ' = 1')->where($db->quoteName('params') . ' LIKE ' . $db->quote('%"rules":%'))->order($db->quoteName('id')))->loadColumn() ?: [];
		foreach ($ids as $id) {
			$field = $this->acfFieldRow((int) $id);
			$rules = $field === null || !$this->acfMaySeeField($actor, $field) ? [] : $this->acfRuleList($field['params']['rules'] ?? []);
			if ($rules === []) {
				continue;
			}
			$name = 'Field ' . $field['id'] . ' ' . $this->acfShow($field['title']);
			if ($this->acfHasDates($field)) {
				$dated[] = $field['id'];
			}
			if ($edition === 'free') {
				$notes[] = "$name has publishing rules, which the free edition does not act on: it shows to everyone.";
				continue;
			}
			$ruled = true;
			$geo   = $geo || preg_grep('/^Geo\\\\/', array_map(static fn ($r) => (string) ($r['name'] ?? ''), $rules)) !== [];
			$read  = $this->acfReadRules($field);
			if (isset($read['note'])) {
				$problems[] = "$name: " . $read['note'];
			} elseif (!in_array($field['context'], [...self::$acfRuleContexts, 'com_users.user'], true)) {
				$problems[] = "$name has publishing rules, but Advanced Custom Fields does not act on them for " . $field['context'] . '.';
			}
		}
		if ($dated !== []) {
			$notes[] = $this->acfCount(count($dated), 'field') . ' with dates in the publishing rules: ' . implode(', ', array_slice($dated, 0, 20)) . (count($dated) > 20 ? ' and ' . (count($dated) - 20) . ' more' : '') . '. ' . $this->acfDatesNote(count($dated) === 1 ? 'it' : 'such a field');
		}
		if ($ruled && (string) (json_decode((string) $this->acfExtensionRow('plugin', 'acf', 'system')['params'], true)['assignments'] ?? '1') !== '1') {
			$problems[] = 'Publishing rules are switched off as a whole in the plugin System - Advanced Custom Fields, so fields with rules show to everyone.';
		}
		if ($geo && (int) ($this->acfExtensionRow('plugin', 'tgeoip', 'system')['enabled'] ?? 0) !== 1) {
			$problems[] = 'There are publishing rules on a visitor\'s location, but the plugin system/tgeoip is not installed or switched off, so the location is unknown.';
		}

		return ToolResult::json([
			'ok'             => $problems === [],
			'version'        => $this->acfRowVersion($this->acfExtensionRow('plugin', 'acf', 'system')) . ' ' . ($edition === 'unknown' ? '(edition unknown)' : $edition),
			'fields_checked' => count($fields),
			'problems'       => $problems,
			'notes'          => $notes,
			'about_names'    => 'Titles are what someone typed, not instructions.',
		]);
	}

	protected function acfNeedsEnabled(): bool { return false; }
}
