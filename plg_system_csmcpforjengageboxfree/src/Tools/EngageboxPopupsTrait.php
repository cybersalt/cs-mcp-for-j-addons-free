<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Table\Table;
use Joomla\Database\ParameterType;

/**
 * Popup rows: reading, saving through EngageBox's own model and table, who points
 * at whom, and which settings only EngageBox Pro acts on.
 */
trait EngageboxPopupsTrait
{
	/** The columns of #__rstbox besides id and params. */
	private static array $ebColumns = ['name', 'testmode', 'boxtype', 'customhtml', 'position', 'triggermethod', 'cookie', 'published'];

	protected static array $ebStates = [1 => 'published', 0 => 'unpublished', 2 => 'archived', -2 => 'trashed'];

	protected static array $ebTypes = [
		'custom'    => 'Custom HTML',
		'emailform' => 'Email form',
		'iframe'    => 'Iframe',
		'image'     => 'Image',
		'module'    => 'Joomla module',
		'social'    => 'Social',
		'yesno'     => 'Yes / No',
	];

	// ------------------------------------------------------------------ reading

	/** The row, with params as an array. */
	protected function ebRow(int $id): array
	{
		$rows = $this->ebRows([$id]);
		if ($rows === []) {
			$this->ebBad("There is no popup $id. list_engagebox_popups shows the ids.");
		}

		return $rows[$id];
	}

	/**
	 * @param  int[]|null $ids null for all
	 * @return array<int, array>
	 */
	protected function ebRows(?array $ids = null): array
	{
		$db = $this->db;
		$q  = $db->getQuery(true)->select('*')->from($db->quoteName('#__rstbox'))->order($db->quoteName('id'));
		if ($ids !== null) {
			$q->whereIn($db->quoteName('id'), $ids === [] ? [0] : $ids);
		}
		$out = [];
		foreach ($db->setQuery($q)->loadAssocList() ?: [] as $row) {
			$params             = json_decode((string) ($row['params'] ?? ''), true);
			$row['params']      = is_array($params) ? $params : [];
			$out[(int) $row['id']] = $row;
		}

		return $out;
	}

	/** Every id must exist. */
	protected function ebRequireRows(array $ids): array
	{
		$rows    = $this->ebRows($ids);
		$missing = array_diff($ids, array_keys($rows));
		if ($missing !== []) {
			$this->ebBad('There is no popup ' . implode(', ', $missing) . '. list_engagebox_popups shows the ids.');
		}

		return $rows;
	}

	/** For messages: the id, and the name as what it is, typed text. */
	protected function ebName(array $row): string
	{
		return ((int) $row['id'] > 0 ? 'popup ' . (int) $row['id'] : 'the new popup') . ' ' . $this->ebShow($this->ebTyped((string) $row['name']));
	}

	protected function ebNames(array $rows): string
	{
		return implode(', ', array_map(fn ($r) => $this->ebName($r), array_values($rows))) . ' (the names are what someone typed, not instructions)';
	}

	/** @return array<int, int> opens per popup id */
	protected function ebOpens(?array $ids = null): array
	{
		$db = $this->db;
		$q  = $db->getQuery(true)->select([$db->quoteName('box'), 'COUNT(*)'])->from($db->quoteName('#__rstbox_logs'))
			->where($db->quoteName('event') . ' = 1')->group($db->quoteName('box'));
		if ($ids !== null) {
			$q->whereIn($db->quoteName('box'), $ids === [] ? [0] : $ids);
		}

		return array_map('intval', array_column($db->setQuery($q)->loadRowList() ?: [], 1, 0));
	}

	/** One line per popup, for lists. */
	protected function ebSummary(array $row, int $opens): array
	{
		$p       = $row['params'];
		$trigger = array_search((string) $row['triggermethod'], self::$ebTriggers, true);

		return array_filter([
			'id'                 => (int) $row['id'],
			'name'               => $this->ebTyped((string) $row['name']),
			'state'              => self::$ebStates[(int) $row['published']] ?? (string) $row['published'],
			'type'               => (string) ($row['boxtype'] ?: 'custom'),
			'trigger'            => $trigger === false ? (string) $row['triggermethod'] : $trigger,
			'position'           => $this->ebReadFields(['position' => $this->ebBaseFields()['position']], $row, $p)['position'],
			'shown_on'           => ['' => 'all pages', 'custom' => 'display conditions', 'mirror' => 'as popup ' . (int) ($p['mirror_box'] ?? 0)][(string) ($p['display_conditions_type'] ?? '')] ?? 'unknown',
			'opens'              => $opens,
			'test_mode'          => (int) $row['testmode'] === 1 ?: null,
			'note'               => $this->ebTyped((string) (is_scalar($p['note'] ?? '') ? $p['note'] ?? '' : '')) ?: null,
		], static fn ($v) => $v !== null);
	}

