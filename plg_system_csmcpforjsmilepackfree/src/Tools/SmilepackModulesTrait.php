<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The modules: reading them, who may see and change which, and saving them.
 *
 * A row here is the record of #__modules with "params" as an array. Saving goes
 * through Joomla's own module model, so its save events run and Smile Pack's
 * plugin puts gallery files in place; what is stored is read back afterwards.
 */
trait SmilepackModulesTrait
{
	protected static array $spTypes = [
		'gallery'   => 'mod_spgallery',
		'accordion' => 'mod_spaccordion',
		'map'       => 'mod_spmap',
		'paypal'    => 'mod_sppaypal',
		'video'     => 'mod_spvideo',
	];

	protected static array $spStates = [1 => 'published', 0 => 'unpublished', -2 => 'trashed'];

	/** What Joomla's own form stores for a new module nobody changed: both editions, and what Pro adds. */
	protected static array $spDefaultJson = [
		'gallery' => [
			'{"provider":"grid","thumbnail_size":"200","thumbnail_height":"200","masonry_thumbnails_width":"200","slideshow_thumbnail_size":"120","justified_item_height":"200","columns":{"desktop":{"value":"","unit":"auto"},"tablet":{"value":"","unit":"columns"},"mobile":{"value":"","unit":"columns"}},"masonry_columns":{"desktop":{"value":"3","unit":"columns"},"tablet":{"value":"","unit":"columns"},"mobile":{"value":"","unit":"columns"}},"gap":{"desktop":{"value":"10","unit":"px"},"tablet":{"value":"","unit":"px"},"mobile":{"value":"","unit":"px"}},"show_thumbnails_arrows":"0","limit_files":"8","moduleclass_sfx":"","cache":1,"cache_time":900,"cachemode":"static","module_tag":"div","bootstrap_size":"0","header_tag":"h3","header_class":"","style":"0"}',
			'{"slideshow_image":{"by":"custom","width":"600","height":"300"},"show_thumbnails":"0","slideshow_thumbnail_height":"","ordering":"default","slides_per_view":{"desktop":"1","tablet":"","mobile":""},"space_between_slides":{"desktop":{"value":"0","unit":"px"},"tablet":{"value":"","unit":"px"},"mobile":{"value":"","unit":"px"}},"nav_controls":"arrows_dots","transition_effect":"slide","theme_color":"#fff","autoplay":"0","autoplay_delay":"3000","autoplay_progress":"0","infinite_loop":"0","keyboard_control":"0","lightbox":"1","full_image":{"by":"disabled","width":"","height":""},"module":"","tags":{"position":"disabled","ordering":"default","all_tags_item_label":"All","mobile":"show","text_color":"#555","text_color_hover":"#fff","bg_color_hover":"#1e3148"},"watermark":{"type":"disabled","text_preset":"site_name","text":"","color":"#fff","size":"30","image":"","position":"bottom-right","opacity":"50","angle":"0","apply_on_thumbnails":"0"},"upload_folder_type":"auto","upload_folder":"","limit_files":"0","max_file_size":"0","random_suffix":"0","display_conditions_type":"","mirror_module":"","rules":""}',
		],
		'accordion' => [
			'{"density":"default","font_size":{"desktop":{"value":"16","unit":"px"},"tablet":{"value":"","unit":"px"},"mobile":{"value":"","unit":"px"}},"gap":"none","panel_background_color":"#fff","text_color":"#333","border_color":"#ddd","rounded_corners":"small","show_icon":"right","icon":"arrow","initial_state":"collapsed","only_one_panel_expanded":"1","value":{},"moduleclass_sfx":"","cache":1,"cache_time":900,"cachemode":"static","module_tag":"div","bootstrap_size":"0","header_tag":"h3","header_class":"","style":"0"}',
			'{"display_conditions_type":"","mirror_module":"","rules":""}',
		],
		'map' => [
			'{"provider":"OpenStreetMap","width":{"desktop":{"value":"100","unit":"%"},"tablet":{"value":"","unit":"px"},"mobile":{"value":"","unit":"px"}},"height":{"desktop":{"value":"400","unit":"px"},"tablet":{"value":"","unit":"px"},"mobile":{"value":"","unit":"px"}},"zoom_level":"fitbounds","map_center":{"coordinates":"","address":""},"zoom":"4","show_sidebar":"1","value":"","source":"custom","moduleclass_sfx":"","cache":1,"cache_time":900,"cachemode":"static","module_tag":"div","bootstrap_size":"0","header_tag":"h3","header_class":"","style":"0"}',
			'{"openstreetmap_maptype":"road","googlemap_maptype":"roadmap","bingmap_maptype":"road","scale":"0","component":"com_content","acf_content_map":"","acf_user_map":"","acf_contact_map":"","filters_content_category_enabled":"0","filters_content_category_inc_children":"0","filters_content_tag_enabled":"0","filters_content_author_enabled":"0","filters_content_status_value":["1"],"filters_user_group_enabled":"0","filters_user_group_inc_children":"0","filters_user_status_value":["0"],"filters_contact_category_enabled":"0","filters_contact_category_inc_children":"0","filters_contact_status_value":["1"],"maximum_markers":"0","enable_info_window":"1","markerImage":"","display_conditions_type":"","mirror_module":"","rules":""}',
		],
		'paypal' => [
			'{"color":"gold","button_layout":"vertical","corner_style":"rect","max_width":{"desktop":{"value":"100","unit":"%"},"tablet":{"value":"","unit":"px"},"mobile":{"value":"","unit":"px"}},"tagline":"1","item_name":"","billing_amount":"","currency":"USD","action":"message","success_message":"\\n    Thank you for your purchase. Your payment has been successfully processed.","success_hide_payment_buttons":"1","show_shipping_address":"1","language":"","testmode":"0","moduleclass_sfx":"","cache":1,"cache_time":900,"cachemode":"static","module_tag":"div","bootstrap_size":"0","header_tag":"h3","header_class":"","style":"0"}',
			'{"billing_cycle":"onetime","recurring_interval":"","product_type":"PHYSICAL","shipping_amount":"","tax_rate":"","success_url":"","payment_methods":"auto","display_conditions_type":"","mirror_module":"","rules":""}',
		],
		'video' => [
			'{"provider":"YouTube","youtube_value":"","vimeo_value":"","facebook_value":"","dailymotion_value":"","selfhostedvideo_value":"","width":{"desktop":{"value":"480","unit":"px"},"tablet":{"value":"","unit":"px"},"mobile":{"value":"","unit":"px"}},"height":{"desktop":{"value":"","unit":"auto"},"tablet":{"value":"","unit":"px"},"mobile":{"value":"","unit":"px"}},"selfhostedvideo_autoplay":"0","selfhostedvideo_controls":"1","selfhostedvideo_loop":"0","selfhostedvideo_mute":"0","privacyMode":"0","preload":"auto","moduleclass_sfx":"","cache":1,"cache_time":900,"cachemode":"static","module_tag":"div","bootstrap_size":"0","header_tag":"h3","header_class":"","style":"0"}',
			'{"autoplay":"0","autopause":"0","fs":"1","controls":"1","loop":"0","mute":"0","disablekb":"0","start":"0","end":"0","cc_load_policy":"0","rel":"1","youtube_color":"red","title":"1","byline":"1","portrait":"0","pip":"0","vimeo_color":"#00adef","show_text":"0","show_captions":"0","coverImageType":"none","coverImage":"","display_conditions_type":"","mirror_module":"","rules":""}',
		],
	];

