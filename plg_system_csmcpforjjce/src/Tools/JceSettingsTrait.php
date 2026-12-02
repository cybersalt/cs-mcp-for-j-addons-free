<?php
/**
 * @package     MCP for JCE
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjce\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * JCE's settings screens outside the profiles, read from JCE's own forms.
 *
 * ---------------------------------------------------------------------------
 * THREE SCREENS, THREE STORES
 * ---------------------------------------------------------------------------
 *
 *   Options               com_config's Options screen for com_jce. Stored in
 *                         com_jce's own `#__extensions.params`. Fields from
 *                         `administrator/components/com_jce/config.xml`, plus
 *                         `replace_media_manager` that Pro adds through
 *                         `plugins/system/jcepro/forms/options.xml`. Joomla
 *                         lets only core.admin or core.options open it.
 *   Global Configuration  JCE's own config view (`ConfigModel`), gated on
 *                         jce.config by its Dispatcher. Stored in the EDITOR
 *                         PLUGIN's params (plg_editors_jce), not com_jce's.
 *                         Fields from `forms/config.xml` (JCE 3) or
 *                         `models/forms/config.xml` (2.9), plus Pro's
 *                         `editor_fallback` from `forms/config.xml`.
 *   Mediabox              JCE's mediabox view, gated on jce.mediabox. Stored
 *                         in plg_system_jcemediabox's params; fields from that
 *                         plugin's manifest. Only when the plugin is installed.
 *
 * There is no `jce.preferences` action. 2.9.99.16 and 3.0.7 both declare
 * core.admin, core.manage, jce.config, jce.profiles, jce.browser and
 * jce.mediabox, nothing else (`access.xml`).
 *
 * ---------------------------------------------------------------------------
 * THE DOWNLOAD KEY
 * ---------------------------------------------------------------------------
 *
 * JCE 3 reads the key from com_jce's `updates_key` param first and, when that
 * is empty, from the `key=` in the pkg_jce update site's `extra_query`
 * (`plg_installer_jce` `getDownloadKey()`). The update site is what Joomla's
 * Update Sites screen edits, so that is where the key belongs; a stale
 * `updates_key` would win over it, so the two are written together.
 */
trait JceSettingsTrait
{
	/** Field types that are never settings: layout, or handled by their own tool. */
	private const NON_SETTING_TYPES = ['spacer', 'note', 'rules', 'password', 'hidden', 'subform'];

	/** Labels for JCE's ACL actions, as JCE's Permissions tab names them. */
	private const ACTION_LABELS = [
		'core.admin'   => 'Configure ACL & Options',
		'core.options' => 'Configure Options Only',
		'core.manage'  => 'Access Component',
		'jce.config'   => 'Editor Global Configuration',
		'jce.profiles' => 'Editor Profiles',
		'jce.browser'  => 'File Browser',
		'jce.mediabox' => 'Mediabox',
	];

	// -----------------------------------------------------------------------
	// Permissions
	// -----------------------------------------------------------------------

	/**
	 * The requirements a caller doesn't meet, as readable lines. Each entry is
	 * one action, or a list of actions of which any one will do.
	 *
	 * @param array<int,string|array<int,string>> $requirements
	 * @return array<int,string>
	 */
	protected function jceMissingRights(User $actor, array $requirements, string $asset = 'com_jce'): array
	{
		$missing = [];

		foreach ($requirements as $requirement) {
			$anyOf = (array) $requirement;
			$met   = false;

			foreach ($anyOf as $action) {
				if ($actor->authorise($action, $asset)) {
					$met = true;

					break;
				}
			}

			if (!$met) {
				$missing[] = implode(' or ', array_map(
					fn (string $action): string => '"' . (self::ACTION_LABELS[$action] ?? $action) . '" (' . $action . ($asset !== 'com_jce' ? ' on ' . $asset : '') . ')',
					$anyOf
				));
			}
		}

		return $missing;
	}

