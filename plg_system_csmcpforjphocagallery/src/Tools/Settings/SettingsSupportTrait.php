<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Settings;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/** Phoca Gallery's Options screen, read from its own config.xml. */
trait SettingsSupportTrait
{
	/** Keys: shown only as set / not set. */
	private static array $PG_SECRET_SETTINGS = ['youtube_api_key', 'maps_api_key', 'osm_map_router_api_key'];

	/**
	 * Settings that weaken upload safety or go into the gallery's JavaScript:
	 * a Super User only.
	 */
	private static array $PG_SUPERUSER_SETTINGS = ['upload_image_reencode', 'harden_folder', 'folder_permissions', 'sb_settings', 'overlib_attributes', 'youtube_api_ssl'];

	/**
	 * name => {tab, label, type, default, options, multiple}
	 *
	 * @return array<string,array{tab:string,label:string,type:string,default:?string,options:array,multiple:bool}>
	 */
	protected function pgSettingFields(): array
	{
		$file = JPATH_ADMINISTRATOR . '/components/com_phocagallery/config.xml';
		$xml  = is_file($file) ? simplexml_load_file($file) : false;

		if (!$xml) {
			return [];
		}

		$lang = Factory::getApplication()->getLanguage();
		$lang->load('com_phocagallery', JPATH_ADMINISTRATOR) || $lang->load('com_phocagallery', JPATH_ADMINISTRATOR . '/components/com_phocagallery');

		$out = [];

		// Phoca Gallery wraps its fieldsets in <fields addfieldpath="...">.
		foreach ($xml->xpath('//fieldset') ?: [] as $tab) {
			if ((string) $tab['name'] === 'permissions') {
				continue;
			}

			foreach ($tab->xpath('.//field') ?: [] as $field) {
				$a    = $field->attributes();
				$name = (string) ($a['name'] ?? '');
				$type = strtolower((string) ($a['type'] ?? 'text'));

				if ($name === '' || \in_array($type, ['phocahead', 'spacer', 'rules', 'note'], true)) {
					continue;
				}

				$options = [];

				foreach ($field->option as $o) {
					$options[(string) $o['value']] = Text::_(trim((string) $o));
				}

				$out[$name] = [
					'tab'      => (string) $tab['name'],
					'label'    => Text::_((string) ($a['label'] ?? '')),
					'type'     => $type,
					'default'  => isset($a['default']) ? (string) $a['default'] : null,
					'options'  => $options,
					'multiple' => \in_array((string) ($a['multiple'] ?? ''), ['true', '1', 'multiple'], true),
				];
			}
		}

		return $out;
	}
}