	protected function spDefaults(string $type): array
	{
		[$both, $pro] = self::$spDefaultJson[$type];

		// Smile Pack's own form starts a PayPal button with test mode off. Here it starts with test mode on.
		return array_replace((array) json_decode($both, true), $this->spIsPro() ? (array) json_decode($pro, true) : [], $type === 'paypal' ? ['testmode' => '1'] : []);
	}

	protected function spTypeOf(array $row): string
	{
		return (string) array_search($row['module'], self::$spTypes, true);
	}

	// ------------------------------------------------------------------ reading

	/**
	 * Smile Pack's modules on the site that the account may see. Super Users see all, as in Joomla's module list.
	 *
	 * @param bool $any    modules of every kind, also in the administrator
	 * @param bool $hidden also the ones the account cannot see: for counting, never for naming (spNamesSeen)
	 */
	protected function spModules(string $type = '', bool $any = false, bool $hidden = false): array
	{
		$db = $this->db;
		$q  = $this->spModuleQuery($hidden);
		if (!$any) {
			$q->whereIn($db->quoteName('module'), $type !== '' ? [self::$spTypes[$type]] : array_values(self::$spTypes), ParameterType::STRING)
				->where($db->quoteName('client_id') . ' = 0');
		}
		$q->order($db->quoteName('id'));

		return array_map([$this, 'spRow'], $db->setQuery($q)->loadAssocList() ?: []);
	}

