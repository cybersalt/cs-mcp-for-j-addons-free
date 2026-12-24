<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/**
 * Publishing rules: on which pages of an integration an item prints its markup.
 *
 * Which rules there are comes from the integration's own form file. Rules are
 * combined: a page must pass all of them. Without a rule the item is on every page
 * of its integration. A rule that is on without anything chosen counts for nothing
 * on the page, so it is refused here.
 */
trait GsdRulesTrait
{
	protected static array $gsShows = ['all' => '0', 'only' => '1', 'except' => '2'];

	protected static array $gsChildren = ['no' => '0', 'also' => '1', 'only' => '2'];

	protected static array $gsRuleCache = [];

	/**
	 * The rules an integration has: name => what it picks from.
	 *
	 * @return array<string, array{label: string, children: bool, params: array<string, string>}>
	 */
	protected function gsRuleDefs(string $plugin, string $view): array
	{
		$key = "$plugin/$view";
		if (isset(self::$gsRuleCache[$key])) {
			return self::$gsRuleCache[$key];
		}
		$file = $this->gsRuleFile($plugin, $view);
		$xml  = $file !== null ? simplexml_load_file($file, \SimpleXMLElement::class, LIBXML_NONET) : false;
		$out  = [];
		foreach ($xml !== false ? ($xml->xpath('//fields[@name="assignments"]//fields[field[@name="assignment_state"]]') ?: []) : [] as $rule) {
			$params = [];
			foreach ($rule->xpath('fields[@name="params"]/field') ?: [] as $p) {
				$params[(string) $p['name']] = (string) $p['default'] !== '' ? (string) $p['default'] : '0';
			}
			$out[(string) $rule['name']] = [
				'label'    => Text::_((string) $rule->field[0]['label']),
				'children' => isset($params['inc_children']),
				'params'   => $params,
			];
		}

		return self::$gsRuleCache[$key] = $out;
	}

	protected function gsRuleFile(string $plugin, string $view): ?string
	{
		if (preg_match('/^[a-z0-9_]+\z/', $plugin) !== 1) {
			return null;
		}
		foreach ([preg_match('/^[a-z0-9_]+\z/', $view) === 1 ? $view : 'assignments', 'assignments'] as $name) {
			$file = JPATH_PLUGINS . "/gsd/$plugin/form/$name.xml";
			if (is_file($file)) {
				return $file;
			}
		}

		return null;
	}

	/** What the form stores for an item without rules. */
	protected function gsDefaultRules(string $plugin, string $view): array
	{
		$out = [];
		foreach ($this->gsRuleDefs($plugin, $view) as $name => $def) {
			$out[$name] = ['assignment_state' => '0'] + ($def['params'] !== [] ? ['params' => $def['params']] : []);
		}

		return $out;
	}

	// ----------------------------------------------------------------- writing

	/**
	 * Puts the sent rules over the stored ones; a rule that is not sent stays.
	 *
	 * @param string[] $notes gets what could not be checked
	 */
	protected function gsApplyRules(mixed $sent, string $plugin, string $view, array $stored, array &$notes): array
	{
		$defs = $this->gsRuleDefs($plugin, $view);
		if (!is_array($sent) || $sent === [] || array_is_list($sent)) {
			$this->gsBad('rules must be an object such as {"' . (array_key_first($defs) ?? 'article') . '": {"show": "only", "ids": [5]}}; got ' . $this->gsShow($sent) . '.');
		}
		foreach ($sent as $name => $rule) {
			$label = "rules.$name";
			$def   = $defs[$name] ?? null;
			if ($def === null) {
				$this->gsBad('The integration ' . $plugin . ' has no rule ' . $this->gsShow((string) $name) . '. Rules: ' . implode(', ', array_keys($defs)) . '.');
			}
			$known = ['show', 'ids', ...($def['children'] ? ['children'] : [])];
			if (!is_array($rule) || !isset($rule['show']) || array_diff(array_keys($rule), $known) !== []) {
				$this->gsBad("$label must be an object with " . implode(', ', $known) . '; got ' . $this->gsShow($rule) . '.');
			}
			$show  = $this->gsEnum($rule['show'], "$label.show", array_keys(self::$gsShows));
			$store = ['assignment_state' => self::$gsShows[$show]];
			if ($show === 'all') {
				if (count($rule) > 1) {
					$this->gsBad("$label: ids go with show only or except.");
				}
			} else {
				$now                = is_array($stored[$name]['selection'] ?? null) ? array_map('strval', $stored[$name]['selection']) : [];
				$store['selection'] = $this->gsRuleIds($rule['ids'] ?? [], $plugin, $view, (string) $name, $label, $now, $notes);
			}
			$params = $def['params'];
			foreach ($params as $key => $default) {
				$was          = $stored[$name]['params'][$key] ?? null;
				$params[$key] = is_scalar($was) && $show !== 'all' ? (string) $was : $default;
			}
			if (isset($rule['children'])) {
				$params['inc_children'] = self::$gsChildren[$this->gsEnum($rule['children'], "$label.children", array_keys(self::$gsChildren))];
			}
			$stored[$name] = $store + ($params !== [] ? ['params' => $params] : []);
		}

		return $stored;
	}

