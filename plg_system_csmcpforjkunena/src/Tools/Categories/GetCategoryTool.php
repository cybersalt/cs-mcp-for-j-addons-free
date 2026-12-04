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

final class GetCategoryTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'get_kunena_category'; }

	public function getDescription(): string
	{
		return 'Read one Kunena category in full: every setting and param, access, access_post / access_reply groups, all its '
			. 'aliases (old ones keep resolving), moderators, subscribers, children, stored counters next to a fresh count, '
			. 'and the Kunena Discuss topics in it. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['id' => ['type' => 'integer', 'description' => 'Kunena category id.']],
			'required'             => ['id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor);

		$id     = $this->requirePositiveInt($arguments, 'id');
		$result = $this->kuRun($actor, function () use ($id): array {
			$category = KunenaCategoryHelper::get($id, true);

			if (!$category->exists()) {
				return ['error' => 'No Kunena category with id ' . $id . '.'];
			}

			$moderators = [];

			foreach ($category->getModerators(false, false) as $userId => $value) {
				$moderators[] = (int) (\is_object($value) ? ($value->userid ?? $userId) : $userId);
			}

			return [
				'category'   => $this->kuFormatCategory($category, true),
				'aliases'    => array_keys((array) $category->getAliases()),
				'moderators' => array_values(array_unique($moderators)),
			];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$db       = $this->db;
		$children = $db->setQuery('SELECT id, name, published FROM ' . $db->quoteName('#__kunena_categories') . ' WHERE parentid = ' . $id . ' ORDER BY ordering')->loadAssocList() ?: [];
		$subs     = $this->kuCount('kunena_user_categories', 'category_id = ' . $id . ' AND subscribed = 1');
		$discuss  = [];

		foreach ($this->kuDiscussMap() as $topicId => $articles) {
			if ((int) $db->setQuery('SELECT category_id FROM ' . $db->quoteName('#__kunena_topics') . ' WHERE id = ' . (int) $topicId)->loadResult() === $id) {
				$discuss[] = ['topic_id' => (int) $topicId, 'articles' => $articles];
			}
		}

		return ToolResult::json([
			'ok'           => true,
			'category'     => $result['category'],
			'aliases'      => $result['aliases'],
			'moderators'   => $result['moderators'],
			'subscribers'  => $subs,
			'children'     => array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'published' => (int) $c['published']], $children),
			'counters'     => $this->kuCategoryDrift()[$id] ?? null,
			'discuss_topics' => $discuss,
		]);
	}
}