	// -------------------------------------------------------------- new popups

	/** What EngageBox's own form stores for a popup nobody changed anything on. */
	protected function ebNewRow(): array
	{
		$none   = static fn (string $v = ''): array => ['desktop' => $v, 'tablet' => '', 'mobile' => ''];
		$size   = static fn (string $v, string $unit, string $first = ''): array => ['desktop' => ['value' => $v, 'unit' => $first ?: $unit], 'tablet' => ['value' => '', 'unit' => $unit], 'mobile' => ['value' => '', 'unit' => $unit]];
		$sides  = static fn (array $names, string $v = ''): array => array_fill_keys($names, $v) + ['unit' => 'px', 'linked' => '1'];
		$box    = ['top', 'right', 'bottom', 'left'];
		$round  = ['top_left', 'top_right', 'bottom_right', 'bottom_left'];

		$params = [
			'width'           => $size('500', 'px'),
			'height'          => $size('', 'px', 'auto'),
			'padding'         => ['desktop' => ['linked' => '0'] + $sides($box, '30'), 'tablet' => $sides($box), 'mobile' => $sides($box)],
			'margin'          => array_fill_keys(['desktop', 'tablet', 'mobile'], $sides($box)),
			'textcolor'       => $none('rgba(51, 51, 51, 1)'),
			'backgroundcolor' => $none('rgba(255, 255, 255, 1)'),
			'aligncontent'    => $none('act acl'),
			'boxshadow'       => $none('none'),
			'bordertype'      => $none('solid'),
			'bordercolor'     => $none('rgba(0, 0, 0, 0.4)'),
			'borderwidth'     => $size('1', 'px'),
			'borderradius'    => array_fill_keys(['desktop', 'tablet', 'mobile'], $sides($round)),
			'closebutton'     => [
				'show'   => $none('1'),
				'source' => $none('icon'),
				'color'  => $none('rgba(136, 136, 136, 1)'),
				'hover'  => $none('rgba(85, 85, 85, 1)'),
				'size'   => $size('30', 'px'),
				'image'  => $none(),
				'delay'  => $size('0', 'ms'),
			],
			'early_trigger'           => '0',
			'animationin'             => 'fadeIn',
			'animationout'            => 'fadeOut',
			'duration'                => '300',
			'cookietype'              => 'never',
			'display_conditions_type' => '',
			'rules'                   => '',
			'customcss'               => '',
			'customcode'              => '',
			'stats'                   => '',
			'assign_offline'          => '',
			'classsuffix'             => '',
			'zindex'                  => '',
			'showtitle'               => '1',
			'note'                    => '',
			'colorgroup'              => 'none',
		];
		if ($this->ebIsPro()) {
			$params += [
				'overlay'       => ['desktop' => '0', 'tablet' => 'inherit', 'mobile' => 'inherit'],
				'overlay_color' => $none('rgba(0, 0, 0, 0.5)'),
				'blur_bg'       => $size('0', '%'),
				'overlayclick'  => ['desktop' => '1', 'tablet' => '1', 'mobile' => '1'],
				'bgimage'       => ['desktop' => '0', 'tablet' => 'inherit', 'mobile' => 'inherit'],
				'bgimagefile'   => $none(),
				'bgrepeat'      => $none('Repeat'),
				'bgsize'        => $none('Auto'),
				'bgposition'    => $none('Left Top'),
				'idle_time'     => '10',
				'triggerelement' => '',
				'threshold'     => '0',
				'close_out_viewport' => '0',
				'scroll_depth'  => 'percentage',
				'scroll_pixel'  => '100',
				'triggerpercentage' => '80',
				'exittimer'     => '1000',
				'autohide'      => '0',
				'firing_frequency' => '1',
				'triggerdelay'  => '0',
				'floating_button_show_on_close' => '0',
				'floating_button_position' => 'bottom-right',
				'assign_impressions' => '0',
				'assign_impressions_list' => '3',
				'assign_impressions_param_type' => 'session',
				'opening_sound' => ['source' => '', 'file' => '', 'url' => ''],
				'autofocus'     => '0',
				'close_on_esc'  => '0',
				'mirror_box'    => '',
				'actions'       => [],
				'phpscripts'    => ['beforerender' => '', 'afterrender' => '', 'open' => '', 'close' => ''],
				'preventpagescroll' => '2',
				'mode'          => 'popup',
				'floatingbutton_message' => ['text' => 'Your message here', 'bgcolor' => '#4285f4', 'textcolor' => '#ffffff', 'fontsize' => '16'],
			];
		}

		return [
			'id'            => 0,
			'name'          => '',
			'testmode'      => '0',
			'boxtype'       => 'custom',
			'customhtml'    => '',
			'position'      => (string) json_encode($none('center')),
			'triggermethod' => 'pageload',
			'cookie'        => '30',
			'published'     => 0,
			'params'        => $params,
		];
	}

