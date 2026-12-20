<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;

/**
 * Kunena's admin "New category" save (CategoryController::internalSave()):
 * the same permission rules, KunenaCategory::save() (alias row, reorder, access
 * cache), then moderators.
 */
final class CreateCategoryTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'create_kunena_category'; }

	public function getDescription(): string
	{
		return 'Create a Kunena category (or a section, with parent_id 0) through Kunena\'s own category class, with the same rules '
			. 'as its admin: name, alias, parent, description, published, locked, moderated, polls, ratings, anonymous posting, '
			. 'access (level or group), the groups that may start topics (access_post) and reply (access_reply), and moderators. '
			. 'A new category is placed last among its siblings. Unpublish it (published: 0) to build a hidden test category.';
	}

	public function getInputSchema(): array
	{
		$props = $this->kuCategorySchema();
		unset($props['aliases_remove'], $props['moderators_remove']);

		return ['type' => 'object', 'properties' => $props, 'required' => ['name', 'parent_id'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.create');

		$result = $this->kuRun($actor, function () use ($arguments): array {
			$category = new KunenaCategory();
			$warnings = $this->kuSaveCategory($category, $arguments);
			$fresh    = KunenaCategoryHelper::get((int) $category->id, true);

			return ['category' => $this->kuFormatCategory($fresh, true), 'warnings' => $warnings];
		});

		$row     = $this->db->setQuery('SELECT id, name, parentid FROM ' . $this->db->quoteName('#__kunena_categories') . ' WHERE id = ' . (int) $result['category']['id'])->loadAssoc();
		$aliases = $this->kuCategoryAliasRows((int) $result['category']['id']);

		return ToolResult::json([
			'ok'       => \is_array($row),
			'category' => $result['category'],
			'aliases'  => $aliases,
			'checks'   => [
				'row_exists'   => \is_array($row),
				'parent'       => \is_array($row) && (int) $row['parentid'] === (int) $arguments['parent_id'],
				'alias_active' => ($aliases[$result['category']['alias'] !== '' ? $result['category']['alias'] : (string) $result['category']['id']] ?? 0) === 1,
			],
			'warnings' => $result['warnings'],
		], !\is_array($row));
	}
}
