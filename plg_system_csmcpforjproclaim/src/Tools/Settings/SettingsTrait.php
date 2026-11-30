<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Settings;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;

/**
 * Proclaim's Administration settings (#__bsms_admin row 1), read and written
 * through CwmadminModel and its admin.xml form, so the scripture keys that live
 * in the scripture plugin and the stored-param merge behave as on the screen.
 *
 * Gate: CwmadminController::execute() asks global core.admin for every task,
 * edit and save included, so these tools are for Super Users.
 */
trait SettingsTrait
{
	/**
	 * Fields of admin.xml that are tools, not settings: the player / popup /
	 * media-image converters (agent D's maintenance tools), a note, and form
	 * fields with no column to store them in (filestokeep, archive_*: the
	 * archive task reads its own options from com_proclaim's Options).
	 */
	private const NOT_SETTINGS = [
		'id', 'asset_id', 'rules', 'from', 'to', 'pFrom', 'pTo', 'mtFrom', 'mtTo',
		'mediaimage', 'media_use_button_icon', 'media_button_text', 'media_button_type', 'media_button_color',
		'media_icon_type', 'media_custom_icon', 'media_image',
		'filestokeep', 'archive_auto', 'archive_timeframe', 'archive_interval', 'archive_warning',
	];

	/** Top-level fields that are #__bsms_admin columns. */
	private const COLUMNS = ['drop_tables', 'debug'];

	/** The admin model with its singleton row selected (populateState() is skipped with ignore_request). */
	protected function settingsModel(): object
	{
		$model = $this->pcModel('Cwmadmin');
		$model->setState($model->getName() . '.id', 1);

		return $model;
	}

	/**
	 * [name => [FormField, isColumn]] for every setting. Names are the param
	 * name alone (simple_mode), or the column (debug).
	 */
	protected function settingsFields(Form $form): array
	{
		$out = [];

		foreach ($this->pcFormFields($form) as [$key, , $field]) {
			$isParam = str_starts_with($key, 'params.');
			$name    = $isParam ? substr($key, 7) : $key;

			if (\in_array($name, self::NOT_SETTINGS, true) || (!$isParam && !\in_array($name, self::COLUMNS, true))) {
				continue;
			}

			if (\in_array(strtolower((string) $field->type), ['note', 'spacer'], true)) {
				continue;
			}

			$out[$name] = [$field, !$isParam];
		}

		return $out;
	}

	/** A credential: by name, or by the field type Proclaim uses for keys. */
	protected function settingIsSecret(string $name, object $field): bool
	{
		return $this->pcIsSecretKey($name)
			|| str_ends_with(strtolower($name), '_key')
			|| \in_array(strtolower((string) $field->type), ['password', 'apikey'], true);
	}

	/** Current values the way the edit screen shows them (CwmadminModel::loadFormData()). */
	protected function settingsCurrent(): array
	{
		$model = $this->settingsModel();
		$form  = $model->getForm([], true);

		if (!$form instanceof Form) {
			throw new \RuntimeException('Proclaim\'s Administration form could not be loaded: ' . $this->pcModelErrors($model));
		}

		$data   = $form->getData()->toArray();
		$fields = $this->settingsFields($form);
		$values = [];

		foreach ($fields as $name => [$field, $isColumn]) {
			$values[$name] = $isColumn ? ($data[$name] ?? null) : ($data['params'][$name] ?? null);
		}

		return [$form, $fields, $values, (array) ($data['params'] ?? [])];
	}

	protected function settingShown(string $name, object $field, mixed $value): mixed
	{
		if ($this->settingIsSecret($name, $field)) {
			return ($value === null || $value === '' || $value === []) ? '' : '[set, hidden]';
		}

		return $value;
	}

	/** Stored params outside the form, secrets hidden (jwplayer_key and the like included). */
	protected function settingsInternal(array $internal): array
	{
		foreach ($internal as $key => $value) {
			if (\is_string($key) && str_ends_with(strtolower($key), '_key')) {
				$internal[$key] = ($value === '' || $value === null) ? '' : '[set, hidden]';
			}
		}

		return $this->pcRedactSecrets($internal);
	}

	/** Label, type, default and static options, as list_proclaim_fields gives them. */
	protected function settingInfo(Form $form, object $field): array
	{
		$info = [
			'label' => trim(strip_tags(Text::_((string) $field->getAttribute('label', '')))),
			'type'  => strtolower((string) $field->type),
		];

		$default = $field->getAttribute('default');

		if ($default !== null && $default !== '') {
			$info['default'] = $default;
		}

		// FormField keeps its XML protected; the form hands it out.
		$xml = $form->getFieldXml((string) $field->fieldname, $field->group ?: null);

		if ($xml instanceof \SimpleXMLElement) {
			foreach ($xml->option as $option) {
				$info['options'][] = ['value' => (string) $option['value'], 'text' => trim(strip_tags(Text::_(trim((string) $option))))];
			}
		}

		return $info;
	}
}
