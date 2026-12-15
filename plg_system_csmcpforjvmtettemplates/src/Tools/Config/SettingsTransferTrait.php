<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Config;

\defined('_JEXEC') or die;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;

/**
 * The rules of the templates' own "Export / Import Settings" tab, in PHP.
 *
 * ---------------------------------------------------------------------------
 * WHERE THE RULES COME FROM
 * ---------------------------------------------------------------------------
 *
 * The tab is one form field, `fields/settingsimport.php`, shipped in each ET
 * and VMT template (master copy: cs-demo-preview/template-import). It builds
 * its allow-list from the style form's `<fields name="params">` and the
 * browser does the rest. These tools apply the SAME allow-list, read from the
 * installed template's own templateDetails.xml, so they work on every ET/VMT
 * template whether or not its installed copy has the tab yet, and a file made
 * here imports in the tab and the other way round.
 *
 * A setting can travel only when it is one of:
 *   - a list or radio choice (not a multi-select): the value must be one of
 *     the field's own <option> values;
 *   - a checkbox switch: on (the field's value="", else "1") or off;
 *   - a colour (type colorpicker or color): #rrggbb or #rrggbbaa;
 *   - a text field whose default is a plain number with an optional px, %,
 *     em or rem unit: a whole number up to 60000 in that same unit.
 * Everything else never travels: text (titles, slogans, links, IDs), code
 * (custom CSS, head/footer code), pictures, hidden fields, multi-selects.
 * Nothing secret can get in or out.
 *
 * ---------------------------------------------------------------------------
 * THE FILE
 * ---------------------------------------------------------------------------
 *
 * {type: "cs-template-settings", formatVersion: 1, origin: "export",
 *  template, templateName, templateVersion, styleTitle, created, howToUse,
 *  settings: {name: value}}. Demo downloads carry `source` instead of
 * `origin` + `styleTitle`. Another template's file is refused. Settings that
 * no longer exist, or whose values the field doesn't offer, are listed as not
 * imported with the reason, exactly as the tab lists them.
 *
 * ---------------------------------------------------------------------------
 * SWITCHES (checkbox fields)
 * ---------------------------------------------------------------------------
 *
 * In the file a switch is its "on" value (the field's value="" attribute,
 * else "1") or "" for off, as the tab writes it. Whether a switch is on is
 * worked out the way Joomla's CheckboxField::setup() does it, so it matches
 * what the edit screen shows. Writing one stores what Joomla's own Save would
 * store when ticked (the field's default when that is a true value, else
 * "1"), and "0" for off (Joomla's Save leaves the key out, which makes the
 * template fall back to its own default; "0" stays off).
 */
trait SettingsTransferTrait
{
	/** The tab refuses bigger files; so do these tools. */
	protected const SETTINGS_FILE_MAX_BYTES = 200000;

	/** Longest setting name / text echoed back from a file. */
	protected const SETTINGS_ECHO_MAX = 120;

	/**
	 * The allow-list, the field's own way: every `<field name>` under the
	 * manifest's `<config><fields name="params">`, in manifest order. A name
	 * that appears twice keeps the later rule, as the tab's PHP does.
	 *
	 * @return array{rules: array<string, array<string, mixed>>, fields: array<string, array<string, string>>}
	 *         rules = the settings that can travel; fields = every params field
	 *         (name => type, fieldset), to tell "not a setting" from "never imported".
	 */
	protected function vmtetSettingsRules(\SimpleXMLElement $xml, string $element): array
	{
		$this->vmtetLoadTemplateLanguage($element);

		$rules  = [];
		$fields = [];

		// Only fields stored at the top of params: a field inside a <fields>
		// group of its own is stored nested, so it is never a setting here
		// (the tab doesn't find it on the screen either).
		foreach ($xml->xpath('//config//fields[@name="params"]//field[@name][ancestor::fields[1][@name="params"]]') ?: [] as $field) {
			$name     = (string) $field['name'];
			$type     = strtolower((string) $field['type']);
			$default  = (string) $field['default'];
			$fieldset = $field->xpath('ancestor::fieldset[1]');
			$fsName   = $fieldset ? (string) $fieldset[0]['name'] : '';
			$fsLabel  = $fieldset ? trim((string) $fieldset[0]['label']) : '';
			$rule     = null;

			if ($name === '') {
				continue;
			}

			$fields[$name] = ['type' => $type, 'fieldset' => $fsName];

			if (($type === 'list' || $type === 'radio')
				&& !\in_array(strtolower((string) $field['multiple']), ['true', 'multiple', '1'], true)) {
				$values = [];

				foreach ($field->option as $option) {
					$values[] = (string) $option['value'];
				}

				$rule = ['type' => 'choice', 'values' => array_values(array_unique($values))];
			} elseif ($type === 'checkbox') {
				$rule = [
					'type'    => 'check',
					'on'      => (string) $field['value'] !== '' ? (string) $field['value'] : '1',
					'default' => $default,
					'checked' => \in_array((string) $field['checked'], ['true', 'checked', '1'], true),
				];
			} elseif ($type === 'colorpicker' || $type === 'color') {
				$rule = ['type' => 'colour'];
			} elseif ($type === 'text' && preg_match('/^\s*\d+\s*(px|%|em|rem)?\s*$/', $default, $m)) {
				$rule = ['type' => 'number', 'unit' => $m[1] ?? ''];
			}

			if ($rule === null) {
				continue;
			}

			$label             = trim((string) $field['label']);
			$rule['label']     = $label !== '' ? Text::_($label) : $name;
			$rule['default']   = $default;
			$rule['fieldset']  = $fsName;
			$rule['group']     = $fsLabel !== '' ? Text::_($fsLabel) : $fsName;
			$rules[$name]      = $rule;
		}

		return ['rules' => $rules, 'fields' => $fields];
	}

