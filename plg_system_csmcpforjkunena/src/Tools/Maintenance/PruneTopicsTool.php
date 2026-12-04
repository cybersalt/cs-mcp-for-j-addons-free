<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Maintenance;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;

/**
 * Kunena's Tools → Prune (ToolsController::prune()): topics in the chosen
 * categories whose last post is older than N days, filtered the same way
 * (answered, unanswered, locked, deleted, unapproved, shadow, normal, all;
 * sticky kept by default), then KunenaCategory::trash() or ::purge().
 * One addition: an article's Kunena Discuss topic is never pruned.
 */
final class PruneTopicsTool extends AbstractTool
{
	use KunenaBootTrait;

	private const FILTERS = [
		'answered'   => 'AND tt.posts>1',
		'unanswered' => 'AND tt.posts=1',
		'locked'     => 'AND tt.locked>0',
		'deleted'    => 'AND tt.hold IN (2,3)',
		'unapproved' => 'AND tt.hold=1',
		'shadow'     => 'AND tt.moved_id>0',
		'normal'     => 'AND tt.locked=0',
		'all'        => '',
	];

	public function getName(): string { return 'prune_kunena_topics'; }

	public function getDescription(): string
	{
		return 'Prune old Kunena topics like Kunena\'s Tools → Prune: in the given categories, topics whose last post is older than '
			. 'days, of a kind (answered, unanswered, locked, deleted, unapproved, shadow, normal, all), sticky ones kept unless '
			. 'keep_sticky: false; trash them (restorable) or delete permanently. Articles\' Kunena Discuss topics are always kept. '
			. 'dry_run counts them first.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'category_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
				'days'         => ['type' => 'integer', 'minimum' => 1, 'description' => 'Last post older than this many days.'],
				'kind'         => ['type' => 'string', 'enum' => array_keys(self::FILTERS)],
				'keep_sticky'  => ['type' => 'boolean', 'description' => 'Default true.'],
				'delete'       => ['type' => 'boolean', 'description' => 'Delete permanently instead of trashing.'],
				'dry_run'      => ['type' => 'boolean'],
			],
			'required'             => ['category_ids', 'days', 'kind'],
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

		$cats = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['category_ids'] ?? [])))));
		$kind = (string) ($arguments['kind'] ?? '');
		$days = max(1, (int) ($arguments['days'] ?? 0));

		if ($cats === [] || !isset(self::FILTERS[$kind])) {
			throw new \InvalidArgumentException('category_ids and a kind (' . implode(', ', array_keys(self::FILTERS)) . ') are required.');
		}

		$date    = time() - $days * 86400;
		$discuss = array_keys($this->kuDiscussMap());
		$where   = ' AND tt.last_post_time < ' . $date . ' ' . self::FILTERS[$kind]
			. (($arguments['keep_sticky'] ?? true) ? ' AND tt.ordering=0' : '')
			. ($discuss ? ' AND tt.id NOT IN (' . implode(',', $discuss) . ')' : '');

		$matches = (int) $this->db->setQuery(
			'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__kunena_topics') . ' tt WHERE tt.category_id IN (' . implode(',', $cats) . ')' . $where
		)->loadResult();

		if (!empty($arguments['dry_run'])) {
			return ToolResult::json(['ok' => true, 'dry_run' => true, 'topics' => $matches, 'discuss_topics_kept' => \count($discuss)]);
		}

		$done = $this->kuRun($actor, function () use ($cats, $date, $where, $arguments): int {
			$count = 0;

			foreach (KunenaCategoryHelper::getCategories($cats, false, 'admin') as $category) {
				$count += !empty($arguments['delete'])
					? $category->purge($date, ['where' => $where])
					: $category->trash($date, ['where' => $where]);
			}

			KunenaCategoryHelper::recountBatch($cats);
			$this->kuClearCache();

			return $count;
		});

		return ToolResult::json([
			'ok'          => true,
			'matched'     => $matches,
			'pruned'      => $done,
			'action'      => !empty($arguments['delete']) ? 'deleted permanently' : 'trashed',
			'counter_drift' => array_values(array_filter(array_intersect_key($this->kuCategoryDrift(), array_flip($cats)), static fn (array $c): bool => $c['drift'])),
		]);
	}
}