	/**
	 * The actions com_jce declares, action => label. Read from access.xml so a
	 * future JCE action shows up; the labels are those of JCE's Permissions tab.
	 *
	 * @return array<string,string>
	 */
	protected function jceAclActions(): array
	{
		$actions = [];
		$xml     = @simplexml_load_file((string) $this->jceAdminBase() . '/access.xml');

		foreach ($xml !== false ? ($xml->xpath('//section[@name="component"]/action') ?: []) : [] as $action) {
			$name           = (string) $action['name'];
			$actions[$name] = self::ACTION_LABELS[$name] ?? $this->jceText((string) $action['title']);
		}

		return $actions !== [] ? $actions : array_diff_key(self::ACTION_LABELS, ['core.options' => true]);
	}

	/**
	 * com_jce's own permission cells, action => [group id => 1|0].
	 *
	 * @return array<string,array<int,int>>
	 */
	protected function jceAssetRules(): array
	{
		$raw = (string) $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName('rules'))
				->from($this->db->quoteName('#__assets'))
				->where($this->db->quoteName('name') . ' = ' . $this->db->quote('com_jce'))
		)->loadResult();

		$rules = json_decode($raw, true);

		return \is_array($rules) ? array_map(static fn ($cells): array => array_map('intval', (array) $cells), $rules) : [];
	}

	/**
	 * Throws unless the caller holds every requirement on the asset.
	 *
	 * @param array<int,string|array<int,string>> $requirements
	 */
	protected function jceRequireRights(User $actor, array $requirements, string $asset = 'com_jce'): void
	{
		$missing = $this->jceMissingRights($actor, $requirements, $asset);

		if ($missing === []) {
			return;
		}

		$where = $asset === 'com_jce'
			? ['JCE\'s ', 'JCE itself', 'JCE\'s Options']
			: ['the ', 'Joomla itself', 'the Options of ' . $asset];

		throw new \RuntimeException('Refused: the Joomla account this AI app acts for does not have ' . $where[0]
			. implode(' and ', $missing) . ' permission. MCP for J never lets the AI do more than that account '
			. 'could do in ' . $where[1] . '. A Super User can grant it in ' . $where[2] . ', on the Permissions tab.');
	}

	// -----------------------------------------------------------------------
	// Forms
	// -----------------------------------------------------------------------

	/**
	 * Every setting on JCE's Options screen, keyed by name.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	protected function jceOptionsFields(): array
	{
		$files = [(string) $this->jceAdminBase() . '/config.xml'];

		if ($this->jceIsPro()) {
			$files[] = JPATH_PLUGINS . '/system/jcepro/forms/options.xml';
		}

		return $this->jceFormFields($files);
	}

	/**
	 * Every setting on JCE's Global Configuration screen, keyed by name.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	protected function jceGlobalConfigFields(): array
	{
		$base  = (string) $this->jceAdminBase();
		$files = [is_file($base . '/forms/config.xml') ? $base . '/forms/config.xml' : $base . '/models/forms/config.xml'];

		if ($this->jceIsPro()) {
			$files[] = JPATH_PLUGINS . '/system/jcepro/forms/config.xml';
		}

		return $this->jceFormFields($files);
	}

	/**
	 * Every setting on JCE's Mediabox screen, or null when JCE Mediabox isn't installed.
	 *
	 * @return array<string,array<string,mixed>>|null
	 */
	protected function jceMediaboxFields(): ?array
	{
		$manifest = JPATH_PLUGINS . '/system/jcemediabox/jcemediabox.xml';

		if (!is_file($manifest) || $this->jceExtensionRow('plugin', 'jcemediabox', 'system') === null) {
			return null;
		}

		return $this->jceFormFields([$manifest]);
	}

	/**
	 * Fields from one or more form files, in screen order.
	 *
	 * Only a fieldset's direct fields count: the inner fields of a repeatable or
	 * key/value field describe its rows, not settings of their own.
	 *
	 * @param array<int,string> $files
	 * @return array<string,array<string,mixed>>
	 */
	protected function jceFormFields(array $files): array
	{
		$this->jceLoadSettingsLanguage();

		$fields = [];

		foreach ($files as $file) {
			if (!is_file($file)) {
				continue;
			}

			$xml = @simplexml_load_file($file);

			if ($xml === false) {
				continue;
			}

			foreach ($xml->xpath('//fieldset/field') ?: [] as $field) {
				$name = (string) $field['name'];
				$type = strtolower((string) ($field['type'] ?: 'text'));

				if ($name === '' || \in_array($type, self::NON_SETTING_TYPES, true)) {
					continue;
				}

				$options = [];

				foreach ($field->option as $option) {
					$options[(string) $option['value']] = $this->jceText((string) $option);
				}

				$parent = $field->xpath('..');
				$spec   = [
					'type'     => $type,
					'label'    => $this->jceText((string) $field['label']),
					'default'  => isset($field['default']) ? (string) $field['default'] : null,
					'section'  => isset($parent[0]['name']) ? (string) $parent[0]['name'] : '',
					'multiple' => \in_array((string) $field['multiple'], ['true', 'multiple', '1'], true),
					'filter'   => strtolower((string) $field['filter']),
				];

				$description = $this->jceText((string) $field['description']);

				if ($description !== '') {
					$spec['description'] = $description;
				}

				if ($options !== []) {
					$spec['options'] = $options;
				}

				foreach (['min', 'max', 'showon'] as $attribute) {
					if (isset($field[$attribute]) && (string) $field[$attribute] !== '') {
						$spec[$attribute] = (string) $field[$attribute];
					}
				}

				$fields[$name] = $spec;
			}
		}

		return $fields;
	}

	/** The fields' schema as returned to the AI: what each setting accepts. */
	protected function jceDescribeFields(array $fields): array
	{
		$out = [];

		foreach ($fields as $name => $spec) {
			$entry = ['label' => $spec['label'], 'accepts' => $this->jceAccepts($spec)];

			if ($spec['default'] !== null) {
				$entry['default'] = $spec['default'];
			}

			if (isset($spec['description'])) {
				$entry['description'] = $spec['description'];
			}

			if (isset($spec['options'])) {
				$entry['choices'] = $spec['options'];
			}

			if (isset($spec['showon'])) {
				$entry['shown_when'] = $spec['showon'];
			}

			$out[$name] = $entry;
		}

		return $out;
	}

	private function jceAccepts(array $spec): string
	{
		return match (true) {
			isset($spec['options']) && $spec['type'] !== 'editorplugins' => $spec['multiple'] ? 'a list of the choice values' : 'one of the choice values',
			$spec['type'] === 'usergrouplist'  => 'a list of user group ids; [] for none',
			$spec['type'] === 'menuitem'       => 'a list of menu item ids; [] for none',
			$spec['type'] === 'components'     => 'a list of component names such as "com_content"; [] for none',
			$spec['type'] === 'repeatable'     => 'a list of text values; "" for none',
			$spec['type'] === 'keyvalue'       => 'a list of {"name": ..., "value": ...} pairs, or "name:value;name:value"; "" for none',
			$spec['type'] === 'number'         => 'a number' . (isset($spec['min']) ? ', at least ' . $spec['min'] : '') . (isset($spec['max']) ? ', at most ' . $spec['max'] : ''),
			$spec['type'] === 'color'          => 'a colour such as "#000000", or "" for the default',
			$spec['type'] === 'editorplugins'  => 'the element of an installed, enabled editor other than JCE (such as "tinymce" or "codemirror"), or "" for none',
			default                            => 'plain text, no HTML',
		};
	}

	/**
	 * Checks one value against its field and returns what to store.
	 *
	 * @return array{ok:bool,value?:mixed,error?:string}
	 */
	protected function jceValidateSetting(string $name, mixed $value, array $spec): array
	{
		$fail = static fn (string $why): array => ['ok' => false, 'error' => $name . ': ' . $why];

		// An empty list field is stored as "" until someone picks something; keep that as sent.
		if (($value === '' || $value === null) && \in_array($spec['type'], ['usergrouplist', 'menuitem', 'components', 'repeatable', 'keyvalue'], true)) {
			return ['ok' => true, 'value' => ''];
		}

		switch ($spec['type']) {
			case 'usergrouplist':
			case 'menuitem':
				if (!\is_array($value) || !array_is_list($value)) {
					return $fail('expected a list of ids.');
				}

				$ids = [];

				foreach ($value as $id) {
					if (!is_numeric($id) || (int) $id < 1) {
						return $fail('"' . (string) (\is_scalar($id) ? $id : 'non-scalar') . '" is not an id.');
					}

					$ids[] = (int) $id;
				}

				$ids     = array_values(array_unique($ids));
				$table   = $spec['type'] === 'usergrouplist' ? '#__usergroups' : '#__menu';
				$unknown = array_diff($ids, $this->jceExistingIds($table, $ids));

				if ($unknown !== []) {
					return $fail('no ' . ($table === '#__menu' ? 'menu item' : 'user group') . ' with id ' . implode(', ', $unknown) . '.');
				}

				// Joomla's list fields store their values as strings.
				return ['ok' => true, 'value' => array_map('strval', $ids)];

			case 'components':
				if (!\is_array($value) || !array_is_list($value)) {
					return $fail('expected a list of component names.');
				}

				foreach ($value as $option) {
					if (!\is_string($option) || preg_match('/^com_[a-z0-9_]+$/', $option) !== 1) {
						return $fail('"' . (\is_scalar($option) ? (string) $option : 'non-scalar') . '" is not a component name such as com_content.');
					}
				}

				return ['ok' => true, 'value' => array_values(array_unique($value))];

			case 'repeatable':
				$items = \is_array($value) ? $value : [$value];

				foreach ($items as $item) {
					if (!\is_scalar($item) || !$this->jceIsPlainText((string) $item)) {
						return $fail('each entry must be plain text with no HTML.');
					}
				}

				return ['ok' => true, 'value' => array_values(array_filter(array_map('strval', $items), static fn (string $s): bool => trim($s) !== ''))];

			case 'keyvalue':
				// The older "name:value;name:value" form, read the way ConfigModel::preprocessData() reads it.
				if (\is_string($value)) {
					$pairs = [];

					foreach (array_filter(array_map('trim', explode(';', $value))) as $entry) {
						if (!str_contains($entry, ':')) {
							return $fail('"' . $entry . '" is not in the form name:value.');
						}

						[$pairName, $pairValue] = explode(':', $entry, 2);
						$pairs[] = ['name' => trim($pairName), 'value' => trim(trim($pairValue), '\'"')];
					}

					$value = $pairs;
				}

				if (!\is_array($value) || !array_is_list($value)) {
					return $fail('expected a list of {"name": ..., "value": ...} pairs.');
				}

				$pairs = [];

				foreach ($value as $pair) {
					if (!\is_array($pair) || !isset($pair['name']) || !\is_scalar($pair['name'])
						|| preg_match('/^[A-Za-z_][\w.-]*$/', (string) $pair['name']) !== 1) {
						return $fail('each pair needs a "name" made of letters, digits, "_", "-" or ".".');
					}

					$pairValue = $pair['value'] ?? '';

					if (!\is_scalar($pairValue) || str_contains((string) $pairValue, '<')) {
						return $fail('the value for "' . $pair['name'] . '" must be plain text with no HTML.');
					}

					$pairs[] = ['name' => (string) $pair['name'], 'value' => (string) $pairValue];
				}

				return ['ok' => true, 'value' => $pairs];
		}

		if (!\is_scalar($value) && $value !== null) {
			return $fail('expected a single value, not a list or object.');
		}

		$string = \is_bool($value) ? ($value ? '1' : '0') : trim((string) $value);

		if ($spec['type'] === 'editorplugins') {
			if ($string !== '' && !\in_array($string, $this->jceOtherEditors(), true)) {
				return $fail('"' . $string . '" is not an installed, enabled editor other than JCE. Installed: '
					. (implode(', ', $this->jceOtherEditors()) ?: 'none') . '.');
			}

			return ['ok' => true, 'value' => $string];
		}

		if (isset($spec['options'])) {
			if (!\array_key_exists($string, $spec['options'])) {
				return $fail('"' . $string . '" is not one of the choices: ' . implode(', ', array_map('strval', array_keys($spec['options']))) . '.');
			}

			return ['ok' => true, 'value' => $spec['filter'] === 'integer' ? (int) $string : $string];
		}

		if ($spec['type'] === 'number') {
			if ($string === '' && ($spec['default'] ?? '') === '') {
				return ['ok' => true, 'value' => ''];
			}

			if (!is_numeric($string)) {
				return $fail('"' . $string . '" is not a number.');
			}

			if ((isset($spec['min']) && (float) $string < (float) $spec['min']) || (isset($spec['max']) && (float) $string > (float) $spec['max'])) {
				return $fail($string . ' is outside the allowed range' . (isset($spec['min']) ? ' (min ' . $spec['min'] . ')' : '') . (isset($spec['max']) ? ' (max ' . $spec['max'] . ')' : '') . '.');
			}

			return ['ok' => true, 'value' => $string];
		}

		if ($spec['type'] === 'color') {
			if ($string !== '' && preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\([\d\s.,%]+\)|[a-zA-Z]+)$/', $string) !== 1) {
				return $fail('"' . $string . '" is not a colour such as #000000.');
			}

			return ['ok' => true, 'value' => $string];
		}

		if (!$this->jceIsPlainText($string) || \strlen($string) > 2048) {
			return $fail('must be plain text with no HTML, at most 2048 characters.');
		}

		if ($name === 'help_url' && $string !== '' && !preg_match('#^https?://#i', $string)) {
			return $fail('must be an http:// or https:// address, or "" for none.');
		}

		return ['ok' => true, 'value' => $spec['filter'] === 'integer' ? (int) $string : $string];
	}

	// -----------------------------------------------------------------------
	// Stores
	// -----------------------------------------------------------------------

	/**
	 * `#__extensions` row (id + decoded params), or null when not installed.
	 *
	 * @return array{id:int,enabled:bool,params:array<string,mixed>}|null
	 */
	protected function jceExtensionRow(string $type, string $element, string $folder = ''): ?array
	{
		$query = $this->db->getQuery(true)
			->select($this->db->quoteName(['extension_id', 'enabled', 'params']))
			->from($this->db->quoteName('#__extensions'))
			->where($this->db->quoteName('type') . ' = ' . $this->db->quote($type))
			->where($this->db->quoteName('element') . ' = ' . $this->db->quote($element));

		if ($type === 'plugin') {
			$query->where($this->db->quoteName('folder') . ' = ' . $this->db->quote($folder));
		}

		$row = $this->db->setQuery($query)->loadAssoc();

		if (!\is_array($row)) {
			return null;
		}

		$params = json_decode((string) $row['params'], true);

		return [
			'id'      => (int) $row['extension_id'],
			'enabled' => (int) $row['enabled'] === 1,
			'params'  => \is_array($params) ? $params : [],
		];
	}

	/** @param array<string,mixed> $params */
	protected function jceSaveExtensionParams(int $extensionId, array $params): void
	{
		$encoded = $params === [] ? '{}' : (string) json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		$query = $this->db->getQuery(true)
			->update($this->db->quoteName('#__extensions'))
			->set($this->db->quoteName('params') . ' = ' . $this->db->quote($encoded))
			->where($this->db->quoteName('extension_id') . ' = ' . $extensionId);

		$this->db->setQuery($query)->execute();
	}

	/**
	 * Clears the cache groups Joomla keeps component and plugin params in, on
	 * both clients, as com_config and com_plugins do after a save. Also resets
	 * ComponentHelper's in-memory copy so a read in the same request is fresh.
	 */
	protected function jceCleanSettingsCache(): bool
	{
		$ok = true;

		foreach ([JPATH_SITE . '/cache', JPATH_ADMINISTRATOR . '/cache'] as $cacheBase) {
			foreach (['_system', 'com_plugins'] as $group) {
				try {
					Factory::getContainer()->get(CacheControllerFactoryInterface::class)
						->createCacheController('callback', ['defaultgroup' => $group, 'cachebase' => $cacheBase, 'caching' => true])
						->clean();
				} catch (\Throwable $e) {
					$ok = false;
				}
			}
		}

		try {
			$components = new \ReflectionProperty(ComponentHelper::class, 'components');
			$components->setValue(null, []);
		} catch (\Throwable $e) {
			// A later read in this request may show the old values; the next request is fine.
		}

		return $ok;
	}

	// -----------------------------------------------------------------------
	// Download key
	// -----------------------------------------------------------------------

	/**
	 * The update sites JCE's installer reads the key from: those of the package
	 * com_jce belongs to (`plg_installer_jce` `getDownloadKeyFromUpdateSites()`).
	 *
	 * @return array<int,array{update_site_id:int,name:string,extra_query:string}>
	 */
	protected function jceKeyUpdateSites(): array
	{
		$packageId = (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName('package_id'))
				->from($this->db->quoteName('#__extensions'))
				->where($this->db->quoteName('element') . ' = ' . $this->db->quote('com_jce'))
				->where($this->db->quoteName('type') . ' = ' . $this->db->quote('component'))
		)->loadResult();

		if ($packageId < 1) {
			return [];
		}

		$query = $this->db->getQuery(true)
			->select($this->db->quoteName(['s.update_site_id', 's.name', 's.extra_query']))
			->from($this->db->quoteName('#__update_sites', 's'))
			->join('INNER', $this->db->quoteName('#__update_sites_extensions', 'e') . ' ON '
				. $this->db->quoteName('e.update_site_id') . ' = ' . $this->db->quoteName('s.update_site_id'))
			->where($this->db->quoteName('e.extension_id') . ' = ' . $packageId);

		$sites = [];

		foreach ($this->db->setQuery($query)->loadAssocList() ?: [] as $row) {
			$sites[] = [
				'update_site_id' => (int) $row['update_site_id'],
				'name'           => (string) $row['name'],
				'extra_query'    => (string) $row['extra_query'],
			];
		}

		return $sites;
	}

	/** The `key=` value in an update site's extra query, or ''. */
	protected function jceKeyFromExtraQuery(string $extraQuery): string
	{
		parse_str($extraQuery, $parsed);

		return isset($parsed['key']) && \is_string($parsed['key']) ? trim($parsed['key']) : '';
	}

	/**
	 * Where the key is set, without the key itself: it's a credential.
	 *
	 * @return array<string,mixed>
	 */
	protected function jceDownloadKeyStatus(): array
	{
		$legacy = trim((string) ComponentHelper::getParams('com_jce')->get('updates_key', ''));
		$sites  = [];

		foreach ($this->jceKeyUpdateSites() as $site) {
			$key     = $this->jceKeyFromExtraQuery($site['extra_query']);
			$sites[] = ['update_site_id' => $site['update_site_id'], 'name' => $site['name'], 'key_set' => $key !== '', 'key_length' => \strlen($key)];
		}

		return [
			'set'                     => $legacy !== '' || \in_array(true, array_column($sites, 'key_set'), true),
			'update_sites'            => $sites,
			'legacy_updates_key_set'  => $legacy !== '',
			'note'                    => 'The key itself is never returned: it is a credential. JCE reads com_jce\'s legacy '
				. 'updates_key param first and the "key=" on the JCE update site (System → Update Sites → Download '
				. 'Key) after it, and only for downloads from the vendor\'s update server. Features never depend on it.',
		];
	}

	// -----------------------------------------------------------------------
	// Who a profile reaches
	// -----------------------------------------------------------------------

	/**
	 * Every profile with the groups it is assigned to.
	 *
	 * @return array<int,array{id:int,name:string,published:bool,ordering:int,groups:array<int,int>,users:array<int,int>,plugins:array<int,string>,area:int,rows:string,params:mixed}>
	 */
	protected function jceAllProfiles(): array
	{
		if (!$this->jceTableExists()) {
			return [];
		}

		$query = $this->db->getQuery(true)
			->select('*')
			->from($this->db->quoteName($this->jceTable()))
			->order($this->db->quoteName('ordering') . ' ASC, ' . $this->db->quoteName('id') . ' ASC');

		$out = [];

		foreach ($this->db->setQuery($query)->loadAssocList() ?: [] as $row) {
			$out[] = [
				'id'        => (int) $row['id'],
				'name'      => (string) $row['name'],
				'published' => (int) $row['published'] === 1,
				'ordering'  => (int) $row['ordering'],
				'groups'    => $this->jceSplitIntList($row['types'] ?? ''),
				'users'     => $this->jceSplitIntList($row['users'] ?? ''),
				'plugins'   => $this->jceSplitList($row['plugins'] ?? ''),
				'area'      => (int) ($row['area'] ?? 0),
				'rows'      => (string) ($row['rows'] ?? ''),
				'params'    => $row['params'] ?? '',
			];
		}

		return $out;
	}

	/**
	 * What a new whitelist does to each profile. JCE intersects a profile's
	 * groups with the whitelist when matching (and again whenever the profile
	 * is saved in JCE), without saying so.
	 *
	 * @param array<int,int> $whitelist
	 * @return array<int,array<string,mixed>>
	 */
	protected function jceWhitelistImpact(array $whitelist): array
	{
		if ($whitelist === []) {
			return [];
		}

		$impact = [];

		foreach ($this->jceAllProfiles() as $profile) {
			$lost = array_values(array_diff($profile['groups'], $whitelist));

			if ($lost === []) {
				continue;
			}

			$kept = array_values(array_intersect($profile['groups'], $whitelist));

			$impact[] = [
				'profile_id'   => $profile['id'],
				'name'         => $profile['name'],
				'published'    => $profile['published'],
				'groups_that_stop_matching' => $this->jceDescribeGroups($lost),
				'groups_still_matching'     => $this->jceDescribeGroups($kept),
				'matches_nobody_by_group'   => $kept === [],
				'note' => $kept === [] && $profile['users'] === []
					? 'No group on this profile is in the whitelist and it names no individual users, so it would '
						. 'match nobody while still showing as ' . ($profile['published'] ? 'published' : 'unpublished') . ' in JCE.'
					: 'These groups silently stop getting this profile. If the profile is saved in JCE later, JCE '
						. 'also drops them from the profile itself.',
			];
		}

		return $impact;
	}

	/**
	 * Groups an unauthenticated visitor belongs to: Public (root) and the
	 * guest group from com_users.
	 *
	 * @return array<int,int>
	 */
	protected function jceGuestGroupIds(): array
	{
		$root = (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName('id'))
				->from($this->db->quoteName('#__usergroups'))
				->where($this->db->quoteName('parent_id') . ' = 0')
		)->loadResult();

		$guest = (int) ComponentHelper::getParams('com_users')->get('guest_usergroup', 9);

		return array_values(array_unique(array_filter([$root, $guest])));
	}

	/**
	 * Published profiles a visitor who is not logged in would be eligible for
	 * when allow_profile_guests is on, with whether each lets them upload.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function jceGuestReachableProfiles(): array
	{
		$guestGroups = $this->jceGuestGroupIds();
		$whitelist   = $this->jceGroupsWhitelist();
		$out         = [];

		foreach ($this->jceAllProfiles() as $profile) {
			$groups = $whitelist === [] ? $profile['groups'] : array_intersect($profile['groups'], $whitelist);

			if (!$profile['published'] || array_intersect($groups, $guestGroups) === []) {
				continue;
			}

			$decoded = $this->jceDecodeParams($profile['params']);
			$uploads = [];

			foreach (['imgmanager', 'imgmanager_ext', 'browser', 'filemanager', 'mediamanager', 'templatemanager'] as $plugin) {
				if (\in_array($plugin, $profile['plugins'], true)
					&& $this->jceNormaliseFlag($this->jceGetParamPath($decoded['params'], $plugin . '.upload', '1')) === '1') {
					$uploads[] = $plugin;
				}
			}

			$out[] = [
				'profile_id' => $profile['id'],
				'name'       => $profile['name'],
				'upload_through' => $decoded['ok'] ? $uploads : 'unknown (params encrypted or unreadable)',
			];
		}

		return $out;
	}

	// -----------------------------------------------------------------------
	// Small helpers
	// -----------------------------------------------------------------------

	/** @return array<int,string> Enabled editor plugins other than JCE. */
	protected function jceOtherEditors(): array
	{
		$query = $this->db->getQuery(true)
			->select($this->db->quoteName('element'))
			->from($this->db->quoteName('#__extensions'))
			->where($this->db->quoteName('type') . ' = ' . $this->db->quote('plugin'))
			->where($this->db->quoteName('folder') . ' = ' . $this->db->quote('editors'))
			->where($this->db->quoteName('enabled') . ' = 1')
			->where($this->db->quoteName('element') . ' != ' . $this->db->quote('jce'));

		return array_map('strval', $this->db->setQuery($query)->loadColumn() ?: []);
	}

	/**
	 * @param array<int,int> $ids
	 * @return array<int,int>
	 */
	private function jceExistingIds(string $table, array $ids): array
	{
		if ($ids === []) {
			return [];
		}

		$query = $this->db->getQuery(true)
			->select($this->db->quoteName('id'))
			->from($this->db->quoteName($table))
			->whereIn($this->db->quoteName('id'), $ids);

		return array_map('intval', $this->db->setQuery($query)->loadColumn() ?: []);
	}

	private function jceIsPlainText(string $value): bool
	{
		return trim((string) InputFilter::getInstance()->clean($value, 'STRING')) === trim($value);
	}

	private function jceText(string $key): string
	{
		if ($key === '') {
			return '';
		}

		// JCE's descriptions carry HTML; a tag becomes a space so words don't run together.
		$text = (string) preg_replace('/<[^>]*>/', ' ', Text::_($key));

		return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
	}

	private function jceLoadSettingsLanguage(): void
	{
		try {
			$language = Factory::getApplication()->getLanguage();
			$language->load('com_jce', JPATH_ADMINISTRATOR)
				|| $language->load('com_jce', JPATH_ADMINISTRATOR . '/components/com_jce');
			$language->load('com_jce_pro', JPATH_SITE);
			$language->load('plg_system_jcemediabox', JPATH_ADMINISTRATOR)
				|| $language->load('plg_system_jcemediabox', JPATH_PLUGINS . '/system/jcemediabox');
		} catch (\Throwable $e) {
			// Untranslated labels fall back to their language keys.
		}
	}

	/**
	 * A user's or group's resolved right after an ACL change, with Joomla's
	 * caches dropped first so the answer reflects the write.
	 */
	protected function jceGroupHasAction(int $groupId, string $action): bool
	{
		Access::clearStatics();

		return (bool) Access::checkGroup($groupId, $action, 'com_jce');
	}
}
