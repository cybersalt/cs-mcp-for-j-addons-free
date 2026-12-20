<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPollHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;

/**
 * Kunena's Tools → Recount Statistics, made to actually recount, and checked.
 *
 * Why not just call Kunena's: in 7.1.1 its admin recount
 * (ToolsController::doRecount()) calls KunenaCategoryHelper::recountBatch()
 * with NO category ids, and recountBatch() returns 0 at once when it gets none,
 * so categories are never recounted ("recounted" is shown anyway; seen on
 * cybersalt.com, 3 Dec 2026). KunenaTopicHelper::recount() builds its last
 * query (posts, first and last post) but runs the previous one again instead,
 * and KunenaUserHelper::recount() never runs its query at all. So:
 *
 *   topics      KunenaTopic::recount() on each topic (Kunena's per-topic
 *               recount, which works): posts, attachments, first/last post.
 *   usertopics  KunenaTopicUserHelper::recount() (works).
 *   categories  KunenaCategoryHelper::recountBatch() with every category id,
 *               plus fixAliases(); then a fresh count is compared, and any
 *               category still wrong is set to the fresh count.
 *   users       posts = sum of their user-topic posts, thank-yous = thank-yous
 *               received (what Kunena's recount means to do).
 *   polls       KunenaPollHelper::recount() (topics' poll_id).
 *
 * Then everything is counted again and compared.
 */
final class RecountStatisticsTool extends AbstractTool
{
	use KunenaBootTrait;

	private const PARTS = ['topics', 'usertopics', 'categories', 'users', 'polls'];

	public function getName(): string { return 'recount_kunena_statistics'; }

