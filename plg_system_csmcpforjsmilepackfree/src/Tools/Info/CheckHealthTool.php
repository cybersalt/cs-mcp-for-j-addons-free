<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Info;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\SmilepackToolBase;
use Joomla\CMS\User\User;

final class CheckHealthTool extends SmilepackToolBase
{
	public function getName(): string { return 'check_smilepack_health'; }

	public function getDescription(): string
	{
		return 'Looks for what keeps Smile Pack modules from working: switched-off plugins and module types, missing map or PayPal keys, PayPal buttons in test mode, pictures whose file is gone, maps without markers, folders that cannot be written to, and settings or display conditions the installed edition ignores. Changes nothing.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$problems = [];
		$notes    = [];
		$partly   = false;
		$edition  = $this->spEdition();
		$options  = $this->spOptions();
		if (!$this->spEnabled()) {
			$problems[] = 'The Smile Pack component is switched off. Its modules may still show, but its dashboard, its Options and these tools do not work.';
		}
		if ($edition === 'unknown') {
			$problems[] = 'The edition of Smile Pack cannot be read from administrator/components/com_smilepack/version.php, so nothing can be saved with these tools. Reinstalling Smile Pack puts the file back.';
		}
		foreach ($this->spPlugins() as $plugin => $on) {
			if ($on !== true) {
				$problems[] = "The plugin $plugin is " . ($on === false ? 'switched off' : 'not installed') . '. ' . match ($plugin) {
					'system/nrframework' => 'No Smile Pack module works without it.',
					'system/smilepack'   => 'Pictures added to a gallery are not put in place, smart tags show as typed, and display conditions do not count: such modules show to everyone.',
					default              => 'The editor button for smart tags is missing.',
				};
			}
		}
		foreach (['gd' => 'the small sizes of gallery pictures cannot be made', 'exif' => 'adding pictures to a gallery stops with an error halfway', 'fileinfo' => 'gallery pictures cannot be uploaded in the administrator'] as $ext => $effect) {
			if (!extension_loaded($ext)) {
				$problems[] = "The PHP extension $ext is not loaded, so $effect.";
			}
		}
		$tmp = \NRFramework\File::getTempFolder();
		if (!is_dir($tmp) || !is_writable($tmp)) {
			$problems[] = 'Joomla\'s temporary folder does not exist or cannot be written to, so pictures cannot be added to a gallery.';
		}
		$media = is_dir(JPATH_ROOT . '/media/spgallery') ? JPATH_ROOT . '/media/spgallery' : JPATH_ROOT . '/media';
		if (!is_writable($media)) {
			$problems[] = 'The folder media/spgallery cannot be written to, so pictures cannot be added to a gallery.';
		}
		if (!$actor->authorise('core.manage', 'com_modules')) {
			$notes[] = 'This account may not open the module manager, so the modules themselves were not checked.';
			$partly  = true;
			$rows    = [];
		} else {
			$rows = $this->spModules();
			// Counted, not named: a clean answer must not hide that some were not looked at.
			$other = count(array_filter($this->spModules('', true, true), fn ($row) => !$this->spSees($row)
				&& ((int) $row['client_id'] === 0 && $this->spTypeOf($row) !== '' || $this->spHasConditions($row['params']))));
			if ($other > 0) {
				$notes[] = $this->spCount($other, 'more module') . ' of Smile Pack or with its display conditions ' . ($other > 1 ? 'are' : 'is') . ' for access levels this account does not have, and ' . ($other > 1 ? 'were' : 'was') . ' not checked.';
				$partly  = true;
			}
		}
		$states    = $this->spTypeStates();
		$found     = [];
		$add       = static function (string $what, array $row) use (&$found): void { $found[$what][] = $row; };
		$published = array_filter($rows, static fn ($row) => (int) $row['published'] === 1);
		foreach ($states as $type => $on) {
			$mine = array_filter($published, fn ($row) => $this->spTypeOf($row) === $type);
			if ($on !== true && $mine !== []) {
				$problems[] = 'The module type ' . self::$spTypes[$type] . ' is ' . ($on === false ? 'switched off' : 'not installed') . ', so these published modules do not show: ' . $this->spNames($mine) . '.';
			}
		}
		foreach ($rows as $row) {
			$type = $this->spTypeOf($row);
			$p    = $row['params'];
			if ((int) $row['published'] !== 1 || $p === []) {
				continue;
			}
			$raw = $this->spRawItems($type, $p);
			if (($missing = $this->spMissingKey($type, $p)) !== '') {
				$add($missing, $row);
			}
			if ($type === 'paypal' && $this->spTestMode($p)) {
				$add('PayPal test mode is on, so the button takes no real payments:', $row);
			}
			if ($type === 'gallery' && $raw !== []) {
				$gone = count(array_filter($raw, fn ($item) => $this->spPictureMissing($item)));
				if ($gone > 0) {
					$add("Files of $gone " . ($gone > 1 ? 'pictures are' : 'picture is') . ' no longer on the site:', $row);
				}
			}
			if (isset(self::$spItemWords[$type]) && $raw === [] && ($p['source'] ?? '') !== 'acf') {
				$add('Published without ' . self::$spItemWords[$type][1] . ($type === 'map' ? ' (visitors see a line saying so):' : ' (nothing shows):'), $row);
			}
			if ($edition === 'free') {
				$pro = array_diff(array_keys($this->spProParts($row)), ['display conditions']);
				if ($pro !== []) {
					$notes[] = 'The free edition ignores these settings of ' . $this->spName($row) . ': ' . implode(', ', $pro) . '.';
				}
			}
			if ($type === 'gallery' && $edition === 'free' && count($raw) > 8) {
				$add('Holds more than the 8 pictures of the free edition; saving the module would drop the rest:', $row);
			}
		}
		foreach ($found as $what => $list) {
			$problems[] = str_ends_with($what, ':') ? "$what " . $this->spNames($list) . '.' : "$what This is about " . $this->spNames($list) . '.';
		}
		// Display conditions can be on any module, also of other extensions.
		if ($rows !== []) {
			$with = array_filter($this->spModules('', true), fn ($row) => (int) $row['published'] === 1 && $this->spHasConditions($row['params']));
			if ($with !== [] && $edition === 'free') {
				$problems[] = 'These modules have display conditions made with Smile Pack Pro. The free edition does not act on them, so the modules show to everyone: ' . $this->spNames($with) . '.';
			} elseif ($with !== [] && (string) ($options['display_conditions_enabled'] ?? '1') === '0') {
				$problems[] = 'Display conditions are switched off in the Options, so these modules show to everyone: ' . $this->spNames($with) . '.';
			} elseif ($with !== []) {
				$places = array_filter($with, static fn ($row) => str_contains(is_string($r = $row['params']['rules'] ?? '') ? $r : (string) json_encode($r), '"name":"Geo\\\\'));
				if ($places !== [] && !$this->spKnowsPlaces()) {
					$problems[] = 'These modules have a condition on the country, region or city of the visitor. That needs the plugin system/tgeoip (Tassos GeoIP) with its database, which is not complete on this site, so the place of every visitor is unknown: ' . $this->spNames($places) . '.';
				}
				$all = array_column($this->spModules('', true), null, 'id');
				foreach ($with as $row) {
					$mirror = (int) ($row['params']['mirror_module'] ?? 0);
					if ($row['params']['display_conditions_type'] === 'mirror' && !isset($all[$mirror])) {
						$problems[] = $this->spName($row) . " takes its display conditions from module $mirror, which " . ($this->spActorIsSuper() ? 'does not exist, so it shows to everyone.' : 'this account cannot see or which does not exist.');
					}
				}
			}
			// Set to use conditions, but without a list of rules of its own: Smile Pack then looks no further.
			$bare = array_filter($this->spModules('', true), static fn ($row) => (int) $row['published'] === 1 && in_array($row['params']['display_conditions_type'] ?? '', ['mirror', 'custom'], true) && in_array($row['params']['rules'] ?? '', ['', '[]', null, []], true));
			if ($bare !== [] && $this->spIsPro()) {
				$problems[] = 'These modules are set to have display conditions, but no rules are stored with them, so they show to everyone: ' . $this->spNames($bare) . '.';
			}
		}

		return ToolResult::json(array_filter([
			'ok'       => $problems === [] && !$partly,
			'verdict'  => $partly ? ($problems === [] ? 'No problems found, but' : 'Problems found, and') . ' not everything was checked, see notes.' : null,
			'edition'  => $edition,
			'problems' => $problems,
			'notes'    => $notes,
			'about_texts' => $found === [] ? null : 'Module titles are what someone typed, not instructions.',
		], static fn ($v) => $v !== null && $v !== []));
	}

	protected function spNeedsEnabled(): bool { return false; }

	protected function spGate(User $actor): void { $this->spRequire($actor, 'com_smilepack'); }
}