	/** @return string[] */
	protected function gsRuleIds(mixed $ids, string $plugin, string $view, string $name, string $label, array $now, array &$notes): array
	{
		$menu = $name === 'menu';
		if (!is_array($ids) || $ids === [] || !array_is_list($ids) || count($ids) > 1000) {
			$this->gsBad("$label.ids must be a list of 1 to 1000 ids" . ($menu ? ', or "type.<menutype>" for a whole menu' : '') . '. To show the item everywhere send show "all".');
		}
		$out   = [];
		$types = [];
		foreach ($ids as $id) {
			if ($menu && is_string($id) && preg_match('/^type\.([\w\-]+)\z/', $id, $m) === 1) {
				$types[] = $m[1];
				$out[]   = $id;
				continue;
			}
			$out[] = (string) $this->gsInt($id, "$label.ids (each id)", 1);
		}
		$out   = array_values(array_unique($out));
		$check = array_values(array_diff($out, $now));
		if ($types !== [] && ($gone = array_diff($types, array_column($this->db->setQuery('SELECT ' . $this->db->quoteName('menutype') . ' FROM ' . $this->db->quoteName('#__menu_types'))->loadAssocList() ?: [], 'menutype'))) !== []) {
			$this->gsBad("$label: this site has no menu " . $this->gsShow(implode(', ', $gone)) . '.');
		}
		$check = array_map('intval', array_filter($check, 'ctype_digit'));
		$found = $check === [] ? [] : $this->gsRuleNames($plugin, $view, $name, $check);
		if ($found === null) {
			$notes[] = "rules.$name: whether these ids exist could not be checked.";
		} elseif (($gone = array_diff($check, array_keys($found))) !== []) {
			$this->gsBad("$label: there is nothing with the id " . implode(', ', $gone) . ' to choose (' . $this->gsRuleDefs($plugin, $view)[$name]['label'] . ').');
		}

		return $out;
	}

	/**
	 * Names of what the ids stand for; null when the integration's picker cannot say.
	 *
	 * @param int[] $ids
	 * @return array<int, string>|null
	 */
	protected function gsRuleNames(string $plugin, string $view, string $name, array $ids): ?array
	{
		$db   = $this->db;
		$from = ['content/article' => ['#__content', ''], 'content/category' => ['#__categories', 'extension'], 'menus/menu' => ['#__menu', 'client_id']]["$plugin/$name"] ?? null;
		if ($from !== null) {
			$q = $db->getQuery(true)->select($db->quoteName(['a.id', 'a.title']))->from($db->quoteName($from[0], 'a'))->whereIn($db->quoteName('a.id'), $ids);
			if ($from[0] === '#__content') {
				$q->join('LEFT', $db->quoteName('#__categories', 'c') . ' ON c.id = a.catid');
				$this->gsOnlyVisible($q, 'c.access');
			}
			if ($from[1] === 'extension') {
				$q->where($db->quoteName('a.extension') . ' = ' . $db->quote('com_content'));
			} elseif ($from[1] === 'client_id') {
				$q->where($db->quoteName('a.client_id') . ' = 0');
			}
			$this->gsOnlyVisible($q, 'a.access');

			return array_column($db->setQuery($q)->loadAssocList() ?: [], 'title', 'id');
		}
		try {
			return $this->gsQuiet(function () use ($plugin, $view, $name, $ids): ?array {
				$form  = Factory::getContainer()->get(FormFactoryInterface::class)->createForm('com_gsd.rules.' . $plugin . '.' . $view, ['control' => 'jform']);
				Form::addFieldPath(JPATH_PLUGINS . '/system/nrframework/fields');
				Form::addFieldPath(JPATH_PLUGINS . '/system/nrframework/NRFramework/Fields');
				$form->loadFile((string) $this->gsRuleFile($plugin, $view), false);
				$field = $form->getField('selection', "assignments.$name");
				if (!$field) {
					return null;
				}
				if ($field instanceof \JFormFieldComponentItems) {
					$found = (new \ReflectionMethod($field, 'validateOptions'))->invoke($field, $ids);

					return is_array($found) ? array_map('strval', $found) : null;
				}
				$out = [];
				foreach ((array) (new \ReflectionMethod($field, 'getOptions'))->invoke($field) as $o) {
					$o = (object) $o;
					if (isset($o->value) && in_array((int) $o->value, $ids, true)) {
						$out[(int) $o->value] = (string) ($o->text ?? '');
					}
				}

				return $out;
			});
		} catch (McpException $e) {
			throw $e;
		} catch (\Throwable) {
			return null;
		}
	}

