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
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;

/**
 * Kunena's admin category delete: KunenaCategory::delete() removes the
 * category with its aliases, its topics and posts, polls, thank-yous and the
 * users' subscriptions and read marks for it, then recounts users.
 *
 * Extra rails Kunena's admin does not have: a category with child categories
 * is refused (Kunena would leave them pointing at a missing parent), a
 * category holding an article's Kunena Discuss topic is refused, and a
 * category holding any topic needs delete_topics: true.
 */
final class DeleteCategoryTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'delete_kunena_category'; }

	public function getDescription(): string
	{
		return 'Permanently delete a Kunena category through Kunena\'s own delete, which also deletes every topic and post in it, '
			. 'with their polls and thank-yous, and the category\'s subscriptions and read marks. Refused when the category has '
			. 'child categories or holds an article\'s Kunena Discuss topic; a category with topics needs delete_topics: true. '
			. 'dry_run shows what would go. Not reversible except from a backup.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'            => ['type' => 'integer', 'description' => 'Kunena category id.'],
				'delete_topics' => ['type' => 'boolean', 'description' => 'Required when the category holds topics: confirms they are deleted too.'],
				'dry_run'       => ['type' => 'boolean', 'description' => 'Report what would be deleted; delete nothing.'],
			],
			'required'             => ['id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.delete');

		$id  = $this->requirePositiveInt($arguments, 'id');
		$db  = $this->db;
		$row = $db->setQuery('SELECT id, name, parentid FROM ' . $db->quoteName('#__kunena_categories') . ' WHERE id = ' . $id)->loadAssoc();

		if (!$row) {
			return ToolResult::json(['ok' => true, 'deleted' => false, 'note' => 'No Kunena category with id ' . $id . ' (already gone).']);
		}

		$children = $db->setQuery('SELECT id, name FROM ' . $db->quoteName('#__kunena_categories') . ' WHERE parentid = ' . $id)->loadAssocList() ?: [];
		$topics   = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__kunena_topics') . ' WHERE category_id = ' . $id)->loadColumn() ?: []);
		$posts    = $this->kuCount('kunena_messages', 'catid = ' . $id);
		$discuss  = array_intersect_key($this->kuDiscussMap(), array_flip($topics));

		$plan = [
			'category' => ['id' => $id, 'name' => (string) $row['name'], 'section' => (int) $row['parentid'] === 0],
			'topics'   => \count($topics),
			'posts'    => $posts,
		];

		if ($children !== []) {
			return ToolResult::json(['ok' => false, 'error' => 'Category ' . $id . ' has child categories; move or delete them first. Nothing was deleted.', 'children' => $children] + $plan, true);
		}

		if ($discuss !== []) {
			return ToolResult::json(['ok' => false, 'error' => 'Category ' . $id . ' holds Kunena Discuss topics of articles; deleting them would make those article pages fail. Move the topics or unlink them first. Nothing was deleted.', 'discuss_topics' => $discuss] + $plan, true);
		}

		if (!empty($arguments['dry_run'])) {
			return ToolResult::json(['ok' => true, 'dry_run' => true] + $plan);
		}

		if ($topics !== [] && empty($arguments['delete_topics'])) {
			return ToolResult::json(['ok' => false, 'error' => 'Category ' . $id . ' holds ' . \count($topics) . ' topic(s) with ' . $posts . ' post(s); pass delete_topics: true to delete them with it. Nothing was deleted.'] + $plan, true);
		}

		$this->kuRun($actor, function () use ($id): void {
			$category = KunenaCategoryHelper::get($id, true);

			if (!$category->isAuthorised('admin')) {
				throw new \RuntimeException('This account is not a Kunena administrator of this category. Nothing was deleted.');
			}

			if ($category->isCheckedOut((int) $this->kuMe()->userid)) {
				throw new \RuntimeException('The category is checked out by another user. Nothing was deleted.');
			}

			$category->delete();
			$this->kuClearCache();
		});

		$gone = !$db->setQuery('SELECT id FROM ' . $db->quoteName('#__kunena_categories') . ' WHERE id = ' . $id)->loadResult();

		return ToolResult::json([
			'ok'      => $gone,
			'deleted' => $gone,
			'checks'  => ['category_gone' => $gone, 'topics_left' => $this->kuCount('kunena_topics', 'category_id = ' . $id), 'posts_left' => $this->kuCount('kunena_messages', 'catid = ' . $id)],
			'note'    => $this->kuUrlNote(),
		] + $plan, !$gone);
	}
}
