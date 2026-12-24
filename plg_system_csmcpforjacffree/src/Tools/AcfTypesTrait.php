<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * The field types and what each can be set to.
 *
 * The options are read from the type's own form file (params/<type>.xml) when a tool
 * runs, so new options of a later version show up by themselves. What the file
 * cannot say is in the tables here: which options only Pro has, and which text
 * options are a folder, an address, code and so on.
 */
trait AcfTypesTrait
{
	protected array $acfOptionCache = [];

	/** type => [what it is, how a value looks for the tools] */
	protected static array $acfTypes = [
		'acfarticles'       => ['Links to other articles', 'a list of article ids, for example [12, 15]; with articles_type linked true or false'],
		'acfconvertforms'   => ['A Convert Forms form', 'the id of a form'],
		'acfcountry'        => ['Country', 'a two-letter country code such as "CA", or a list of them with multiple_selection'],
		'acfcurrency'       => ['Currency', 'a currency code such as "EUR"'],
		'acfdownloadbutton' => ['Download button', 'the name of a file in the folder set with directory'],
		'acfemail'          => ['Email address', 'an email address'],
		'acffacebook'       => ['Facebook page box', 'the address of a Facebook page'],
		'acfgravatar'       => ['Gravatar picture', 'an email address'],
		'acfhtml5audio'     => ['Audio player', 'the path of an audio file on the site (images/song.mp3) or its https address'],
		'acfiframe'         => ['Iframe', 'an address, or {"url", "title"}'],
		'acfmap'            => ['Map with markers', 'a list of markers: [{"latitude": 49.28, "longitude": -123.12, "address", "label", "description"}]'],
		'acfprogressbar'    => ['Progress bar', 'a whole number from 0 to 100'],
		'acfqrcode'         => ['QR code', 'the text or address the code holds'],
		'acfsoundcloud'     => ['SoundCloud player', '{"id": 12345, "playlist": false}'],
		'acftelephone'      => ['Phone number', 'a phone number as text, or {"country": "CA", "number": "604 555 0100"} with enable_country_selector'],
		'acftimepicker'     => ['Time', 'a time as HH:MM'],
		'acftruefalse'      => ['Yes or no', 'true or false'],
		'acftwitter'        => ['X (Twitter) follow button', 'an account name without @'],
		'acfurl'            => ['Link', '{"url", "text", "target": "same_tab", "new_tab" or "popup"}'],
		'acfvideo'          => ['Video', 'the address of a video on the chosen provider; for SelfHostedVideo the path of a video file on the site'],
		'acfwhatsappctc'    => ['WhatsApp chat link', 'a phone number with country code'],
		'acfaddress'        => ['Address with map', '{"address", "latitude", "longitude", "city", "postal_code", "country", …}'],
		'acfchainedfields'  => ['Dependent choices', 'a list with the choice of each level, for example ["Ford", "Focus", "2021"]'],
		'acfcountdown'      => ['Countdown', '"YYYY-MM-DD HH:MM"; for countdown_type evergreen {"days", "hours", "minutes", "seconds"}'],
		'acffaq'            => ['Questions and answers', 'a list: [{"question", "answer"}]'],
		'acfgallery'        => ['Image gallery', 'filled with add_acf_gallery_images and update_acf_gallery_images; "" empties it'],
		'acfmodule'         => ['A Joomla module', 'the id of a site module'],
		'acfpaypal'         => ['PayPal button', '{"item_name", "price"}'],
		'acfphp'            => ['PHP code', 'PHP code (Super Users only)'],
		'acfupload'         => ['File upload', 'a list of files that are on the site: [{"file": "images/a.pdf", "title", "description"}]'],
	];

	protected static array $acfProTypes = ['acfaddress', 'acfchainedfields', 'acfcountdown', 'acffaq', 'acfgallery', 'acfmodule', 'acfpaypal', 'acfphp', 'acfupload'];