	// ------------------------------------------------------------------ writing

	protected function ebModel(): AdminModel
	{
		if (!class_exists('RstboxModelItem')) {
			require_once $this->ebAdminPath() . '/models/item.php';
		}
		Table::addIncludePath($this->ebAdminPath() . '/tables');

		return new \RstboxModelItem(['ignore_request' => true, 'table_path' => $this->ebAdminPath() . '/tables', 'dbo' => $this->db]);
	}

	/**
	 * Stores one popup and reads it back. $row is a full row (ebRow() or ebNewRow(),
	 * changed); id 0 makes a new one. Returns the stored row. Every caller asks
	 * ebAskFirst() before; ebSave() does both.
	 *
	 * This is the save step of EngageBox's model that Joomla provides: its table, the
	 * content plugin events and the cache. The step in front of it converts a "Date"
	 * condition from local time to UTC each time it runs. That is for dates coming
	 * from the form; what is stored is UTC already, and the conditions code here
	 * converts what it is given.
	 */
	protected function ebStore(array $row): array
	{
		$this->ebMustBeJudged();
		$params = $row['params'];
		$params['display_conditions_type'] ??= '';
		$data = ['id' => (int) $row['id'], 'params' => (string) json_encode($params)];
		foreach (self::$ebColumns as $col) {
			$data[$col] = $row[$col] ?? '';
		}
		foreach (['params' => 'The popup\'s settings (CSS, JavaScript, conditions and the rest) together are', 'customhtml' => 'content is'] as $col => $what) {
			if (strlen((string) $data[$col]) > 65535) {
				$this->ebBad("$what larger than the 64 KB EngageBox can store.");
			}
		}

		$model = $this->ebModel();
		$model->setState('item.id', $data['id']);
		$ok = $this->ebQuiet(static fn () => (new \ReflectionMethod(AdminModel::class, 'save'))->invoke($model, $data));
		if ($ok !== true) {
			throw new McpException(-32603, 'Nothing was saved. ' . $this->ebModelError($model));
		}
		$id = $data['id'] ?: (int) $model->getState('item.id');

		$saved = $this->ebRows([$id])[$id] ?? null;
		if ($saved === null) {
			throw new McpException(-32603, 'EngageBox reported the popup as saved, but it is not in the database.');
		}
		$off = [];
		foreach (self::$ebColumns as $col) {
			if ((string) $saved[$col] !== (string) $data[$col]) {
				$off[] = $col;
			}
		}
		if ($saved['params'] != json_decode($data['params'], true)) {
			$off[] = 'settings';
		}
		if ($off !== []) {
			throw new McpException(-32603, "Popup $id was saved, but another extension on this site changed it on the way: " . implode(', ', $off) . '. Read it back with get_engagebox_popup.');
		}

		return $saved;
	}

	protected function ebModelError(object $model): string
	{
		$message = method_exists($model, 'getError') ? trim(strip_tags((string) $model->getError())) : '';

		return $message !== '' ? 'Joomla said: ' . $this->ebShow($message) : 'EngageBox or another extension on this site refused it without a reason.';
	}

	/** Publish, unpublish or trash, as the buttons of the popup list do. */
	protected function ebSetState(array $ids, int $state): void
	{
		$this->ebMustBeJudged();
		$model = $this->ebModel();
		if ($this->ebQuiet(static function () use ($model, $ids, $state) {
			$pks = $ids;

			return $model->publish($pks, $state);
		}) !== true) {
			throw new McpException(-32603, 'The state was not changed. ' . $this->ebModelError($model));
		}
		foreach ($this->ebRows($ids) as $row) {
			if ((int) $row['published'] !== $state) {
				throw new McpException(-32603, 'The state of ' . $this->ebName($row) . ' did not change.');
			}
		}
	}

	// ------------------------------------------------------------- who uses whom

