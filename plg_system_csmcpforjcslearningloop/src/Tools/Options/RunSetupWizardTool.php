<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Options;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Table\Menu as MenuTable;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The dashboard's first-run setup wizard (AjaxController::setupWizard), done the
 * same way: a "cslearningloop" menu type, a Topics List menu item stored through
 * Joomla's MenuTable (nested set), a mod_menu module for that menu so the
 * router finds the items, and setup_complete + the menu item id in the
 * component params. The controller redirects, so it can't be called; its steps
 * are repeated here in the same order.
 */
final class RunSetupWizardTool extends AbstractTool
{
	use CsLearningLoopBootTrait;

	public function getName(): string { return 'run_cslearningloop_setup_wizard'; }

	public function getDescription(): string
	{
		return 'Run CS Learning Loop\'s first-run setup wizard: creates the "Learning Loop" menu (menutype '
			. 'cslearningloop), a Topics List menu item with the given name and URL alias (so topic pages get clean URLs such as '
			. '/learn/<topic>), a menu module for that menu, and marks setup complete. Refuses when a Topics List menu item '
			. 'already exists unless allow_second_item is true. Needs Configure ACL & Options (core.admin), as in the wizard.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'name'              => ['type' => 'string', 'description' => 'Menu item title, e.g. "Learn".'],
				'alias'             => ['type' => 'string', 'description' => 'URL alias, e.g. "learn". Made URL-safe.'],
				'allow_second_item' => ['type' => 'boolean', 'description' => 'Create another Topics List item even when one exists. Default false.'],
			],
			'required'             => ['name', 'alias'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'admin');

		// It makes a site menu, a menu item and a menu module: Joomla's own rights for those too.
		foreach (['com_menus' => 'Menus', 'com_modules' => 'Modules'] as $component => $label) {
			if (!$actor->authorise('core.create', $component)) {
				throw new \RuntimeException('The setup wizard creates a menu, a menu item and a menu module, so it also needs Create permission '
					. 'in ' . $label . ' (core.create on ' . $component . '). Nothing was created.');
			}
		}

		$db    = $this->db;
		// Filtered like the admin wizard's name (getString: tags removed).
		$name  = trim((string) InputFilter::getInstance()->clean($this->requireString($arguments, 'name'), 'string'));

		if ($name === '') {
			throw new \InvalidArgumentException('name has no text left once HTML is removed.');
		}
		$alias = OutputFilter::stringURLSafe($this->requireString($arguments, 'alias'));

		if ($alias === '') {
			throw new \InvalidArgumentException('alias has nothing URL-safe left in it; use letters, digits and hyphens.');
		}

