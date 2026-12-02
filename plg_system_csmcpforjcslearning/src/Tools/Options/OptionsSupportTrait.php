<?php
/**
 * @package     MCP for CS Continuous Learning
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\Options;

\defined('_JEXEC') or die;

/**
 * Reading and saving CS Continuous Learning's Options.
 *
 * The fields come from the INSTALLED config.xml, so a newer version with more
 * options works without an add-on update. Writes go through com_config's
 * ComponentModel, the model behind Options → Save: validate() against
 * config.xml, then save() with the FULL stored params (it replaces the column;
 * the admin form survives that only because it posts every field). Keys
 * without a field in config.xml (setup_complete, topics_menu_item_id,
 * learning_area_name/alias, written by the setup wizard) are put back after
 * validation, so a save never loses them.
 */
trait OptionsSupportTrait
{
	/** Keys the setup wizard stores that are not in config.xml. */
	private const CSL_WIZARD_KEYS = ['setup_complete', 'topics_menu_item_id', 'learning_area_name', 'learning_area_alias'];

	/**
	 * @return array<string,array{fieldset:string,type:string,default:?string,options:string[],min:?int,max:?int}>
	 */
	protected function cslConfigFields(): array
	{
		$file = JPATH_ADMINISTRATOR . '/components/com_cslearning/config.xml';
		$xml  = is_file($file) ? @simplexml_load_file($file) : false;

		if ($xml === false) {
			throw new \RuntimeException('Could not read CS Continuous Learning\'s Options form, [site root]/administrator/components/com_cslearning/config.xml.');
		}

		$fields = [];

		foreach ($xml->xpath('//fieldset') ?: [] as $fieldset) {
			foreach ($fieldset->field as $field) {
				$name = (string) $field['name'];
				$type = strtolower((string) $field['type']);

				if ($name === '' || $type === 'rules' || $type === 'spacer' || $type === 'note') {
					continue;
				}

				$options = [];

				foreach ($field->option as $option) {
					$options[] = (string) $option['value'];
				}

				$fields[$name] = [
					'fieldset' => (string) $fieldset['name'],
					'type'     => $type,
					'default'  => isset($field['default']) ? (string) $field['default'] : null,
					'options'  => $options,
					'min'      => isset($field['min']) ? (int) $field['min'] : null,
					'max'      => isset($field['max']) ? (int) $field['max'] : null,
				];
			}
		}

		return $fields;
	}

	/** One value, checked and shaped like the Options form stores it. */
	protected function cslNormaliseOption(string $key, array $field, mixed $value): mixed
	{
		switch ($field['type']) {
			case 'radio':
			case 'list':
				if (\is_bool($value)) {
					$value = $value ? '1' : '0';
				}

				if (!\is_scalar($value) || !\in_array((string) $value, $field['options'], true)) {
					throw new \InvalidArgumentException('must be one of ' . implode(', ', $field['options']) . '; got ' . json_encode($value) . '.');
				}

				return (string) $value;

			case 'checkboxes':
				// A list (or comma-separated text) of the field's values; the form stores an array.
				$items = \is_string($value) ? explode(',', $value) : $value;

				if (!\is_array($items)) {
					throw new \InvalidArgumentException('must be a list of: ' . implode(', ', $field['options']) . '.');
				}

				$items = array_values(array_unique(array_filter(array_map(static fn ($v): string => trim((string) $v), $items), static fn (string $v): bool => $v !== '')));

				foreach ($items as $item) {
					if (!\in_array($item, $field['options'], true)) {
						throw new \InvalidArgumentException('"' . $item . '" is not one of ' . implode(', ', $field['options']) . '.');
					}
				}

				if ($items === []) {
					throw new \InvalidArgumentException('tick at least one of ' . implode(', ', $field['options']) . ' (or null for the default).');
				}

				return $items;

			case 'number':
				if (!is_numeric($value) || (string) (int) $value !== trim((string) $value)) {
					throw new \InvalidArgumentException('must be a whole number.');
				}

				$value = (int) $value;

				if (($field['min'] !== null && $value < $field['min']) || ($field['max'] !== null && $value > $field['max'])) {
					throw new \InvalidArgumentException('must be between ' . $field['min'] . ' and ' . $field['max'] . '.');
				}

				return (string) $value;

			case 'color':
				if (!\is_string($value) || !preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $value)) {
					throw new \InvalidArgumentException('must be a hex colour such as #0d6efd.');
				}

				return strtolower($value);

			case 'email':
				if (!\is_string($value) || ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false)) {
					throw new \InvalidArgumentException('must be an email address.');
				}