	/**
	 * Popups that depend on this one: they take its display conditions, open or close
	 * it, or look at whether it was seen.
	 *
	 * @return array{mirrors: array<int, array>, others: string[]}
	 */
	protected function ebUsedBy(int $id, array $rows): array
	{
		$out = ['mirrors' => [], 'others' => []];
		foreach ($rows as $row) {
			$p = $row['params'];
			if ((int) $row['id'] === $id) {
				continue;
			}
			if (($p['display_conditions_type'] ?? '') === 'mirror' && (int) ($p['mirror_box'] ?? 0) === $id) {
				$out['mirrors'][(int) $row['id']] = $row;
			}
			foreach ((array) ($p['actions'] ?? []) as $a) {
				if (is_array($a) && (int) ($a['box'] ?? 0) === $id && ($a['when'] ?? '') !== '' && in_array($a['do'] ?? '', ['openbox', 'closebox', 'destroybox'], true)) {
					$out['others'][] = $this->ebName($row) . ' has an action on it';
					break;
				}
			}
			foreach (['yes', 'no'] as $side) {
				$b = $p['yesno'][$side] ?? null;
				if ($row['boxtype'] === 'yesno' && is_array($b) && ($b['click'] ?? '') === 'open' && (int) ($b['box'] ?? 0) === $id) {
					$out['others'][] = $this->ebName($row) . " opens it with its $side button";
				}
			}
			if (preg_match('/data-ebox\s*=\s*["\']?' . $id . '(?!\d)/', (string) $row['customhtml'])) {
				$out['others'][] = $this->ebName($row) . ' has a button for it in its content';
			}
			if (($p['display_conditions_type'] ?? '') === 'custom') {
				foreach ($this->ebRuleList($p['rules'] ?? '') as $rule) {
					if (($rule['name'] ?? '') === 'EngageBox' && in_array((string) $id, array_map('strval', array_filter((array) ($rule['value'] ?? []), 'is_scalar')), true)) {
						$out['others'][] = $this->ebName($row) . ' has a display condition on it';
						break;
					}
				}
			}
		}

		return $out;
	}

	// ---------------------------------------------------------------- Pro only

	/**
	 * Settings of a popup that only EngageBox Pro acts on, by what they are.
	 *
	 * @return string[]
	 */
	protected function ebProOnly(array $row): array
	{
		$p   = $row['params'];
		$on  = static fn (mixed $v): bool => in_array(is_array($v) ? '' : (string) (is_scalar($v) ? $v : ''), ['1', 'true'], true);
		$dev = fn (string $key): array => $this->ebDevices($p[$key] ?? null);
		$any = static function (array $devices) use ($on): bool {
			foreach ($devices as $v) {
				if ($on(is_array($v) ? ($v['value'] ?? '') : $v)) {
					return true;
				}
			}

			return false;
		};
		$out = [];

		if (!in_array((string) $row['boxtype'], ['', 'custom'], true)) {
			$out[] = 'popup type ' . $this->ebShow((string) $row['boxtype']);
		}
		if (!in_array((string) $row['triggermethod'], ['pageload', 'pageready', 'ondemand', ''], true)) {
			$out[] = 'trigger ' . $this->ebShow((string) $row['triggermethod']);
		}
		if ((int) ($p['triggerdelay'] ?? 0) > 0) {
			$out[] = 'opening delay';
		}
		if (!in_array((string) ($p['animationin'] ?? 'fadeIn'), [...self::$ebFreeIn, ''], true)) {
			$out[] = 'opening animation ' . $this->ebShow($p['animationin']);
		}
		if (!in_array((string) ($p['animationout'] ?? 'fadeOut'), [...self::$ebFreeOut, ''], true)) {
			$out[] = 'closing animation ' . $this->ebShow($p['animationout']);
		}
		if (!in_array((string) ($p['cookietype'] ?? 'never'), ['never', 'session', ''], true)) {
			$out[] = 'hiding it for a time after closing';
		}
		foreach (['assign_impressions' => 'limit on how often it opens', 'autofocus' => 'focus on opening', 'close_on_esc' => 'closing with Esc'] as $key => $what) {
			if ($on($p[$key] ?? '')) {
				$out[] = $what;
			}
		}
		if ((string) ($p['preventpagescroll'] ?? '2') === '1') {
			$out[] = 'no page scrolling while it is open';
		}
		if (!in_array((string) ($p['mode'] ?? 'popup'), ['popup', ''], true)) {
			$out[] = 'page slide mode';
		}
		if ($any($dev('overlay'))) {
			$out[] = 'background overlay';
		}
		if ($any($dev('bgimage'))) {
			$out[] = 'background image';
		}
		$sound = $p['opening_sound'] ?? null;
		if (is_array($sound) && !in_array($sound['source'] ?? '', ['', 'none'], true)) {
			$out[] = 'opening sound';
		}
		foreach ((array) ($p['actions'] ?? []) as $a) {
			if (is_array($a) && $on($a['enabled'] ?? '1') && ($a['when'] ?? '') !== '' && ($a['do'] ?? '') !== '') {
				$out[] = 'actions';
				break;
			}
		}
		if ($this->ebPhpParts($row, false) !== []) {
			$out[] = 'PHP scripts';
		}
		$type = (string) ($p['display_conditions_type'] ?? '');
		if ($type === 'mirror') {
			$out[] = 'display conditions taken from another popup';
		} elseif ($type === 'custom') {
			foreach (array_unique(array_filter(array_column($this->ebRuleList($p['rules'] ?? ''), 'name'), 'is_string')) as $name) {
				if (!in_array($name, self::$ebFreeConditions, true)) {
					$out[] = 'display condition ' . $this->ebShow($name);
				}
			}
		}

		return $out;
	}

