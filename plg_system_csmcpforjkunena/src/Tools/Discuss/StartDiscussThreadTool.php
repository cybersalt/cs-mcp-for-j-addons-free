<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Discuss;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaDiscussPluginStandIn;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;

/**
 * Start (or add to) an article's "Discuss this article" thread, the way Kunena
 * Discuss does when a visitor posts the first comment under the article.
 *
 * This RUNS THE PLUGIN'S OWN CODE rather than a copy of it. Kunena Discuss
 * keeps its logic in KunenaDiscussHelper (plugins/content/kunenadiscuss/src/
 * Helper), which only needs a plugin object with the application, database,
 * user, config and params. The plugin's constructor refuses to set itself up
 * outside an article page, so we hand the helper a plugin object built without
 * its constructor, carrying those five values (see discussHelper()),
 * and call its own getForumCategory() (which Kunena category: the
 * category_mapping, the parent category's mapping, then default_category with
 * allow/deny lists) and createTopic() (first post = the optional article
 * snippet plus [article=<bbcode>]<id>[/article], by the topic_owner setting or
 * else the article's author, dated to the article's publish_up or created
 * time; then the #__kunenadiscuss row). Before that we make the checks
 * showPlugin() and replyTopic() make for the person commenting: the article is
 * published, the category is readable, topic creation has not expired
 * (create_time), discussion is not closed (close_time), and this account may
 * reply. The comment itself is KunenaTopic::newReply() + save(), as
 * replyTopic() does, by this account, with the article's title as subject.
 *
 * Mail: replyTopic() calls sendNotification() right after the reply. Here
 * nothing is sent or queued unless notify: true, which runs Kunena 7.1's
 * queueing step (processNotification()) instead of the old immediate send.
 */