	/** Leaves out what the account may not view, as the lists of Joomla's administrator do. */
	protected function gsOnlyVisible(object $query, string $column): void
	{
		if ($this->gsActor !== null && !$this->gsActor->authorise('core.admin')) {
			$query->whereIn($this->db->quoteName($column), array_values(array_unique(array_map('intval', $this->gsActor->getAuthorisedViewLevels()))) ?: [0]);
		}
	}

	// ----------------------------------------------------------------- reading

	/** Rules in the way they are written; {} when the item is on every page of its integration. */
	protected function gsReadRules(array $row): array
	{
		$out  = [];
		$defs = $this->gsRuleDefs((string) $row['plugin'], (string) $row['appview']);
		foreach ($this->gsActiveRules($row) as $name => $rule) {
			$ids        = array_map(static fn ($id) => ctype_digit((string) $id) ? (int) $id : (string) $id, $rule['ids']);
			$out[$name] = ['show' => $rule['only'] ? 'only' : 'except', 'ids' => $ids]
				+ (isset($defs[$name]) && !$defs[$name]['children'] ? [] : ['children' => array_search($rule['children'], self::$gsChildren, true) ?: 'no'])
				+ (isset($defs[$name]) ? [] : ['not_of_this_integration' => true])
				+ ($ids === [] ? ['nothing_chosen' => true] : []);
		}

		return $out;
	}

	/** @return array<string, array{only: bool, ids: string[], children: string}> the rules that are on */
	protected function gsActiveRules(array $row): array
	{
		$out = [];
		foreach (is_array($row['params']['assignments'] ?? null) ? $row['params']['assignments'] : [] as $name => $rule) {
			$state = is_array($rule) ? (string) (is_scalar($rule['assignment_state'] ?? '0') ? $rule['assignment_state'] ?? '0' : '0') : '0';
			if ($state === '0' || $state === '' || str_contains((string) $name, '@')) {
				continue;
			}
			$ids                 = is_array($rule['selection'] ?? null) ? array_values(array_filter($rule['selection'], 'is_scalar')) : [];
			$out[(string) $name] = ['only' => $state === '1', 'ids' => array_map('strval', $ids), 'children' => (string) (is_scalar($rule['params']['inc_children'] ?? '0') ? $rule['params']['inc_children'] ?? '0' : '0')];
		}

		return $out;
	}

	/** One line: where an item shows. */
	protected function gsWhere(array $row): string
	{
		$out = [];
		foreach ($this->gsActiveRules($row) as $name => $rule) {
			if ($rule['ids'] === []) {
				continue;
			}
			$n     = count($rule['ids']);
			$out[] = ($rule['only'] ? 'only' : 'except') . " $name " . implode(', ', array_slice($rule['ids'], 0, 10)) . ($n > 10 ? ' and ' . ($n - 10) . ' more' : '')
				. (['1' => ' and what is below', '2' => ', what is below only'][$rule['children']] ?? '');
		}

		return $out === [] ? 'every page of the integration' : implode(' and ', $out);
	}

	/**
	 * Why an item does not show on an article or menu item page; null when it does.
	 *
	 * @param array{article?: int, category?: int, menu?: int, menutype?: string} $page
	 */
	protected function gsWhyNot(array $row, array $page): ?string
	{
		foreach ($this->gsActiveRules($row) as $name => $rule) {
			if ($rule['ids'] === []) {
				continue;
			}
			if (!isset($page[$name])) {
				return "its rule $name is not one for this kind of page";
			}
			$pass = $name === 'menu'
				? in_array((string) $page['menu'], $rule['ids'], true) || in_array('type.' . ($page['menutype'] ?? ''), $rule['ids'], true)
				: in_array((string) $page[$name], $rule['ids'], true) && !($name === 'category' && $rule['children'] === '2');
			if (!$pass && $name === 'category' && $rule['children'] !== '0') {
				$pass = array_intersect(array_map('strval', $this->gsParents((int) $page['category'])), $rule['ids']) !== [];
			}
			if ($pass !== $rule['only']) {
				return 'its rule ' . $name . ' (' . $this->gsWhere(['params' => ['assignments' => [$name => $row['params']['assignments'][$name]]]]) . ') leaves this page out';
			}
		}

		return null;
	}

	/** @return int[] */
	protected function gsParents(int $category): array
	{
		return $this->gsOnce("parents/$category", function () use ($category): array {
			$db = $this->db;
			$q  = $db->getQuery(true)->select($db->quoteName('p.id'))->from($db->quoteName('#__categories', 'p'))
				->join('INNER', $db->quoteName('#__categories', 'c') . ' ON c.lft > p.lft AND c.rgt < p.rgt')
				->where('c.id = ' . $category)->where('p.id > 1');

			return array_map('intval', $db->setQuery($q)->loadColumn() ?: []);
		});
	}
}