	/** Options of the other types that only Pro acts on. */
	protected static array $acfProOptions = [
		'acfarticles'     => ['articles_fields', 'limit', 'min_articles', 'max_articles', 'filters_tag_enabled', 'filters_tag_value', 'filters_author_enabled', 'filters_author_value', 'filters_status_value', 'devices_columns', 'devices_gap', 'custom_layout'],
		'acfconvertforms' => ['include_forms', 'exclude_forms'],
		'acfcountry'      => ['detect_visitor_country'],
		'acfmap'          => ['openstreetmap_maptype', 'googlemap_maptype', 'bingmap_maptype', 'scale', 'maximum_markers', 'markerImage'],
		'acfsoundcloud'   => ['autoplay', 'hideRelated', 'showComments', 'showUser', 'showReposts', 'visual', 'color'],
		'acftelephone'    => ['enable_country_selector', 'default_country_option', 'default_country', 'default_country_custom'],
		'acfurl'          => ['url_class', 'nofollow', 'noreferrer', 'treat_as_download_link', 'onclick'],
		'acfvideo'        => ['autoplay', 'autopause', 'fs', 'controls', 'loop', 'mute', 'disablekb', 'start', 'end', 'cc_load_policy', 'modestbranding', 'rel', 'youtube_color', 'title', 'byline', 'portrait', 'pip', 'vimeo_color', 'show_text', 'show_captions', 'coverImageType', 'coverImage'],
	];

	/** Choices of an option both editions have that only Pro acts on. */
	protected static array $acfProChoices = [
		'acfarticles.articles_type' => ['linked'],
		'acfarticles.layout'        => ['astylea', 'astyleb', 'custom'],
	];

	/** Text options that are more than a line of text: kind, and what goes with it. */
	protected static array $acfSpecial = [
		'acfaddress.custom_layout'             => ['html', 'address'],
		'acfaddress.width'                     => ['csssize'],
		'acfaddress.height'                    => ['csssize'],
		'acfarticles.custom_layout'            => ['html', 'articles'],
		'acfarticles.articles_fields'          => ['ids', '#__fields', 'custom field'],
		'acfarticles.filters_category_value'   => ['ids', '#__categories', 'category'],
		'acfarticles.filters_tag_value'        => ['ids', '#__tags', 'tag'],
		'acfarticles.filters_author_value'     => ['ids', '#__users', 'user'],
		'acfchainedfields.custom_layout'       => ['html', 'chained'],
		'acfchainedfields.data_source_custom'  => ['csv'],
		'acfchainedfields.data_source_csv'     => ['file', ['csv']],
		'acfchainedfields.separator'           => ['separator'],
		'acfconvertforms.include_forms'        => ['ids', '#__convertforms', 'Convert Forms form'],
		'acfconvertforms.exclude_forms'        => ['ids', '#__convertforms', 'Convert Forms form'],
		'acfcountdown.finish_text'             => ['html', ''],
		'acfcountdown.format'                  => ['html', 'countdown'],
		'acfcountdown.redirect_url'            => ['url'],
		'acfcountdown.days_label'              => ['attribute'],
		'acfcountdown.hours_label'             => ['attribute'],
		'acfcountdown.minutes_label'           => ['attribute'],
		'acfcountdown.seconds_label'           => ['attribute'],
		'acfdownloadbutton.directory'          => ['folder', ''],
		'acfdownloadbutton.filter'             => ['regex'],
		'acfdownloadbutton.exclude'            => ['regex'],
		'acfdownloadbutton.class'              => ['class'],
		'acffacebook.page.width'               => ['pixels'],
		'acffacebook.page.height'              => ['pixels'],
		'acfgallery.upload_folder'             => ['folder', 'gallery'],
		'acfgallery.module'                    => ['module'],
		'acfgallery.watermark.image'           => ['image'],
		'acfgallery.tags.all_tags_item_label'  => ['attribute'],
		'acfiframe.iframeheight'               => ['csssize'],
		'acfiframe.iframeparams'               => ['attributes'],
		'acfpaypal.paypal_account'             => ['paypal'],
		'acfpaypal.sandbox_account'            => ['paypal'],
		'acfpaypal.language_locale'            => ['locale'],
		'acfpaypal.return_url'                 => ['url'],
		'acfpaypal.cancel_url'                 => ['url'],
		'acfqrcode.size'                       => ['pixels'],
		'acfsoundcloud.width'                  => ['csssize'],
		'acfsoundcloud.height'                 => ['csssize'],
		'acftelephone.default_country_custom'  => ['country'],
		'acftelephone.tel_mask'                => ['attribute'],
		'acftimepicker.timeformat'             => ['timeformat'],
		'acfupload.upload_folder'              => ['folder', 'folder'],
		'acfupload.upload_types'               => ['filetypes'],
		'acfupload.allow_unsafe'               => ['unsafe'],
		'acfupload.link_text'                  => ['html', 'file'],
		'acfupload.custom_layout'              => ['html', 'file'],
		'acfurl.url_class'                     => ['class'],
		'acfurl.onclick'                       => ['onclick'],
	];

