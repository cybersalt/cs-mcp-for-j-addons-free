<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;

/**
 * Kunena's "Delete permanently" for a topic (TopicController::permdelete()):
 * the permdelete permission, then KunenaTopic::delete(), which removes the
 * posts, their texts, poll, thank-yous, ratings, user topics and read marks.
 *
 * KunenaTopic::delete() does not touch the category's counters (a FIXME in
 * Kunena), so we recount the affected categories afterwards with Kunena's
 * KunenaCategoryHelper::recountBatch() and check the result.
 */
final class DeleteTopicsTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'delete_kunena_topics'; }

	public function getDescription(): string
	{
		return 'Permanently delete Kunena topics with every post, poll, rating and thank-you in them (Kunena\'s own "Delete '
			. 'permanently"), then recount their categories. Refused for an article\'s Kunena Discuss topic. dry_run lists what '
			. 'would go. Not reversible except from a backup; set_kunena_topic_state with "trash" hides a topic restorably.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Topic ids (max 100).'],
				'dry_run' => ['type' => 'boolean'],
			],
			'required'             => ['ids'],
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

		$this->kuRequireUser($actor);

		$ids = $this->kuIds($arguments, 'topic', 100);

		foreach ($ids as $id) {
			$this->kuRefuseDiscussTopic($id, 'deleting it');
		}

		$rows = $this->db->setQuery(
			'SELECT id, category_id, subject, posts, hold, moved_id FROM ' . $this->db->quoteName('#__kunena_topics') . ' WHERE id IN (' . implode(',', $ids) . ')'
		)->loadAssocList('id') ?: [];

		$plan = array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'subject' => (string) $r['subject'], 'category_id' => (int) $r['category_id'], 'posts' => (int) $r['posts'], 'shadow' => (int) $r['moved_id'] > 0], array_values($rows));

		if (!empty($arguments['dry_run'])) {
			return ToolResult::json(['ok' => true, 'dry_run' => true, 'would_delete' => $plan, 'not_found' => array_values(array_diff($ids, array_map('intval', array_keys($rows))))]);
		}

		$results = $this->kuRun($actor, function () use ($rows): array {
			$out  = [];
			$cats = [];

			foreach ($rows as $id => $row) {
				$topic  = KunenaTopicHelper::get((int) $id, true);
				$denied = $topic->tryAuthorise('permdelete', null, false);

				if ($denied) {
					$out[] = ['id' => (int) $id, 'ok' => false, 'error' => 'Kunena refuses permanent deletion for this account: ' . $denied->getMessage()];
					continue;
				}

				$category = $topic->getCategory();
				$topic->delete();
				$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_TOPIC_DESTROY, [], $category, $topic);
				$cats[(int) $row['category_id']] = true;
				$out[] = ['id' => (int) $id, 'ok' => true];
			}

			if ($cats !== []) {
				KunenaCategoryHelper::recountBatch(array_keys($cats));
			}

			$this->kuClearCache();

			return $out;
		});

		foreach ($results as &$r) {
			if ($r['ok']) {
				$r['checks'] = [
					'topic_gone' => $this->kuCount('kunena_topics', 'id = ' . $r['id']) === 0,
					'posts_gone' => $this->kuCount('kunena_messages', 'thread = ' . $r['id']) === 0,
				];
				$r['ok'] = !\in_array(false, $r['checks'], true);
			}
		}

		unset($r);

		$drift = array_values(array_filter(
			array_intersect_key($this->kuCategoryDrift(), array_flip(array_map(static fn (array $p): int => $p['category_id'], $plan))),
			static fn (array $c): bool => $c['drift']
		));

		$failed = array_filter($results, static fn (array $r): bool => !$r['ok']);

		return ToolResult::json([
			'ok'            => $failed === [],
			'deleted'       => $plan,
			'results'       => $results,
			'counter_drift' => $drift,
			'note'          => $drift === [] ? 'Category counters match a fresh count.' : 'Some counters still differ; run recount_kunena_statistics.',
		], $failed !== [] && \count($failed) === \count($results));
	}
}