	public function getDescription(): string
	{
		return 'Recount Kunena\'s stored statistics and CHECK the result: topics (posts, first/last post), user topics, categories '
			. '(topic and post counts, last post; Kunena 7.1.1\'s own admin recount silently skips these), users (post and '
			. 'thank-you counts) and polls. Reports each category\'s counters before and after next to a fresh count. Large '
			. 'forums: the topic pass stops after about 20 seconds and returns continue_after_topic_id to resume.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'parts'                 => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::PARTS], 'description' => 'Default all.'],
				'continue_after_topic_id' => ['type' => 'integer', 'description' => 'Resume the topic pass after this id.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.admin');

		$parts = array_values(array_intersect(self::PARTS, (array) ($arguments['parts'] ?? self::PARTS)));

		if ($parts === []) {
			throw new \InvalidArgumentException('parts must name one or more of: ' . implode(', ', self::PARTS) . '.');
		}

		$db       = $this->db;
		$before   = $this->kuCategoryDrift();
		$after    = (int) ($arguments['continue_after_topic_id'] ?? 0);
		$report   = [];
		$continue = null;

		$this->kuRun($actor, function () use ($parts, $db, $after, &$report, &$continue): void {
			if (\in_array('topics', $parts, true)) {
				$ids   = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__kunena_topics') . ' WHERE moved_id = 0 AND id > ' . $after . ' ORDER BY id')->loadColumn() ?: []);
				$start = microtime(true);
				$done  = 0;

				foreach ($ids as $id) {
					KunenaTopicHelper::get($id, true)->recount();
					$done++;

					if (microtime(true) - $start > 20) {
						$continue = $id;
						break;
					}
				}

				$report['topics'] = ['recounted' => $done, 'complete' => $continue === null];
			}

			if (\in_array('usertopics', $parts, true)) {
				$report['usertopics'] = ['rows_changed' => (int) KunenaTopicUserHelper::recount()];
			}

			if (\in_array('categories', $parts, true)) {
				$all = array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__kunena_categories'))->loadColumn() ?: []);
				$report['categories'] = [
					'kunena_recount_rows' => (int) KunenaCategoryHelper::recountBatch($all),
					'aliases_fixed'       => (int) KunenaCategoryHelper::fixAliases(),
				];

				// Kunena writes alias rows with state 0; mark each category's current
				// alias as its default (1), as its sample data does. Old aliases stay as
				// they are. One quoted UPDATE per category: item is a varchar column.
				$made = 0;

				foreach ($db->setQuery('SELECT id, alias FROM ' . $db->quoteName('#__kunena_categories'))->loadAssocList() ?: [] as $c) {
					$alias = (string) $c['alias'] !== '' ? (string) $c['alias'] : (string) (int) $c['id'];
					$db->setQuery(
						'UPDATE ' . $db->quoteName('#__kunena_aliases') . ' SET ' . $db->quoteName('state') . ' = 1'
						. ' WHERE ' . $db->quoteName('type') . " = 'catid' AND " . $db->quoteName('item') . ' = ' . $db->quote((string) (int) $c['id'])
						. ' AND ' . $db->quoteName('alias') . ' = ' . $db->quote($alias) . ' AND ' . $db->quoteName('state') . ' = 0'
					)->execute();
					$made += (int) $db->getAffectedRows();
				}

				$report['categories']['current_aliases_made_default'] = $made;
			}

			if (\in_array('polls', $parts, true)) {
				KunenaPollHelper::recount();
				$report['polls'] = ['done' => true];
			}

			$this->kuClearCache();
		});

		// Categories Kunena's recount left wrong: set them to the fresh count.
		if (\in_array('categories', $parts, true)) {
			$fixed = [];

			foreach ($this->kuCategoryDrift() as $id => $c) {
				if (!$c['drift']) {
					continue;
				}

				$a = $c['actual'];
				$db->setQuery(
					'UPDATE ' . $db->quoteName('#__kunena_categories') . ' SET numTopics = ' . $a['num_topics'] . ', numPosts = ' . $a['num_posts']
					. ', last_topic_id = ' . $a['last_topic_id'] . ', last_post_id = ' . $a['last_post_id'] . ', last_post_time = ' . $a['last_post_time']
					. ' WHERE id = ' . (int) $id
				)->execute();
				$fixed[] = (int) $id;
			}

			$report['categories']['set_to_fresh_count'] = $fixed;
		}

		if (\in_array('users', $parts, true)) {
			$db->setQuery(
				'UPDATE ' . $db->quoteName('#__kunena_users') . ' u INNER JOIN (SELECT user_id, SUM(posts) AS posts FROM ' . $db->quoteName('#__kunena_user_topics')
				. ' GROUP BY user_id) x ON x.user_id = u.userid SET u.posts = x.posts'
			)->execute();
			$posts = $db->getAffectedRows();
			$db->setQuery(
				'UPDATE ' . $db->quoteName('#__kunena_users') . ' u LEFT JOIN ' . $db->quoteName('#__kunena_user_topics') . ' ut ON ut.user_id = u.userid SET u.posts = 0 WHERE ut.user_id IS NULL'
			)->execute();
			$posts += $db->getAffectedRows();
			$db->setQuery(
				'UPDATE ' . $db->quoteName('#__kunena_users') . ' u LEFT JOIN (SELECT targetuserid, COUNT(*) AS n FROM ' . $db->quoteName('#__kunena_thankyou')
				. ' GROUP BY targetuserid) t ON t.targetuserid = u.userid SET u.thankyou = COALESCE(t.n, 0)'
			)->execute();
			$report['users'] = ['post_counts_changed' => $posts, 'thankyou_counts_changed' => $db->getAffectedRows()];
		}

		$final = $this->kuCategoryDrift();
		$still = array_values(array_filter($final, static fn (array $c): bool => $c['drift']));
		$table = [];

		foreach ($final as $id => $c) {
			$table[] = [
				'id'     => $id,
				'name'   => $c['name'],
				'before' => ['topics' => $before[$id]['stored']['num_topics'] ?? null, 'posts' => $before[$id]['stored']['num_posts'] ?? null],
				'after'  => ['topics' => $c['stored']['num_topics'], 'posts' => $c['stored']['num_posts']],
				'fresh'  => ['topics' => $c['actual']['num_topics'], 'posts' => $c['actual']['num_posts']],
			];
		}

		$topicMismatch = (int) $db->setQuery(
			'SELECT COUNT(*) FROM ' . $db->quoteName('#__kunena_topics') . ' t WHERE t.moved_id = 0 AND t.posts <> (SELECT COUNT(*) FROM '
			. $db->quoteName('#__kunena_messages') . ' m WHERE m.thread = t.id AND m.hold = t.hold)'
		)->loadResult();

		$ok = $still === [] && ($continue !== null || !\in_array('topics', $parts, true) || $topicMismatch === 0);

		return ToolResult::json([
			'ok'                      => $ok,
			'parts'                   => $parts,
			'report'                  => $report,
			'categories'              => $table,
			'categories_still_wrong'  => $still,
			'topics_with_wrong_posts' => $topicMismatch,
			'continue_after_topic_id' => $continue,
		], !$ok);
	}
}