final class StartDiscussThreadTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'start_kunena_discuss_thread'; }

	public function getDescription(): string
	{
		return 'Post the first (or a further) comment in an article\'s Kunena Discuss thread as the Joomla account this MCP token '
			. 'belongs to. When the article has no thread yet, the Kunena Discuss plugin\'s OWN code creates the topic exactly as '
			. 'on a visitor\'s first reply: the forum category from its category mapping, a first post with the article snippet '
			. 'by the topic owner (plugin setting, else the article\'s author) dated to the article\'s publish date, and the '
			. 'article-to-topic link row. Then the comment is posted as a reply, subject = article title. Sends and queues NO '
			. 'email unless notify: true. dry_run shows the category, owner and topic it would use without writing.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_id'      => ['type' => 'integer', 'description' => 'Joomla article id (#__content.id).'],
				'comment'         => ['type' => 'string', 'description' => 'The comment, in Kunena BBCode. Required unless dry_run or create_topic_only.'],
				'create_topic_only' => ['type' => 'boolean', 'description' => 'Only create the article\'s topic (plugin "First Visit" behaviour), no comment.'],
				'time'            => ['type' => 'string', 'description' => 'Optional past time for the comment (UTC unless a zone is given). Default now. Moderators of the forum category only.'],
				'notify'          => ['type' => 'boolean', 'description' => 'Default false: nothing is queued or sent. True: Kunena\'s own notification step for the comment.'],
				'dry_run'         => ['type' => 'boolean', 'description' => 'Show what would happen; write nothing.'],
				'allow_duplicate' => ['type' => 'boolean', 'description' => 'Skip the guard that refuses the same comment text by this account in this thread.'],
			],
			'required'             => ['article_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireUser($actor);

		$articleId = $this->requirePositiveInt($arguments, 'article_id');
		$dryRun    = !empty($arguments['dry_run']);
		$topicOnly = !empty($arguments['create_topic_only']);
		$comment   = $topicOnly ? null : $this->kuBody($arguments, 'comment', !$dryRun);

		$pluginRow = $this->db->setQuery(
			"SELECT extension_id, enabled, params FROM " . $this->db->quoteName('#__extensions')
			. " WHERE type = 'plugin' AND folder = 'content' AND element = 'kunenadiscuss'"
		)->loadAssoc();

		if (!$pluginRow || !class_exists(\Kunena\Plugin\Content\Kunenadiscuss\Helper\KunenaDiscussHelper::class)) {
			return ToolResult::json(['ok' => false, 'error' => 'The Kunena Discuss plugin (plg_content_kunenadiscuss) is not installed, so articles have no forum threads.'], true);
		}

		$article = $this->db->setQuery(
			'SELECT id, title, catid, state, access, created, created_by, publish_up, publish_down, introtext, `fulltext` FROM ' . $this->db->quoteName('#__content') . ' WHERE id = ' . $articleId
		)->loadObject();

		if (!$article) {
			return ToolResult::json(['ok' => false, 'error' => 'No article with id ' . $articleId . '.'], true);
		}

		// Only an article this account can see: the topic may copy the article's
		// title and first words into a forum others read.
		if (!\in_array((int) $article->access, array_map('intval', $actor->getAuthorisedViewLevels()), true)) {
			return ToolResult::json(['ok' => false, 'error' => 'This account cannot view article ' . $articleId . ' (its access level), so it cannot start or join its discussion. Nothing was written.'], true);
		}

		$now = Factory::getDate()->toSql();

		if (($article->publish_up && $article->publish_up > $now) || ($article->publish_down && $article->publish_down !== '0000-00-00 00:00:00' && $article->publish_down <= $now)) {
			return ToolResult::json(['ok' => false, 'error' => 'Article ' . $articleId . ' is outside its publishing dates, so visitors cannot see it or its discussion. Nothing was written.'], true);
		}

		$warnings = [];

		if (!(int) $pluginRow['enabled']) {
			$warnings[] = 'The Kunena Discuss plugin is DISABLED, so the thread will not show under the article until it is enabled.';
		}

		$result = $this->kuRun($actor, function () use ($article, $pluginRow, $comment, $arguments, $dryRun, $topicOnly, $actor): array {
			$params = new Registry((string) $pluginRow['params']);

			// The plugin only handles published articles (prepareContent()).
			if ((int) $article->state !== 1) {
				return ['error' => 'Article ' . (int) $article->id . ' is not published (state ' . (int) $article->state . '); Kunena Discuss does nothing for it.'];
			}

			$helper = $this->discussHelper($params);
			// Run one of the helper's own (protected) methods as the helper itself.
			$call   = fn (string $method, ...$args) => (function () use ($method, $args) {
				return $this->{$method}(...$args);
			})->call($helper);

			// An existing thread: the stored reference, or a {kunena_discuss:N} tag in the article.
			// Kunena Discuss makes its table the first time it runs on an article page; until then there are no links.
			$hasTable = $this->kuTableExists('kunenadiscuss');
			$stored   = $hasTable ? (int) $this->db->setQuery(
				'SELECT thread_id FROM ' . $this->db->quoteName('#__kunenadiscuss') . ' WHERE content_id = ' . (int) $article->id
			)->loadResult() : 0;
			$tagged = preg_match('/{kunena_discuss:(\d+?)}/s', $article->introtext . "\n\n" . $article->fulltext, $m) ? (int) $m[1] : 0;

			if ($tagged === 0 && preg_match('/{kunena_discuss:0}/', $article->introtext . $article->fulltext)) {
				return ['error' => 'Discussion is switched off for this article ({kunena_discuss:0} in its text).'];
			}

			$topic = KunenaTopicHelper::get($tagged ?: $stored);

			while ($topic->exists() && (int) $topic->moved_id > 0) {
				$topic = KunenaTopicHelper::get((int) $topic->moved_id);
			}

			$plan = [
				'article'        => ['id' => (int) $article->id, 'title' => (string) $article->title, 'catid' => (int) $article->catid],
				'existing_topic' => $topic->exists() ? (int) $topic->id : null,
				'reference_row'  => $stored ?: null,
				'custom_tag'     => $tagged ?: null,
			];

			if ($topic->exists()) {
				$category = $topic->getCategory();

				if (!$topic->isAuthorised('read')) {
					return ['error' => 'This account cannot read the article\'s topic ' . (int) $topic->id . ', so the plugin would show it nothing.'] + $plan;
				}
			} else {
				$catid = $call('getForumCategory', (int) $article->catid);

				if (!$catid) {
					return ['error' => 'Kunena Discuss has no forum category for article category ' . (int) $article->catid
						. ' (category_mapping "' . $params->get('category_mapping', '') . '", default_category ' . (int) $params->get('default_category', 0)
						. ', deny "' . $params->get('deny_categories', '') . '"), so the plugin shows no discussion for this article.'] + $plan;
				}

				$category = KunenaCategoryHelper::get((int) $catid);

				if (!$category->exists()) {
					return ['error' => 'Kunena Discuss maps this article to forum category ' . (int) $catid . ', which does not exist.'] + $plan;
				}

				if (!$category->isAuthorised('read')) {
					return ['error' => 'This account cannot read forum category ' . (int) $catid . ', so the plugin would show it nothing.'] + $plan;
				}

				$published  = ($article->publish_up && $article->publish_up !== '1000-01-01 00:00:00') ? Factory::getDate($article->publish_up)->toUnix() : Factory::getDate($article->created)->toUnix();
				$createTime = (int) $params->get('create_time', 0) * 604800;

				if ($createTime && $published + $createTime < time()) {
					return ['error' => 'Kunena Discuss no longer starts threads for this article: its create_time (' . (int) $params->get('create_time', 0) . ' weeks after publishing) has passed.'] + $plan;
				}

				$owner = (int) $params->get('topic_owner', $article->created_by);
				$plan['would_create'] = [
					'category'     => ['id' => (int) $category->id, 'name' => (string) $category->name],
					'topic_owner'  => $owner,
					'first_post'   => ($params->get('add_article_snippet') ? '<first 10 words of the article>...' . "\n\n" : '') . '[article' . (\in_array($params->get('bbcode'), ['full', 'intro', 'link'], true) ? '=' . $params->get('bbcode') : '') . ']' . (int) $article->id . '[/article]',
					'dated'        => gmdate('Y-m-d H:i:s', $published) . ' UTC',
				];
			}

			// Replies allowed? (showPlugin(): canPost and close_time.)
			$canPost = $topic->exists() ? $topic->isAuthorised('reply') : $category->isAuthorised('topic.reply');

			if (!$topicOnly && !$canPost) {
				return ['error' => 'This account may not reply in forum category "' . $category->name . '" (Kunena says no), so the plugin would show it no comment form.'] + $plan;
			}

			$closeTime = (int) $params->get('close_time', 0) * 604800;

			if (!$topicOnly && $closeTime && $topic->exists()) {
				$from = $params->get('close_reason', 0) ? (int) $topic->last_post_time : (int) $topic->first_post_time;

				if ($from + $closeTime < time()) {
					return ['error' => 'Discussion of this article is closed (Kunena Discuss close_time ' . (int) $params->get('close_time', 0) . ' weeks).'] + $plan;
				}
			}

			if (!$topicOnly && $topic->exists() && empty($arguments['allow_duplicate']) && $comment !== null) {
				$dup = (int) $this->db->setQuery(
					'SELECT m.id FROM ' . $this->db->quoteName('#__kunena_messages') . ' m INNER JOIN ' . $this->db->quoteName('#__kunena_messages_text') . ' t ON t.mesid = m.id'
					. ' WHERE m.thread = ' . (int) $topic->id . ' AND m.userid = ' . (int) $actor->id . ' AND t.message = ' . $this->db->quote($comment),
					0,
					1
				)->loadResult();

				if ($dup > 0) {
					return ['error' => 'This account already posted this exact comment in the article\'s thread (post ' . $dup . '). Refused so a retry cannot post twice.', 'duplicate_of' => $dup] + $plan;
				}
			}

			if (!$topicOnly && ($arguments['time'] ?? '') !== '' && !$this->kuMe()->isModerator($category)) {
				return ['error' => 'Only a moderator of the forum category may give the comment a past time. Nothing was written.'] + $plan;
			}

			if ($dryRun) {
				return ['dry_run' => true] + $plan;
			}

			if (!$hasTable) {
				// What the plugin does on its first run: its own createTable().
				$helper->createTable();
				self::$kuTableListCache = null;

				if (!$this->kuTableExists('kunenadiscuss')) {
					return ['error' => 'Kunena Discuss could not create its #__kunenadiscuss table. Nothing was written.'] + $plan;
				}
			}

			$queueBefore = $this->kuMailQueue();
			$created     = false;

			if (!$topic->exists()) {
				// The plugin's own createTopic(): topic + first post + reference row.
				$newTopic = $call('createTopic', $article, $category, (string) $article->title);

				if (!$newTopic) {
					return ['error' => 'Kunena Discuss could not create the topic (its createTopic() returned false).'] + $plan;
				}

				$topic   = KunenaTopicHelper::get((int) $newTopic->id, true);
				$created = true;
			} elseif (!$stored || $stored !== (int) $topic->id) {
				// What showPlugin() does on the next view: store or update the reference.
				$stored ? $call('updateReference', $article, (int) $topic->id) : $call('createReference', $article, (int) $topic->id);
			}

			$out = $plan + ['topic_id' => (int) $topic->id, 'topic_created' => $created, 'category' => ['id' => (int) $topic->category_id]];

			if ($topicOnly) {
				return $out + ['mail' => ['notify' => false, 'result' => 'no comment posted; creating the topic sends nothing (the plugin never notifies for it)', 'queue_before' => $queueBefore, 'queue_after' => $this->kuMailQueue()]];
			}

			// The comment: replyTopic() = $topic->newReply([...]) + save().
			$message = $topic->newReply(['subject' => (string) $article->title, 'message' => (string) $comment]);

			if (($time = $this->kuTime($arguments['time'] ?? null, 'time')) !== null) {
				$message->time = $time;
			}

			if ($message->save() !== true) {
				return ['error' => 'The topic exists' . ($created ? ' (created now, id ' . (int) $topic->id . ')' : '') . ' but Kunena refused the comment.'] + $out;
			}

			$this->kuClearCache();

			return $out + [
				'message_id' => (int) $message->id,
				'mail'       => $this->kuNotify($message, ($arguments['notify'] ?? false) === true, $queueBefore),
			];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result + ['warnings' => $warnings], true);
		}

		if (!empty($result['dry_run'])) {
			return ToolResult::json(['ok' => true] + $result + ['warnings' => $warnings]);
		}

		// Verify independently.
		$ref    = (int) $this->db->setQuery('SELECT thread_id FROM ' . $this->db->quoteName('#__kunenadiscuss') . ' WHERE content_id = ' . $articleId)->loadResult();
		$topic  = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kunena_topics') . ' WHERE id = ' . (int) $result['topic_id'])->loadAssoc();
		$first  = \is_array($topic) ? $this->db->setQuery(
			'SELECT m.*, t.message FROM ' . $this->db->quoteName('#__kunena_messages') . ' m LEFT JOIN ' . $this->db->quoteName('#__kunena_messages_text') . ' t ON t.mesid = m.id WHERE m.id = ' . (int) $topic['first_post_id']
		)->loadAssoc() : null;
		$reply  = !empty($result['message_id']) ? $this->db->setQuery(
			'SELECT m.*, t.message FROM ' . $this->db->quoteName('#__kunena_messages') . ' m LEFT JOIN ' . $this->db->quoteName('#__kunena_messages_text') . ' t ON t.mesid = m.id WHERE m.id = ' . (int) $result['message_id']
		)->loadAssoc() : null;

		$checks = [
			'reference_row_points_at_topic' => $ref === (int) $result['topic_id'] || !empty($result['custom_tag']),
			'topic_exists'                  => \is_array($topic),
			'first_post_has_article_tag'    => \is_array($first) && str_contains((string) $first['message'], ']' . $articleId . '[/article]') || empty($result['topic_created']),
		];

		if (!empty($result['message_id'])) {
			$checks['comment_in_topic']     = \is_array($reply) && (int) $reply['thread'] === (int) $result['topic_id'];
			$checks['comment_by_this_user'] = \is_array($reply) && (int) $reply['userid'] === (int) $actor->id;
		}

		$ok = !\in_array(false, $checks, true);

		return ToolResult::json([
			'ok'          => $ok,
			'article'     => $result['article'],
			'topic'       => \is_array($topic) ? $this->kuFormatTopicRow($topic, [(int) $topic['id'] => [$articleId]]) : null,
			'topic_created' => $result['topic_created'],
			'first_post'  => \is_array($first) ? $this->kuFormatMessageRow($first) : null,
			'comment'     => \is_array($reply) ? $this->kuFormatMessageRow($reply) : null,
			'mail'        => $result['mail'] ?? null,
			'checks'      => $checks,
			'warnings'    => $warnings,
		], !$ok);
	}

	/**
	 * Kunena Discuss's helper, given the five things it reads from its plugin:
	 * application, database, user, config, params. The plugin refuses to set up
	 * outside an article page, so it is built without its constructor.
	 *
	 * Discuss 6.2+ (Joomla's modern plugin layout) type-hints the helper's
	 * constructor to its own Kunenadiscuss class and reads ->database and
	 * ->application. Discuss 6.0/6.1 takes any CMSPlugin and reads ->db and
	 * ->app, so a bare stand-in carries them there.
	 */
	private function discussHelper(Registry $params): \Kunena\Plugin\Content\Kunenadiscuss\Helper\KunenaDiscussHelper
	{
		$modern = \Kunena\Plugin\Content\Kunenadiscuss\Extension\Kunenadiscuss::class;

		if (class_exists($modern)) {
			$plugin              = (new \ReflectionClass($modern))->newInstanceWithoutConstructor();
			$plugin->database    = $this->db;
			$plugin->application = Factory::getApplication();
		} else {
			$plugin      = (new \ReflectionClass(KunenaDiscussPluginStandIn::class))->newInstanceWithoutConstructor();
			$plugin->db  = $this->db;
			$plugin->app = Factory::getApplication();
		}

		$plugin->params = $params;
		$plugin->user   = $this->kuMe();
		$plugin->config = $this->kuConfig();

		return new \Kunena\Plugin\Content\Kunenadiscuss\Helper\KunenaDiscussHelper($plugin);
	}
}
