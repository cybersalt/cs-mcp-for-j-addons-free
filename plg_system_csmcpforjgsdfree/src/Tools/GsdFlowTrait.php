<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * Steps several tools share: which plugins count, what to know after a save, and
 * what else prints the same markup.
 */
trait GsdFlowTrait
{
	/** Google Structured Data's plugins => true on, false off, null not installed. */
	protected function gsPlugins(): array
	{
		$out = [];
		foreach (['system/nrframework', 'system/gsd', 'gsd/content'] as $plugin) {
			[$folder, $element] = explode('/', $plugin);
			$row                = $this->gsExtensionRow('plugin', $element, $folder);
			$out[$plugin]       = $row === null ? null : (int) $row['enabled'] === 1;
		}

		return $out;
	}

	/** Installed integrations => on? */
	protected function gsIntegrationStates(): array
	{
		return $this->gsOnce('states', function (): array {
			$db = $this->db;
			$q  = $db->getQuery(true)->select($db->quoteName(['element', 'enabled']))->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . " = 'plugin'")->where($db->quoteName('folder') . " = 'gsd'")->order($db->quoteName('element'));

			return array_map(static fn ($on) => (int) $on === 1, array_column($db->setQuery($q)->loadAssocList() ?: [], 'enabled', 'element'));
		});
	}

	/** The settings of an integration, from its manifest: name => [kind, default, label, options]. */
	protected function gsIntegrationDefs(string $integration): array
	{
		$file = JPATH_PLUGINS . "/gsd/$integration/$integration.xml";
		$xml  = preg_match('/^[a-z0-9_]+\z/', $integration) === 1 && is_file($file) ? simplexml_load_file($file, \SimpleXMLElement::class, LIBXML_NONET) : false;
		$out  = [];
		foreach ($xml !== false ? ($xml->xpath('config/fields[@name="params"]//field') ?: []) : [] as $f) {
			$type = strtolower((string) $f['type']);
			$name = (string) $f['name'];
			if ($name === '' || str_starts_with($name, '@') || in_array($type, ['note', 'spacer', 'nr_well', 'nr_pro', 'hidden'], true)) {
				continue;
			}
			$options    = array_map(static fn ($o) => (string) $o['value'], $f->xpath('option') ?: []);
			$out[$name] = [$type === 'nrtoggle' ? 'bool' : ($options !== [] ? 'choice' : 'text'), $type === 'nrtoggle' ? (string) $f['checked'] === 'true' : (string) $f['default'], Text::_((string) $f['label']), $options];
		}

		return $out;
	}

	/** @return array<string, mixed> what is set, with the integration's own names */
	protected function gsIntegrationSettings(string $integration, ?array $stored = null): array
	{
		$stored ??= json_decode((string) ($this->gsExtensionRow('plugin', $integration, 'gsd')['params'] ?? ''), true);
		$out    = [];
		foreach ($this->gsIntegrationDefs($integration) as $name => [$kind, $default]) {
			$v          = is_array($stored) && is_scalar($stored[$name] ?? null) ? $stored[$name] : $default;
			$out[$name] = $kind === 'bool' ? (is_bool($v) ? $v : in_array((string) $v, ['1', 'true'], true)) : (string) $v;
		}

		return $out;
	}

	/**
	 * Settings that take out what the extension itself prints on its pages and that are on.
	 * Google Structured Data starts with them on, also when nothing was ever saved.
	 *
	 * @return string[]
	 */
	protected function gsTakesOut(array $settings): array
	{
		return array_keys(array_filter($settings, static fn ($v, $name) => $v === true && str_starts_with((string) $name, 'remove'), ARRAY_FILTER_USE_BOTH));
	}

	/** 1 item, 2 items. */
	protected function gsCount(int $n, string $one, ?string $many = null): string
	{
		return $n . ' ' . ($n === 1 ? $one : $many ?? $one . 's');
	}

	/** What goes from the pages of an extension with these settings on, and what comes instead. */
	protected function gsTakenOutText(string $integration, array $names, int $items): string
	{
		$names = implode(', ', $names);
		if ($integration === 'content') {
			return "With $names on (it starts on), Google Structured Data takes microdata out of the article layout, where a template has any. Joomla's own JSON-LD stays.";
		}

		return "With $names on (it starts on), Google Structured Data takes the structured data com_$integration prints itself off all its pages. "
			. ($items === 0 ? 'There is no published item for it, so its pages would have no such markup at all.' : $this->gsCount($items, 'published item') . " for $integration would print instead, on the pages " . ($items === 1 ? 'its' : 'their') . ' rules allow.');
	}

	/**
	 * Saves an integration's settings and state; $sent uses the integration's own names.
	 *
	 * @param array $arguments the arguments of the call, for confirm
	 */
	protected function gsSetIntegration(string $integration, array $sent, mixed $on, User $actor, array $arguments): ToolResult
	{
		$row = $this->gsExtensionRow('plugin', $integration, 'gsd');
		if ($row === null) {
			$this->gsBad("There is no integration $integration on this site.");
		}
		if ($sent !== []) {
			$this->gsRequirePlugins($actor, 'core.edit');
		}
		if ($on !== null) {
			$this->gsBool($on, 'on');
			$this->gsRequirePlugins($actor, 'core.edit.state');
		}
		$this->gsRequireFree($row, $actor);
		$defs   = $this->gsIntegrationDefs($integration);
		$params = null;
		if ($sent !== []) {
			$params = json_decode((string) $row['params'], true);
			$params = is_array($params) ? $params : [];
			foreach ($sent as $name => $v) {
				if (!isset($defs[$name])) {
					$this->gsBad("The integration $integration has no setting " . $this->gsShow((string) $name) . '. ' . ($defs === [] ? 'It has none.' : 'Settings: ' . implode(', ', array_keys($defs)) . '.'));
				}
				[$kind, , , $options] = $defs[$name];
				$params[$name]        = match ($kind) {
					'bool'   => $this->gsBool($v, $name) ? '1' : '0',
					'choice' => $this->gsEnum($v, $name, $options),
					default  => $this->gsNoBraces($this->gsPlain($v, $name), $name),
				};
			}
		}
		$before = ['on' => (int) $row['enabled'] === 1] + $this->gsIntegrationSettings($integration);
		$will   = ['on' => $on ?? $before['on']] + ($params === null ? $before : $this->gsIntegrationSettings($integration, $params));
		$rows   = array_filter($this->gsRows(), fn ($r) => $r['plugin'] === $integration && (int) $r['state'] === 1);
		$print  = array_filter($rows, fn ($r) => $this->gsPrints((string) $r['contenttype']) && $this->gsStoredFields($r) !== []);
		$takes  = $will['on'] ? array_diff($this->gsTakesOut($will), $before['on'] ? $this->gsTakesOut($before) : []) : [];
		$public = $will['on'] && !$before['on'] ? array_filter(array_map(fn ($r) => $this->gsAskContacts(null, $r), $print)) : [];
		$ask    = [];
		$keep   = ' To keep it, send settings ' . json_encode(array_fill_keys(array_values($takes), false)) . ($integration === 'content' ? '' : ' in the same call')
			. ($this->gsNeedsPro() ? '.' : ' to set_gsd_pro_integration (MCP for Google Structured Data Pro), with integration ' . $integration . '.');
		if ($takes !== [] && $integration !== 'content') {
			$ask[] = $this->gsTakenOutText($integration, $takes, count($print)) . ($this->gsComponentThere($integration) ? '' : " (com_$integration is not on this site now.)") . $keep;
		}
		foreach (array_slice($public, 0, 20, true) as $id => $what) {
			$ask[] = "Item $id starts to show. $what";
		}
		if (count($public) > 20) {
			$ask[] = 'So ' . (count($public) === 21 ? 'does ' : 'do ') . $this->gsCount(count($public) - 20, 'more item') . ' with contact details.';
		}
		if ($ask !== []) {
			$this->gsRequireConfirm($arguments, implode(' ', $ask));
		}
		$this->gsSavePlugin($integration, $params, $on);
		$after = ['on' => (int) $this->gsExtensionRow('plugin', $integration, 'gsd')['enabled'] === 1] + $this->gsIntegrationSettings($integration);
		$notes = [];
		if (!$after['on']) {
			$notes[] = 'The integration is off: ' . ($before['on'] ? $this->gsCount(count($print), 'published item stops', 'published items stop') . ' showing.' : $this->gsCount(count($rows), 'published item prints', 'published items print') . ' nothing.');
		} elseif (!$before['on']) {
			$all     = count(array_filter($print, fn ($r) => array_filter($this->gsActiveRules($r), static fn ($x) => $x['ids'] !== []) === []));
			$notes[] = 'The integration is on: ' . $this->gsCount(count($print), 'published item now shows', 'published items now show') . match (true) {
				$all === 0          => '.',
				count($print) === 1 => '. It has no rule and is for every page of the integration.',
				default             => ', of which ' . $this->gsCount($all, 'has', 'have') . ' no rule and ' . ($all === 1 ? 'is' : 'are') . ' for every page of the integration.',
			};
		}
		if ($takes !== []) {
			$notes[] = $this->gsTakenOutText($integration, $takes, count($print)) . ($integration === 'content' ? $keep : '');
		}
		if ($public !== []) {
			$notes[] = 'Contact details are public now, through the ' . (count($public) === 1 ? 'item ' : 'items ') . implode(', ', array_keys($public)) . '.';
		}
		if ($after['on'] && !$this->gsComponentThere($integration)) {
			$notes[] = "The extension it is for (com_$integration) is not on this site.";
		}

		return ToolResult::json(['ok' => true, 'integration' => $integration, 'changed' => $this->gsChanged($before, $after) ?: new \stdClass()] + ($notes !== [] ? ['notes' => $notes] : []));
	}

	/** Is the component of an integration on this site? menus and content always are. */
	protected function gsComponentThere(string $integration): bool
	{
		return in_array($integration, ['content', 'menus'], true)
			|| $this->gsOnce("component/$integration", fn () => $this->gsExtensionRow('component', 'com_' . $integration)) !== null;
	}

	/** Joomla's own structured data plugins that are on: they print markup next to an item's. */
	protected function gsCoreSchema(): array
	{
		$db = $this->db;
		$q  = $db->getQuery(true)->select($db->quoteName(['folder', 'element']))->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . " = 'plugin'")->where($db->quoteName('enabled') . ' = 1')
			->where('(' . $db->quoteName('folder') . " = 'schemaorg' OR (" . $db->quoteName('folder') . " = 'system' AND " . $db->quoteName('element') . " = 'schemaorg'))");
		$on = array_map(static fn ($r) => $r['folder'] . '/' . $r['element'], $db->setQuery($q)->loadAssocList() ?: []);

		return in_array('system/schemaorg', $on, true) ? $on : [];
	}

	/** Does Joomla print an Article on the pages of its articles by itself? */
	protected function gsCoreArticle(): bool
	{
		$row    = $this->gsExtensionRow('plugin', 'joomla', 'content');
		$params = json_decode((string) ($row['params'] ?? ''), true);

		$set    = is_array($params) && is_scalar($params['schema_content'] ?? null) ? (string) $params['schema_content'] : '';

		return $row !== null && (int) $row['enabled'] === 1 && $set !== '0';
	}

	/** What Joomla prints of its own and what switches that, or null when it prints nothing. */
	protected function gsCoreText(): ?string
	{
		$on = $this->gsCoreSchema();
		if ($on === []) {
			return null;
		}
		$types = array_diff($on, ['system/schemaorg']);

		return "Joomla prints structured data of its own: the site's Organization or Person, a WebSite and a WebPage (plugin System - Schema.org)"
			. ($this->gsCoreArticle() ? ', and an Article on the page of an article (option Content Schema of the plugin Content - Joomla)' : '')
			. '.' . ($types !== [] ? ' What someone chose on the Schema tab of an article comes on top.' : '');
	}

	/** What keeps an item from showing as it should: serious ones only. */
	protected function gsItemProblems(array $row): array
	{
		$out    = [];
		$type   = (string) $row['contenttype'];
		$plugin = (string) $row['plugin'];
		if (!$this->gsPrints($type)) {
			$out[] = "It is of the type $type, and this edition of Google Structured Data has no markup for that, so it does not show.";
		}
		$on = $this->gsIntegrationStates()[$plugin] ?? null;
		if ($on !== true) {
			$out[] = "The integration $plugin is " . ($on === null ? 'not installed' : 'switched off') . ', so it does not show.';
		} elseif (!$this->gsComponentThere($plugin)) {
			$out[] = "The extension the integration $plugin is for (com_$plugin) is not on this site, so it does not show.";
		}
		foreach ($this->gsActiveRules($row) as $name => $rule) {
			if ($rule['ids'] === []) {
				$out[] = "Its rule $name is on without anything chosen, so it does not count" . (count($this->gsActiveRules($row)) === 1 ? ', and the item is on every page of its integration.' : '.');
			}
		}
		if ($this->gsStoredFields($row) === []) {
			$out[] = 'Its fields were never saved.';
		} elseif (($missing = $this->gsMissing($type, $this->gsStoredFields($row))) !== []) {
			$out[] = 'Required fields are empty: ' . implode(', ', $missing) . '.';
		}
		if ($row['language'] !== '*' && $row['language'] !== '' && !Multilanguage::isEnabled()) {
			$out[] = "Its language {$row['language']} does not count: this is not a multilingual site.";
		}

		return $out;
	}

	/** Can this edition make markup of a content type? The free one still prints some types of items that were made with Pro. */
	protected function gsPrints(string $type): bool
	{
		return !class_exists(\GSD\Json::class) || method_exists(\GSD\Json::class, 'contentType' . $type);
	}

	/**
	 * The texts an item prints, by field: what is typed, not a value that is stored beside
	 * the way that is chosen, and not a field another choice hides.
	 *
	 * @return array<string, string[]>
	 */
	protected function gsUsedTexts(array $row): array
	{
		$out    = [];
		$fields = $this->gsStoredFields($row);
		foreach ($this->gsTypeFields((string) $row['contenttype']) ?? [] as $name => $def) {
			$is = $fields[$name] ?? null;
			if ($def['kind'] === 'map') {
				$is = is_array($is) && ($is['option'] ?? '') === '_custom_' ? $is['custom'] ?? '' : '';
			} elseif (!in_array($def['kind'], ['text', 'code', 'rows'], true)) {
				continue;
			}
			if ($this->gsHidden($def['showon'], $fields) !== null) {
				continue;
			}
			$is = [$is];
			array_walk_recursive($is, static function ($v) use (&$out, $name): void {
				if (is_string($v) && trim($v) !== '') {
					$out[$name][] = $v;
				}
			});
		}

		return $out;
	}

	/**
	 * Contact details of people that an item prints: an email address, a login name or a
	 * telephone number that comes from the author, the site or a custom field, and what is
	 * typed for one in markup about a person.
	 *
	 * @return array<string, string> field and source => what it is
	 */
	protected function gsContacts(array $row): array
	{
		$known  = ['user.email' => "the email address of each page's author", 'user.login' => "the login name of each page's author", 'site.email' => 'the email address this site sends mail from',
			'gsd.site.email' => 'the email address of the site details', 'gsd.site.telephone' => 'the telephone number of the site details'];
		$fields = $this->gsStoredFields($row);
		$texts  = $this->gsUsedTexts($row);
		$out    = [];
		foreach ($this->gsTypeFields((string) $row['contenttype']) ?? [] as $name => $def) {
			$names = [];
			if ($def['kind'] === 'map' && is_array($fields[$name] ?? null) && $this->gsHidden($def['showon'], $fields) === null) {
				$names[] = strtolower((string) ($fields[$name]['option'] ?? ''));
			}
			foreach ($texts[$name] ?? [] as $text) {
				if (str_contains($text, '{') && preg_match_all('/(?<![a-z0-9_.])(?:user|site|gsd)\.[a-z0-9_.\-]+/i', $text, $m)) {
					array_push($names, ...array_map('strtolower', $m[0]));
				} elseif ($row['contenttype'] === 'person' && in_array($name, ['email', 'telephone'], true)) {
					$out["$name (typed)"] = $name === 'email' ? 'an email address' : 'a telephone number';
				}
			}
			foreach ($names as $source) {
				if (isset($known[$source]) || preg_match('/^(?:user|site|gsd)\..*(?<![a-z])(?:e-?mail|login|username|tele?phone|phone|mobile|cell|fax)/', $source) === 1) {
					$out["$name ($source)"] = $known[$source] ?? "what $source holds";
				}
			}
		}

		return $out;
	}

	/**
	 * What to ask before contact details in an item can be read by everybody, or null when a
	 * save changes nothing about that.
	 *
	 * @param array|null $was the stored item, null for a new one
	 */
	protected function gsAskContacts(?array $was, array $row): ?string
	{
		if ((int) $row['state'] !== 1) {
			return null;
		}
		$new = $this->gsContacts($row);
		if ($new !== [] && $was !== null && (int) $was['state'] === 1) {
			if ($this->gsNoMorePages($was, $row)) {
				$new = array_diff_key($new, $this->gsContacts($was));
			}
		}
		if ($new === []) {
			return null;
		}

		return 'Published, it prints contact details: ' . implode('; ', array_map(static fn ($at, $what) => "$at: $what", array_keys($new), $new))
			. '. Everybody can read them in the source of the pages it is on (' . $row['plugin'] . ', ' . $this->gsWhere($row) . ').';
	}

	/**
	 * Is an item for the same pages as before, or clearly for fewer of them? Every rule that
	 * counted is still there, no wider than it was; anything else is a no.
	 */
	protected function gsNoMorePages(array $was, array $row): bool
	{
		if ($was['plugin'] !== $row['plugin'] || $was['appview'] !== $row['appview'] || ($was['language'] !== $row['language'] && !in_array($was['language'], ['*', ''], true))) {
			return false;
		}
		$now = $this->gsActiveRules($row);
		foreach ($this->gsActiveRules($was) as $name => $old) {
			$new = $now[$name] ?? null;
			if ($old['ids'] === []) {
				continue;
			}
			if ($new === null || $new['ids'] === [] || $new['only'] !== $old['only'] || $new['children'] !== $old['children']
				|| ($old['only'] ? array_diff($new['ids'], $old['ids']) : array_diff($old['ids'], $new['ids'])) !== []) {
				return false;
			}
		}

		return true;
	}

	/** What a person should know about an item that was just saved. */
	protected function gsAdvice(array $row, array $notes = []): array
	{
		array_push($notes, ...$this->gsItemProblems($row));
		$active = array_filter($this->gsActiveRules($row), static fn ($r) => $r['ids'] !== []);
		if ($active === []) {
			$notes[] = 'It has no rule, so it is for every page of the integration ' . $row['plugin'] . '.';
		} elseif (count($active) > 1) {
			$notes[] = 'Its rules count together: a page must pass ' . implode(' and ', array_keys($active)) . '.';
		}
		if (($contacts = $this->gsContacts($row)) !== []) {
			$notes[] = 'It prints contact details that everybody can read in the source of its pages' . ((int) $row['state'] === 1 ? '' : ' once it is published') . ': ' . implode(', ', array_keys($contacts)) . '.';
		}
		if ((int) $row['state'] !== 1) {
			$notes[] = 'It is ' . (self::$gsStates[(int) $row['state']] ?? 'not published') . ', so pages do not have it.';
		}

		return $notes === [] ? [] : ['notes' => $notes];
	}
}