	protected function spModuleQuery(bool $hidden = false): \Joomla\Database\QueryInterface
	{
		$db = $this->db;
		$q  = $db->getQuery(true)
			->select($db->quoteName(['id', 'title', 'module', 'position', 'published', 'access', 'language', 'showtitle', 'client_id', 'checked_out', 'params']))
			->from($db->quoteName('#__modules'));
		if (!$hidden && !$this->spActorIsSuper()) {
			$q->whereIn($db->quoteName('access'), $this->spLevels());
		}

		return $q;
	}

	/** The view levels of the account. @return int[] */
	protected function spLevels(): array
	{
		return array_map('intval', array_values(array_unique($this->spActor?->getAuthorisedViewLevels() ?: [0])));
	}

	/** May this account see the module in Joomla's module manager? */
	protected function spSees(array $row): bool
	{
		return $this->spActorIsSuper() || ($this->spActor !== null && $this->spActor->authorise('core.manage', 'com_modules') && in_array((int) $row['access'], $this->spLevels(), true));
	}

	protected function spRow(array $row): array
	{
		$row['id']     = (int) $row['id'];
		$row['params'] = (array) json_decode((string) $row['params'], true);

		return $row;
	}

	/**
	 * One module, for reading or, with an action, for changing. "Not there" and "not
	 * yours to see" give the same answer.
	 */
	protected function spModule(mixed $id, ?string $action = null, bool $any = false, string $label = 'id'): array
	{
		$id = $this->spInt($id, $label, 1);
		$db = $this->db;
		$q  = $this->spModuleQuery()->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);
		if (!$any) {
			$q->whereIn($db->quoteName('module'), array_values(self::$spTypes), ParameterType::STRING)->where($db->quoteName('client_id') . ' = 0');
		}
		$row = $db->setQuery($q)->loadAssoc();
		if (!$row) {
			$this->spBad("$label: there is no " . ($any ? '' : 'Smile Pack ') . "module with id $id that this account can see." . ($any ? '' : ' list_smilepack_modules lists them.'));
		}
		$row = $this->spRow($row);
		if ($action !== null) {
			$this->spRequire($this->spActor, 'com_modules', $action, 'com_modules.module.' . $id);
			if ((int) $row['checked_out'] !== 0 && (int) $row['checked_out'] !== (int) $this->spActor->id) {
				$this->spBad($this->spName($row) . ' is open for editing by someone else in the administrator. Save it there first, or check it in (checkin_items).');
			}
		}