	/** The template's own language strings, so labels read as on its edit screen. */
	protected function vmtetLoadTemplateLanguage(string $element): void
	{
		try {
			$lang = Factory::getLanguage();
			$lang->load('tpl_' . $element, JPATH_SITE)
				|| $lang->load('tpl_' . $element, JPATH_SITE . '/templates/' . $element);
		} catch (\Throwable) {
			// Labels fall back to their keys; nothing else depends on them.
		}
	}

	/**
	 * Why a value can't travel for this setting ('' = it can). The same tests
	 * and the same words as the tab's why().
	 *
	 * @param array<string, array<string, mixed>>  $rules
	 * @param array<string, array<string, string>> $fields
	 */
	protected function vmtetSettingWhyNot(string $name, mixed $value, array $rules, array $fields): string
	{
		$rule = $rules[$name] ?? null;

		if ($rule === null) {
			return isset($fields[$name]) ? 'never imported: only colours, choices and numbers are' : 'not a setting of this template';
		}

		if (!\is_string($value) && !\is_int($value) && !\is_float($value)) {
			return 'not a value this setting takes';
		}

		$value = $this->vmtetSettingString($value);

		switch ($rule['type']) {
			case 'choice':
				return \in_array($value, $rule['values'], true) ? '' : 'not one of this setting\'s choices';

			case 'check':
				if (!empty($rule['checked'])) {
					// checked="true" in the manifest: Joomla always shows it ticked, so it can't be set either way.
					return 'always on in this template (it can\'t be switched)';
				}

				return $value === $rule['on'] || \in_array($value, ['', '0', 'false', 'no'], true) ? '' : 'not on or off';

			case 'colour':
				// D: "$" must not accept a trailing newline (JavaScript's $ doesn't).
				return preg_match('/^#[0-9a-f]{6}([0-9a-f]{2})?$/iD', $value) === 1 ? '' : 'not a colour';
		}

		return preg_match('/^(\d{1,5})([a-z%]*)$/D', $value, $m) === 1 && $m[2] === $rule['unit'] && (int) $m[1] <= 60000
			? '' : 'not a number this setting takes';
	}

	/** A JSON number as JavaScript's String() writes it, so 14 and 14.0 both read "14". */
	protected function vmtetSettingString(string|int|float $value): string
	{
		if (\is_float($value)) {
			return (floor($value) === $value && abs($value) < 1e15) ? (string) (int) $value : (string) $value;
		}

		return (string) $value;
	}

	/**
	 * What the style's edit screen shows for a setting now, the way the tab
	 * reads it: a switch is its "on" value or "", anything else is the stored
	 * value, or the manifest default when the style never saved it. Null when
	 * the stored value isn't a plain value.
	 *
	 * @param array<string, mixed>  $params decoded #__template_styles.params
	 * @param array<string, mixed>  $rule
	 */
	protected function vmtetSettingNow(string $name, array $params, array $rule): ?string
	{
		$stored = \array_key_exists($name, $params) ? $params[$name] : null;

		if ($stored !== null && !\is_scalar($stored)) {
			return null;
		}

		if ($rule['type'] === 'check') {
			return $this->vmtetSwitchIsOn($stored === null ? null : (string) $stored, $rule) ? (string) $rule['on'] : '';
		}

		return $stored === null ? (string) $rule['default'] : (string) $stored;
	}