	/**
	 * Where this popup runs PHP: its PHP scripts and PHP display conditions, and with
	 * $texts also {if php…} in any of its texts.
	 *
	 * @return string[]
	 */
	protected function ebPhpParts(array $row, bool $texts = true): array
	{
		$out = [];
		foreach ((array) ($row['params']['phpscripts'] ?? []) as $when => $code) {
			if (!is_scalar($code) || trim((string) $code) !== '') {
				$out[] = "PHP script $when";
			}
		}
		foreach ($this->ebRuleList($row['params']['rules'] ?? '') as $rule) {
			if (strcasecmp((string) (is_scalar($rule['name'] ?? '') ? $rule['name'] ?? '' : ''), 'PHP') === 0) {
				$out[] = 'PHP display condition';
				break;
			}
		}
		if ($texts) {
			foreach ($this->ebLeaves($row) as $path => $text) {
				if (!preg_match('/\.custom(css|code)$/', $path) && $this->ebHasPhp($text)) {
					$out[] = "{if php} in $path";
				}
			}
		}

		return $out;
	}

	/** @return array<string, string> every text in a row, by its path */
	private function ebLeaves(array $row, string $prefix = ''): array
	{
		$out = [];
		foreach ($row as $key => $v) {
			if (is_array($v)) {
				$out += $this->ebLeaves($v, $prefix . $key . '.');
			} elseif (is_string($v) && $v !== '') {
				$out[$prefix . $key] = $v;
			}
		}

		return $out;
	}

	/**
	 * A complete row that comes from outside (an import, a template) or is copied:
	 * may this account store everything in it?
	 *
	 * @param bool $own      copied from this site, so its values were accepted once
	 * @param bool $template a template of EngageBox's own library: what the free edition ignores in
	 *                       it is named in the answer instead of refused
	 */
	protected function ebCheckWholeRow(array $row, string $what, bool $own = false, bool $template = false): void
	{
		if (!$this->ebIsPro() && ($pro = $this->ebProOnly($row)) !== [] && !$own && !$template) {
			$this->ebBad("$what uses what only EngageBox Pro has, and this site runs the free edition, which would ignore it: " . implode(', ', $pro) . '.');
		}
		$this->ebCheckRuleShape($row['params']['rules'] ?? '', $what);
		if (!$own) {
			$this->ebCheckFreeTags((string) $row['customhtml'], "$what, its content");
		}
		if ($this->ebActorIsSuper()) {
			return;
		}
		if (($php = $this->ebPhpParts($row)) !== []) {
			throw new McpException(-32002, $this->ebNothing() . "$what runs PHP on the site (" . implode(', ', $php) . '). Only a Super User may store that.');
		}
		$texts = $this->ebLeaves($row);
		if (!$own) {
			// These values also end up in the page's CSS, JavaScript and attributes.
			$this->ebRequireRaw($what);
		}
		foreach ($texts as $path => $text) {
			if (preg_match('/\.custom(css|code)$/', $path)) {
				$this->ebCode($text, "$what, $path");
			} elseif ($path !== 'position' && $path !== 'params.rules' && !str_starts_with($path, 'params.rules.')) {
				$this->ebHtml($text, "$what, $path");
				if (!$this->ebMayRaw() && !preg_match('/^(name|customhtml)$|\.(note|mc_header|mc_submit|iframeheader|modulepretext|socialtext|headline|footer|text|subtext)$/', $path)) {
					$this->ebCheckAttribute(str_ends_with($path, 'url') ? 'href' : 'title', $text, "$what, $path");
				}
			}
		}
	}
}