		$existing = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['id', 'title', 'alias', 'menutype', 'published']))
				->from($db->quoteName('#__menu'))
				->where($db->quoteName('client_id') . ' = 0')
				->where($db->quoteName('published') . ' >= 0')
				->where($db->quoteName('link') . ' = ' . $db->quote('index.php?option=com_cslearningloop&view=topics'))
		)->loadAssocList() ?: [];

		if ($existing !== [] && !$this->cslBool($arguments, 'allow_second_item', false)) {
			return ToolResult::json([
				'ok'       => false,
				'error'    => 'A Topics List menu item already exists, so setup has effectively been done. Nothing was created. '
					. 'Pass allow_second_item: true to add another one anyway.',
				'existing' => $existing,
			], true);
		}

		$created = [];

		// 1. Menu type.
		$hasType = (int) $db->setQuery(
			$db->createQuery()->select('COUNT(*)')->from($db->quoteName('#__menu_types'))
				->where($db->quoteName('menutype') . ' = ' . $db->quote('cslearningloop'))
		)->loadResult();

		if (!$hasType) {
			$menuType = (object) [
				'menutype'    => 'cslearningloop',
				'title'       => 'Learning Loop',
				'description' => 'Auto-created by the Learning Loop component.',
			];
			$db->insertObject('#__menu_types', $menuType);
			$created[] = 'menu type "cslearningloop" (Learning Loop)';
		}

		// 2. Component id.
		$componentId = (int) $db->setQuery(
			$db->createQuery()->select($db->quoteName('extension_id'))->from($db->quoteName('#__extensions'))
				->where($db->quoteName('element') . ' = ' . $db->quote('com_cslearningloop'))
				->where($db->quoteName('type') . ' = ' . $db->quote('component'))
		)->loadResult();

		// 3. The menu item, through MenuTable (nested set).
		$menuTable = new MenuTable($db, $this->app()->getDispatcher());

		$menuTable->menutype     = 'cslearningloop';
		$menuTable->title        = $name;
		$menuTable->alias        = $alias;
		$menuTable->path         = $alias;
		$menuTable->link         = 'index.php?option=com_cslearningloop&view=topics';
		$menuTable->type         = 'component';
		$menuTable->published    = 1;
		$menuTable->parent_id    = 1;
		$menuTable->level        = 1;
		$menuTable->component_id = $componentId;
		$menuTable->access       = 1;
		$menuTable->client_id    = 0;
		$menuTable->language     = '*';
		$menuTable->params       = '{}';
		$menuTable->img          = '';
		$menuTable->home         = 0;
		$menuTable->note         = '';

		$menuTable->setLocation(1, 'last-child');

		if (!$menuTable->check() || !$menuTable->store()) {
			return ToolResult::json([
				'ok'      => false,
				'error'   => 'Joomla refused the menu item: ' . $this->cslModelError((string) $menuTable->getError(), $actor) . ' (an item with alias "' . $alias . '" may already exist at the top level of a site menu).',
				'created' => $created,
			], true);
		}

		$created[] = 'menu item ' . (int) $menuTable->id . ' "' . $name . '" (/' . $alias . ')';

		// 4. A mod_menu module for the menu, so the router discovers the items.
		$hasModule = (int) $db->setQuery(
			$db->createQuery()->select('COUNT(*)')->from($db->quoteName('#__modules'))
				->where($db->quoteName('module') . ' = ' . $db->quote('mod_menu'))
				// Sites set up before the rename have the module under the old name.
				->whereIn($db->quoteName('title'), ['Learning Loop', 'Continuous Learning'], ParameterType::STRING)
		)->loadResult();

		if (!$hasModule) {
			$module = (object) [
				'title'     => 'Learning Loop',
				'module'    => 'mod_menu',
				'position'  => '',
				'published' => 1,
				'access'    => 1,
				'showtitle' => 0,
				'params'    => json_encode(['menutype' => 'cslearningloop']),
				'client_id' => 0,
				'language'  => '*',
				'note'      => 'Auto-created by Learning Loop. Do not delete.',
				'ordering'  => 0,
			];
			$db->insertObject('#__modules', $module, 'id');
			$moduleId = (int) $db->insertid();

			$assoc = (object) ['moduleid' => $moduleId, 'menuid' => 0];
			$db->insertObject('#__modules_menu', $assoc);
			$created[] = 'menu module ' . $moduleId . ' "Learning Loop" (no position, on all pages)';
		}

		// 5. Setup state in the component params.
		$params = $this->cslStoredParams()->toArray();

		$params['setup_complete']      = 1;
		$params['topics_menu_item_id'] = (int) $menuTable->id;
		$params['learning_area_name']  = $name;
		$params['learning_area_alias'] = $alias;

		$db->setQuery(
			$db->createQuery()
				->update($db->quoteName('#__extensions'))
				->set($db->quoteName('params') . ' = ' . $db->quote((string) json_encode($params)))
				->where($db->quoteName('element') . ' = ' . $db->quote('com_cslearningloop'))
				->where($db->quoteName('type') . ' = ' . $db->quote('component'))
		)->execute();

		$this->cslCleanCache();

		return ToolResult::json([
			'ok'           => true,
			'created'      => $created,
			'menu_item_id' => (int) $menuTable->id,
			'site_link'    => 'index.php?Itemid=' . (int) $menuTable->id,
			'note'         => 'The menu module has no position, so it shows nowhere; it only lets Joomla\'s router find the items. '
				. 'Add the menu item to a visible menu (or give the module a position) to link to it.',
		]);
	}
}