	/**
	 * Is a switch ticked on the edit screen? Joomla's CheckboxField::setup():
	 * with a (PHP-true) default, ticked only when the stored value == default;
	 * otherwise ticked when the stored value is not empty(); checked="true"
	 * always ticks it.
	 *
	 * @param array<string, mixed> $rule
	 */
	protected function vmtetSwitchIsOn(?string $stored, array $rule): bool
	{
		if (!empty($rule['checked'])) {
			return true;
		}

		$default = (string) $rule['default'];

		if ($default) {
			return $stored !== null && $stored == $default;
		}

		return !empty($stored);
	}

	/**
	 * What goes into params for a switch: what Joomla's Save stores when it is
	 * ticked, "0" when it is not.
	 *
	 * @param array<string, mixed> $rule
	 */
	protected function vmtetSwitchStoreValue(bool $on, array $rule): string
	{
		if (!$on) {
			return '0';
		}

		$default = (string) $rule['default'];

		return $default ? $default : '1';
	}

	/** A file's text (a name, a style title) shortened and stripped of control characters before it is echoed. */
	protected function vmtetSafeEcho(mixed $text): string
	{
		$text = \is_scalar($text) ? (string) $text : '';
		if (!mb_check_encoding($text, 'UTF-8')) {
			$text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
		}

		// Control characters, and Unicode format / bidi characters that can hide or reorder text.
		$text = (string) preg_replace('/[\x00-\x1F\x7F\p{Cf}]+/u', ' ', $text);

		return mb_strlen($text) > self::SETTINGS_ECHO_MAX ? mb_substr($text, 0, self::SETTINGS_ECHO_MAX) . '…' : $text;
	}

	/**
	 * Clear the caches Joomla's own style Save clears (StyleModel::cleanCache:
	 * com_templates and _system), on both clients. With caching on, the site
	 * keeps serving the old style params until they are cleared.
	 */
	protected function vmtetClearTemplateCaches(): bool
	{
		$ok = true;

		foreach (['com_templates', '_system'] as $group) {
			foreach ([JPATH_SITE . '/cache', JPATH_ADMINISTRATOR . '/cache'] as $cacheBase) {
				try {
					Factory::getContainer()->get(CacheControllerFactoryInterface::class)
						->createCacheController('callback', [
							'defaultgroup' => $group,
							'cachebase'    => $cacheBase,
							'caching'      => true,
						])
						->clean();
				} catch (\Throwable) {
					$ok = false;
				}
			}
		}

		return $ok;
	}

	/**
	 * The same User Actions Log entry Joomla writes when a style is saved in
	 * its own editor ("User X updated the style Y"), since a direct params
	 * write skips the model's save events. Only when Joomla itself would log
	 * it (the Action Log - Joomla plugin is on and Templates is a logged
	 * extension). Best effort: false when nothing was logged.
	 */
	protected function vmtetLogStyleSave(int $styleId, string $title, User $actor): bool
	{
		try {
			if (!PluginHelper::isEnabled('actionlog', 'joomla')) {
				return false;
			}

			$loggable = (array) ComponentHelper::getParams('com_actionlogs')->get('loggable_extensions', []);

			if (!\in_array('com_templates', $loggable, true)) {
				return false;
			}

			$model = Factory::getApplication()->bootComponent('com_actionlogs')->getMVCFactory()
				->createModel('Actionlog', 'Administrator', ['ignore_request' => true]);

			$model->addLog([[
				'action'      => 'update',
				'type'        => 'PLG_ACTIONLOG_JOOMLA_TYPE_STYLE',
				'id'          => $styleId,
				'title'       => $title,
				'itemlink'    => 'index.php?option=com_templates&task=style.edit&id=' . $styleId,
				'userid'      => (int) $actor->id,
				'username'    => $actor->username,
				'accountlink' => 'index.php?option=com_users&task=user.edit&id=' . (int) $actor->id,
			]], 'PLG_SYSTEM_ACTIONLOGS_CONTENT_UPDATED', 'com_templates.style', (int) $actor->id);

			return true;
		} catch (\Throwable) {
			return false;
		}
	}

	/** @return array<string,mixed>|null */
	protected function vmtetLoadStyleRow(int $id): ?array
	{
		$query = $this->db->getQuery(true)
			->select('*')
			->from($this->db->quoteName('#__template_styles'))
			->where($this->db->quoteName('id') . ' = ' . $id);

		$row = $this->db->setQuery($query)->loadAssoc();

		return $row ?: null;
	}
}