		return $row;
	}

	/** One module of one type. */
	protected function spModuleOf(string $type, mixed $id, ?string $action = null): array
	{
		$row = $this->spModule($id, $action);
		if ($this->spTypeOf($row) !== $type) {
			$this->spBad($this->spName($row) . ' is of type ' . $this->spTypeOf($row) . '; ' . $this->getName() . " works on type $type.");
		}

		return $row;
	}

	protected function spName(array $row): string
	{
		return "module {$row['id']} " . $this->spShow($row['title']);
	}

	protected function spNames(array $rows, int $max = 10): string
	{
		$names = array_map([$this, 'spName'], array_slice(array_values($rows), 0, $max));

		return implode(', ', $names) . (count($rows) > $max ? ' and ' . (count($rows) - $max) . ' more' : '');
	}

	/** All of these modules counted, and the ones this account may see named. */
	protected function spNamesSeen(array $rows): string
	{
		$seen = array_filter($rows, [$this, 'spSees']);
		$rest = count($rows) - count($seen);
		if ($seen === []) {
			return $this->spCount($rest, 'module') . ' that this account cannot see';
		}

		return $this->spNames($seen) . ($rest > 0 ? ' and ' . $rest . ' more that this account cannot see' : '');
	}

	/** "1 picture", "3 pictures". */
	protected function spCount(int $n, string $one, string $many = ''): string
	{
		return $n . ' ' . ($n === 1 ? $one : ($many !== '' ? $many : $one . 's'));
	}

	/** The access level's own name, for people. */
	protected function spAccessName(int $level): string
	{
		static $names = null;
		$db    = $this->db;
		$names ??= $db->setQuery($db->getQuery(true)->select($db->quoteName(['id', 'title']))->from($db->quoteName('#__viewlevels')))->loadAssocList('id', 'title') ?: [];

		return (string) ($names[$level] ?? $level);
	}

	/** Which menu items the module is on, as Joomla stores it. */
	protected function spMenuIds(int $id): array
	{
		$db = $this->db;

		return array_map('intval', $db->setQuery($db->getQuery(true)->select($db->quoteName('menuid'))->from($db->quoteName('#__modules_menu'))
			->where($db->quoteName('moduleid') . ' = :id')->bind(':id', $id, ParameterType::INTEGER))->loadColumn() ?: []);
	}

	protected function spPages(int $id): string
	{
		$ids = $this->spMenuIds($id);
		if ($ids === []) {
			return 'no pages';
		}
		if (in_array(0, $ids, true)) {
			return 'all pages';
		}

		return (min($ids) < 0 ? 'all pages except menu items ' : 'menu items ') . implode(', ', array_map('abs', array_slice($ids, 0, 50))) . (count($ids) > 50 ? ' and more' : '');
	}

	// ------------------------------------------------------------------- saving

	/** Smile Pack's own plugin has to be on for whatever it does while saving. */
	protected function spNeedsPlugin(string $why): void
	{
		foreach (['system/nrframework', 'system/smilepack'] as $plugin) {
			[$folder, $element] = explode('/', $plugin);
			if ((int) ($this->spExtensionRow('plugin', $element, $folder)['enabled'] ?? 0) !== 1) {
				$this->spBad("The plugin $plugin is switched off or not installed, and $why. Switch it on first (set_extension_enabled).");
			}
		}
	}

	/** What Smile Pack calls to make small pictures; without it a save stops halfway. */
	protected function spNeedsPictures(): void
	{
		foreach (['gd' => 'imagecreatetruecolor', 'exif' => 'exif_read_data'] as $ext => $function) {
			if (!function_exists($function)) {
				$this->spBad("The PHP extension $ext is not loaded on this server, and Smile Pack cannot make the small sizes of a picture without it. The host can switch it on.");
			}
		}
	}

	/**
	 * Runs a save and hands over the id of the module it made: 0 when it made none. Joomla
	 * announces every record before it writes it, so this is the record of this very call,
	 * whatever anybody else on the site is making at the same moment.
	 *
	 * @param  callable $save the call into Joomla's module model
	 * @return array{0: bool, 1: int} did it work, and the id
	 */
	protected function spWatchNew(string $module, callable $save): array
	{
		$made  = null;
		$watch = static function ($event) use (&$made, $module): void {
			$table = $event->getArgument('subject');
			if ($made === null && $table instanceof \Joomla\CMS\Table\Module && (int) $table->id === 0 && $table->module === $module) {
				$made = $table;
			}
		};
		$dispatcher = Factory::getApplication()->getDispatcher();
		$dispatcher->addListener('onTableBeforeStore', $watch, \Joomla\Event\Priority::MAX);
		try {
			$ok = (bool) $this->spQuiet($save);
		} catch (\Throwable) {
			$ok = false;
		} finally {
			$dispatcher->removeListener('onTableBeforeStore', $watch);
		}

		return [$ok, (int) ($made?->id ?? 0)];
	}

	/** Takes away a module this very call made, after something went wrong. */
	protected function spUndoNew(int $id): void
	{
		if ($id < 1) {
			return;
		}
		$db  = $this->db;
		$row = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName('#__modules'))->where($db->quoteName('id') . ' = ' . $id))->loadAssoc();
		(new \Joomla\CMS\Table\Module($db))->delete($id);
		$db->setQuery($db->getQuery(true)->delete($db->quoteName('#__modules_menu'))->where($db->quoteName('moduleid') . ' = ' . $id))->execute();
		if ($row && $row['module'] === 'mod_spgallery') {
			$row = $this->spRow($row);
			$this->spDeletePictureFiles($row, $this->spRawItems('gallery', $row['params']));
		}
		$this->spDeleteEmptyFolder(JPATH_ROOT . '/media/spgallery/' . $id);
	}

	/** Puts a module back as it was when a save stopped halfway. */
	protected function spUndo(array $before, array $menu): void
	{
		$db  = $this->db;
		$row = (object) $before;
		$db->updateObject('#__modules', $row, 'id', true);
		$id = (int) $before['id'];
		$db->setQuery($db->getQuery(true)->delete($db->quoteName('#__modules_menu'))->where($db->quoteName('moduleid') . ' = ' . $id))->execute();
		foreach ($menu as $item) {
			$line = (object) ['moduleid' => $id, 'menuid' => $item];
			$db->insertObject('#__modules_menu', $line);
		}
	}

	/**
	 * Saves a module and gives back what is stored now. The caller has checked the
	 * permissions. Without an id a new module is made, on all pages.
	 */
	protected function spStore(array $row): array
	{
		$model = Factory::getApplication()->bootComponent('com_modules')->getMVCFactory()->createModel('Module', 'Administrator', ['ignore_request' => true]);
		if (method_exists($model, 'setCurrentUser')) {
			$model->setCurrentUser($this->spActor);
		}
		if ($row['module'] === 'mod_spgallery' && $this->spEdition() === 'free') {
			// The free edition cuts a gallery down when it is saved, and refuses a limit above 8.
			if (($n = count($this->spRawItems('gallery', $row['params']))) > 8) {
				$this->spBad("The gallery would have $n pictures, and the free edition of Smile Pack keeps only the first 8 when the module is saved. Take out at least " . ($n - 8) . ' in one call of remove_smilepack_items first.');
			}
			if ((int) ($row['params']['limit_files'] ?? 8) < 1 || (int) ($row['params']['limit_files'] ?? 8) > 8) {
				$row['params']['limit_files'] = '8';
			}
		}
		$data = array_diff_key($row, ['checked_out' => 1]);
		$id   = (int) ($row['id'] ?? 0);
		$db   = $this->db;
		$old  = $id > 0 ? (array) $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName('#__modules'))->where($db->quoteName('id') . ' = ' . $id))->loadAssoc() : [];
		$menu = $id > 0 ? $this->spMenuIds($id) : [];
		if ($id > 0) {
			// Joomla's model writes the menu assignment again at every save.
			$data['assignment'] = $menu === [] ? '-' : (in_array(0, $menu, true) ? 0 : (min($menu) < 0 ? -1 : 1));
			$data['assigned']   = array_map('abs', array_filter($menu));
		} else {
			$data += ['id' => 0, 'assignment' => 0, 'ordering' => $this->spLastOrdering((string) $row['position']) + 1, 'content' => '', 'note' => ''];
		}
		[$ok, $made] = $this->spWatchNew($row['module'], static fn () => $model->save($data));
		if (!$ok) {
			$id > 0 ? $this->spUndo($old, $menu) : $this->spUndoNew($made);
			throw new McpException(-32603, 'Joomla did not save the module, and it is as it was before. A plugin on this site may have stopped it; opening and saving the module in the administrator shows the reason.');
		}
		$id = $id ?: ($made ?: (int) $model->getState('module.id'));
		$q  = $db->getQuery(true)->select('*')->from($db->quoteName('#__modules'))->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);

		return $this->spRow((array) $db->setQuery($q)->loadAssoc());
	}

	protected function spLastOrdering(string $position): int
	{
		$db = $this->db;

		return (int) $db->setQuery($db->getQuery(true)->select('MAX(' . $db->quoteName('ordering') . ')')->from($db->quoteName('#__modules'))
			->where($db->quoteName('client_id') . ' = 0')->where($db->quoteName('position') . ' = :position')->bind(':position', $position))->loadResult();
	}

	/** Title, position, title shown: the parts of the form that are Joomla's own. */
	protected function spTitle(mixed $v): string
	{
		$v = $this->spLabel($v, 'title', 100);
		if ($v === '') {
			$this->spBad('title cannot be empty.');
		}

		return $v;
	}

	protected function spPosition(mixed $v): string
	{
		$v = trim($this->spString($v, 'position', 50));
		if (!preg_match('/^[A-Za-z0-9_. -]*$/D', $v)) {
			$this->spBad('position takes letters, digits, spaces, dots, - and _; got ' . $this->spShow($v) . '. list_module_positions lists the positions of the template.');
		}

		return $v;
	}

	/** Making a module visible or not needs its own permission, on the module itself when it is there already. */
	protected function spRequireState(User $actor, int $id = 0): void
	{
		$this->spRequire($actor, 'com_modules', 'core.edit.state', $id > 0 ? 'com_modules.module.' . $id : '');
	}
}