	/** Options no form of version 3 shows any more, or that are set in another way. */
	protected static array $acfHiddenOptions = ['acfmap.default_coords', 'acfmap.initialZoom', 'acfphp.default_value'];

	protected function acfTypeTitle(string $type): string
	{
		return self::$acfTypes[$type][0] ?? $type;
	}

	protected function acfIsProType(string $type): bool
	{
		return in_array($type, self::$acfProTypes, true);
	}

	/** Every type this version of the add-on knows, or that has a plugin on the site. */
	protected function acfAllTypes(): array
	{
		$db    = $this->db;
		$found = $db->setQuery($db->getQuery(true)->select($db->quoteName(['element', 'enabled']))->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . " = 'plugin'")->where($db->quoteName('folder') . " = 'fields'")
			->where($db->quoteName('element') . ' LIKE ' . $db->quote('acf%')))->loadAssocList('element', 'enabled') ?: [];
		$out = [];
		foreach (array_unique([...array_keys(self::$acfTypes), ...array_keys($found)]) as $type) {
			$out[$type] = array_key_exists($type, $found) ? (int) $found[$type] === 1 : null;
		}

		return $out;
	}

	/** "map", "acfmap" or "ACF Map" → acfmap. */
	protected function acfType(mixed $v, string $label = 'type'): string
	{
		$want = is_string($v) ? strtolower((string) preg_replace('/[\s_-]+/', '', $v)) : '';
		$want = str_starts_with($want, 'acf') ? $want : 'acf' . $want;
		if (!array_key_exists($want, $this->acfAllTypes())) {
			$this->acfBad("$label must be one of the Advanced Custom Fields types " . implode(', ', array_keys($this->acfAllTypes())) . '; got ' . $this->acfShow($v) . '.');
		}

		return $want;
	}

	/** Refuses a type that this site cannot use, or that this tool is not for. */
	protected function acfRequireUsableType(string $type): void
	{
		if ($this->acfIsProType($type)) {
			$this->acfRequirePro('The field type ' . $type);
		}
		$on = $this->acfAllTypes()[$type] ?? null;
		if ($on === null) {
			$this->acfBad("The plugin of the field type $type is not installed on this site.");
		}
		if (!$on) {
			$this->acfBad("The plugin of the field type $type is switched off, so its fields show nothing and cannot be edited. set_acf_field_type_state switches it on.");
		}
	}

	/** For the tools of the free add-on: what only Pro does belongs to the other add-on. */
	protected function acfRequirePro(string $what): void
	{
		if (!$this->acfIsPro()) {
			$this->acfBad($what . ' needs Advanced Custom Fields Pro; this site runs the free edition, which does not act on it.');
		}
		if (!$this->acfNeedsPro()) {
			$this->acfBad($what . ' is something only Advanced Custom Fields Pro has. The add-on MCP for Advanced Custom Fields Pro has the tools for it: ' . $this->acfProTool() . '.');
		}
	}

	protected function acfProTool(): string
	{
		return match ($this->getName()) {
			'create_acf_field'       => 'create_acf_pro_field',
			'update_acf_field'       => 'update_acf_pro_field',
			'set_acf_value'          => 'set_acf_pro_value, and add_acf_gallery_images for galleries',
			'set_acf_subform_value'  => 'set_acf_pro_subform_value',
			default                  => 'create_acf_pro_field, update_acf_pro_field and set_acf_pro_value',
		};
	}

	// ------------------------------------------------------------------ options

	/**
	 * The options of a type => path, kind, choices, default, min, max, units, inner,
	 * label, about, showon, pro.
	 */
	protected function acfOptions(string $type): array
	{
		if (isset($this->acfOptionCache[$type])) {
			return $this->acfOptionCache[$type];
		}
		$this->acfLanguage('plg_fields_' . $type, JPATH_PLUGINS . '/fields/' . $type);
		$file = JPATH_PLUGINS . '/fields/' . $type . '/params/' . $type . '.xml';
		$xml  = is_file($file) ? simplexml_load_string((string) file_get_contents($file)) : false;
		$out  = [];
		if ($xml !== false) {
			$this->acfWalkOptions($xml, [], $type, $out);
		}

		return $this->acfOptionCache[$type] = $out;
	}

	protected function acfWalkOptions(\SimpleXMLElement $node, array $path, string $type, array &$out): void
	{
		foreach ($node->children() as $tag => $child) {
			$name = (string) $child['name'];
			if ($tag === 'fields') {
				$this->acfWalkOptions($child, $name === 'fieldparams' ? $path : [...$path, $name], $type, $out);
			} elseif ($tag === 'fieldset') {
				$this->acfWalkOptions($child, $path, $type, $out);
			} elseif ($tag === 'field' && $name !== '' && $name[0] !== '@') {
				$full = implode('.', [...$path, $name]);
				$def  = in_array("$type.$full", self::$acfHiddenOptions, true) ? null : $this->acfOptionDef($child, "$type.$full");
				if ($def !== null) {
					$pro        = in_array($full, self::$acfProOptions[$type] ?? [], true) || $this->acfIsProType($type);
					$out[$full] = $def + [
						'path'    => [...$path, $name],
						'label'   => trim(strip_tags(Text::_((string) $child['label']))),
						'about'   => trim((string) preg_replace('/\s+/', ' ', strip_tags(Text::_((string) $child['description'])))),
						'showon'  => (string) $child['showon'],
						'pro'     => $pro,
						'default' => (string) $child['default'],
					];
				}
			}
		}
	}

	protected function acfOptionDef(\SimpleXMLElement $f, string $key): ?array
	{
		if (isset(self::$acfSpecial[$key])) {
			return ['kind' => self::$acfSpecial[$key][0], 'more' => self::$acfSpecial[$key][1] ?? null, 'what' => self::$acfSpecial[$key][2] ?? ''];
		}
		$choices = [];
		foreach ($f->option as $o) {
			$choices[(string) $o['value']] = (string) $o['value'];
		}
		if ($choices !== [] && isset(self::$acfProChoices[$key])) {
			$choices += array_combine(self::$acfProChoices[$key], self::$acfProChoices[$key]);
		}
		$many  = (string) $f['multiple'] === 'true';
		$range = ['min' => isset($f['min']) ? (int) $f['min'] : 0, 'max' => isset($f['max']) ? (int) $f['max'] : 100000];

		switch (strtolower((string) $f['type'])) {
			case 'radio':
			case 'list':
				return ['kind' => $many ? 'choices' : 'choice', 'choices' => $choices];
			case 'checkboxes':
				return ['kind' => 'choices', 'choices' => $choices];
			case 'nrtoggle':
			case 'faqschematoggle':
				return ['kind' => 'bool', 'default' => (string) $f['checked'] === 'true' || (string) $f['default'] === '1' ? '1' : '0'];
			case 'number':
			case 'nrnumber':
			case 'nrrangeslider':
				return ['kind' => 'number'] + $range;
			case 'color':
				return ['kind' => (string) $f['format'] === 'rgba' ? 'colour' : 'hex'];
			case 'nrcolor':
				return ['kind' => (string) $f['format'] === 'hex' ? 'hex' : 'colour'];
			case 'media':
				return ['kind' => 'image'];
			case 'nrimagesselector':
				return ['kind' => 'choice', 'choices' => $this->acfImageChoices($f, $key), 'stored' => 'image'];
			case 'nrresponsivecontrol':
				return $this->acfResponsiveDef($f);
			case 'tfbordercontrol':
				return ['kind' => 'border', 'colour' => (string) $f['default_color'], 'width' => (string) $f['default_width']];
			case 'tfimagedimensionscontrol':
				return ['kind' => 'imagesize', 'start' => ['by' => (string) $f['by'] ?: 'disabled', 'width' => (string) $f['width'], 'height' => (string) $f['height']],
					'fixed' => (string) $f['hide_dropdown'] === 'true'];
			case 'tfaddresslookup':
				return ['kind' => 'place'];
			case 'nr_currencies':
				return ['kind' => 'currency'];
			case 'nr_geo':
				return ['kind' => 'country'];
			case 'text':
			case 'nrtext':
			case 'textarea':
				return ['kind' => 'label'];
		}

		return null;
	}

	protected function acfResponsiveDef(\SimpleXMLElement $f): array
	{
		$inner = $f->xpath('.//field')[0] ?? null;
		if ($inner === null) {
			$units = array_values(array_filter(explode(',', (string) $f['subtype_units'])));

			return [
				'kind'     => 'devices',
				'inner'    => '',
				'each'     => (string) $f['subtype'] === 'TFUnitControl' ? 'size' : 'number',
				'units'    => $units ?: ['px', '%', 'em', 'rem'],
				'min'      => (int) $f['subtype_min'],
				'max'      => isset($f['subtype_max']) ? (int) $f['subtype_max'] : 100000,
				'defaults' => (array) json_decode((string) $f['default'], true),
			];
		}

		return [
			'kind'     => 'devices',
			'inner'    => (string) $inner['name'],
			'each'     => match (strtolower((string) $inner['type'])) {
				'tfdimensioncontrol'    => 'sides',
				'tfborderradiuscontrol' => 'corners',
				default                 => 'number',
			},
			'units'    => ['px', '%', 'em', 'rem'],
			'min'      => (int) $inner['min'],
			'max'      => isset($inner['max']) ? (int) $inner['max'] : 100000,
			'defaults' => array_fill_keys(['desktop', 'tablet', 'mobile'], (string) $inner['default']),
		];
	}

	/** Short name => what is stored, for the options chosen by picture. */
	protected function acfImageChoices(\SimpleXMLElement $f, string $key): array
	{
		$images = (string) $f['images'];
		$list   = json_decode($images, true);
		$names  = [];
		if (is_array($list)) {
			foreach ($list as $one) {
				$k = (string) ($one['key'] ?? $one['url'] ?? '');
				if ($k !== '') {
					$names[$k] = $k;
				}
			}
		} elseif (preg_match('#^/?media/[a-z0-9_/]+$#D', $images) && is_dir(JPATH_ROOT . '/' . trim($images, '/'))) {
			$folder = trim($images, '/');
			foreach (scandir(JPATH_ROOT . '/' . $folder) ?: [] as $file) {
				if (preg_match('/^([\w-]+)\.(svg|png|jpe?g|gif|webp)$/iD', $file, $m)) {
					$names[$m[1]] = (string) $f['key_type'] === 'filename' ? $m[1] : "$folder/$file";
				}
			}
		}

		return $names;
	}
}