				return $value;

			case 'url':
				if (!\is_string($value) || ($value !== '' && !preg_match('#^https?://[^\s/]+#i', $value))) {
					throw new \InvalidArgumentException('must be an http(s) URL.');
				}

				return $value;

			default:
				if (!\is_scalar($value) || \is_bool($value)) {
					throw new \InvalidArgumentException('must be text.');
				}

				$value = (string) $value;

				if (mb_strlen($value) > 500) {
					throw new \InvalidArgumentException('is longer than 500 characters.');
				}

				return $value;
		}
	}

	/**
	 * Save through com_config's ComponentModel and verify from the database.
	 *
	 * @param array<string,mixed> $values key => value, or null to go back to the default
	 * @return array<string,mixed>
	 */
	protected function cslSaveOptions(array $values, bool $dryRun = false): array
	{
		$state   = $this->cslState();
		$stored  = $this->cslStoredParams()->toArray();
		$merged  = $stored;
		$removed = [];

		foreach ($values as $key => $value) {
			if ($value === null) {
				if (\array_key_exists($key, $merged)) {
					$removed[] = (string) $key;
				}

				unset($merged[$key]);
				continue;
			}

			$merged[$key] = $value;
		}

		/** @var \Joomla\Component\Config\Administrator\Model\ComponentModel $model */
		$model = $this->bootComponent('com_config')->getMVCFactory()
			->createModel('Component', 'Administrator', ['ignore_request' => true]);

		if (!$model) {
			throw new \RuntimeException('Could not load com_config\'s Component model.');
		}

		$model->setState('component.option', self::CSL_COMPONENT);

		// load_data false: with it on, the model reads com_config's session state, which the API app has no use for.
		$form = $model->getForm([], false);

		if (!$form) {
			throw new \RuntimeException('com_config could not load CS Continuous Learning\'s config.xml form.');
		}

		$validated = $model->validate($form, $merged);

		if ($validated === false) {
			$messages = [];

			foreach ((array) $model->getErrors() as $error) {
				$messages[] = $error instanceof \Throwable ? $error->getMessage() : (string) $error;
			}

			throw new \InvalidArgumentException('Joomla\'s Options validation refused the settings, nothing was written: ' . implode('; ', $messages));
		}

		// Form::filter() keeps only keys with a field; put the others (setup wizard keys) back.
		foreach (array_diff_key($merged, $validated) as $key => $value) {
			$validated[$key] = $value;
		}

		$changes = [];

		foreach ($validated as $key => $value) {
			if (!\array_key_exists($key, $stored) || !$this->cslSame($stored[$key], $value)) {
				$changes[$key] = ['before' => $stored[$key] ?? null, 'after' => $value];
			}
		}

		foreach ($removed as $key) {
			$changes[$key] = ['before' => $stored[$key], 'after' => '(removed: the default applies)'];
		}

		if ($dryRun || $changes === []) {
			return ['saved' => false, 'reason' => $dryRun ? 'dry_run' : 'nothing to change', 'changes' => $changes];
		}

		$model->save([
			'params' => $validated,
			'id'     => $state['extension_id'],
			'option' => self::CSL_COMPONENT,
		]);

		$this->cslCleanCache();

		$after    = $this->cslStoredParams()->toArray();
		$mismatch = [];

		foreach ($validated as $key => $value) {
			if (!\array_key_exists($key, $after) || !$this->cslSame($after[$key], $value)) {
				$mismatch[] = (string) $key;
			}
		}

		return [
			'saved'           => true,
			'verified'        => $mismatch === [],
			'verify_mismatch' => $mismatch,
			'changes'         => $changes,
			'save_path'       => 'com_config ComponentModel::validate() + save(), the Options → Save path',
		];
	}

	/** Loose-typed equality for stored params ("1" vs 1). */
	protected function cslSame(mixed $a, mixed $b): bool
	{
		$norm = static function (mixed $v) use (&$norm): mixed {
			if (\is_array($v) || \is_object($v)) {
				return array_map($norm, (array) $v);
			}

			return \is_bool($v) ? (string) (int) $v : (string) $v;
		};

		return $norm($a) === $norm($b);
	}
}
