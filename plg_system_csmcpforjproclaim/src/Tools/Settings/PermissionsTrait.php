<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Settings;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Lib\Cwmassets;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;

/**
 * Proclaim's per-section permissions (Administration → Permissions), the
 * sections and actions access.xml declares (Cwmassets::declaredSections()).
 * "component" is Proclaim's Options → Permissions, read-only here.
 */
trait PermissionsTrait
{
	/** Sections the Permissions screen manages; "component" added for reading. */
	protected function permSections(bool $withComponent): array
	{
		$sections = Cwmassets::declaredSections();

		return $withComponent ? array_merge(['component'], $sections) : $sections;
	}

	/** [action name => title] for a section, from access.xml. */
	protected function permActions(string $section): array
	{
		$actions = Access::getActionsFromFile(
			JPATH_ADMINISTRATOR . '/components/com_proclaim/access.xml',
			"/access/section[@name='" . $section . "']/"
		) ?: [];

		$out = [];

		foreach ($actions as $action) {
			$out[(string) $action->name] = trim(strip_tags(Text::_((string) $action->title)));
		}

		return $out;
	}

	protected function permAssetName(string $section): string
	{
		return $section === 'component' ? 'com_proclaim' : 'com_proclaim.' . $section;
	}

	/** The section's own rules as stored ([action => [group id => 0|1]]); [] when it has none or no asset yet. */
	protected function permStoredRules(string $section): array
	{
		$db    = $this->db;
		$name  = $this->permAssetName($section);
		$rules = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName('rules'))
				->from($db->quoteName('#__assets'))
				->where($db->quoteName('name') . ' = :name')
				->bind(':name', $name)
		)->loadResult();

		$decoded = $rules ? json_decode((string) $rules, true) : [];

		return \is_array($decoded) ? $decoded : [];
	}

	/** [id => [title, parent_id]] for every user group, tree order. */
	protected function permGroups(): array
	{
		$db   = $this->db;
		$rows = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName(['id', 'title', 'parent_id']))
				->from($db->quoteName('#__usergroups'))
				->order($db->quoteName('lft') . ' ASC')
		)->loadAssocList();

		$out = [];

		foreach ($rows as $row) {
			$out[(int) $row['id']] = [(string) $row['title'], (int) $row['parent_id']];
		}

		return $out;
	}

	protected function permGroupExists(int $id): bool
	{
		$db = $this->db;

		return (bool) $db->setQuery(
			$db->getQuery(true)
				->select('1')
				->from($db->quoteName('#__usergroups'))
				->where($db->quoteName('id') . ' = :id')
				->bind(':id', $id, ParameterType::INTEGER)
		)->loadResult();
	}

	protected function permSetting(array $stored, string $action, int $groupId): string
	{
		$rules = $stored[$action] ?? null;

		// PHP stores the decoded "9" key as int 9; array_key_exists() matches either.
		if (!\is_array($rules) || !\array_key_exists($groupId, $rules)) {
			return 'inherit';
		}

		return (int) $rules[$groupId] === 1 ? 'allow' : 'deny';
	}

	/** What Joomla decides for the group, inheritance included (Access::checkGroup, as TemplateCodePermissionCheck asks it). */
	protected function permEffective(int $groupId, string $action, string $section): bool
	{
		return (bool) Access::checkGroup($groupId, $action, $this->permAssetName($section));
	}
}
