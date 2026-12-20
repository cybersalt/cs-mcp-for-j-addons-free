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
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/**
 * The first tool to run: is Kunena here and usable, what would posting send,
 * and are the stored counters right.
 */
final class CheckHealthTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'check_kunena_health'; }

	public function getDescription(): string
	{
		return 'Check Kunena on this site: versions (Kunena, its library, Kunena Discuss), whether the forum is online or read-only, '
			. 'what posting would email (Joomla mail on/off, Kunena sendEmails, subscription and moderator-mail settings, '
			. 'subscriber counts, the notification queue and the Kunena scheduled task that sends it), posting rules (hold new '
			. 'users, guests, flood, link limits, captcha), categories whose stored topic/post counts differ from a fresh count, '
			. 'Kunena Discuss settings and links, and whether 4SEF builds the forum\'s URLs. Read-only.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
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

		$db       = $this->db;
		$p        = $this->kuParams();
		$issues   = [];
		$notes    = [];
		$versions = $this->kuVersions();
		$enabled  = (int) $db->setQuery("SELECT enabled FROM " . $db->quoteName('#__extensions') . " WHERE type = 'component' AND element = 'com_kunena'")->loadResult();

		if (!$enabled) {
			$issues[] = 'com_kunena is disabled.';
		}

		if ($versions['component'] && version_compare($versions['component'], '7.0', '<')) {
			$issues[] = 'Kunena ' . $versions['component'] . ' is older than 7.0; this add-on was built against 7.1.1.';
		}

		if ((int) $p->get('boardOffline', 0)) {
			$issues[] = 'The forum is OFFLINE (boardOffline): only administrators see it.';
		}

		if ((int) $p->get('readOnly', 0)) {
			$issues[] = 'The forum is READ-ONLY (readOnly): Kunena refuses every post, including through these tools.';
		}

		// --- Mail ---------------------------------------------------------------
		$joomlaMail = (int) Factory::getApplication()->get('mailonline', 1);
		$subsCat    = $this->kuTableExists('kunena_user_categories') ? $this->kuCount('kunena_user_categories', 'subscribed = 1') : 0;
		$subsTopic  = $this->kuTableExists('kunena_user_topics') ? $this->kuCount('kunena_user_topics', 'subscribed = 1') : 0;
		$perCat     = $db->setQuery(
			'SELECT uc.category_id, c.name, COUNT(*) AS subscribers FROM ' . $db->quoteName('#__kunena_user_categories') . ' uc'
			. ' LEFT JOIN ' . $db->quoteName('#__kunena_categories') . ' c ON c.id = uc.category_id WHERE uc.subscribed = 1 GROUP BY uc.category_id, c.name'
		)->loadAssocList() ?: [];

		$task = null;

		// Kunena 7.1's task plugin (plg_task_kunena) registers these routine ids, with no "kunena" prefix.
		$taskTypes = ['add.mailsqueue', 'purge.trash', 'remove.expiredbans', 'clean.pendingattachments', 'unsubscribe.inactiveusers'];

		if ($this->kuTableExists('scheduler_tasks')) {
			$task = $db->setQuery(
				'SELECT id, title, type, state, next_execution, last_execution FROM ' . $db->quoteName('#__scheduler_tasks')
				. ' WHERE type IN (' . implode(',', array_map([$db, 'quote'], $taskTypes)) . ") OR type LIKE 'kunena%' OR type LIKE 'plg_task_kunena%'"
				. ' ORDER BY id'
			)->loadAssocList() ?: [];
		}

		$mailTask   = array_values(array_filter((array) $task, static fn (array $t): bool => $t['type'] === 'add.mailsqueue'));
		$taskPlugin = $db->setQuery(
			'SELECT enabled FROM ' . $db->quoteName('#__extensions') . " WHERE type = 'plugin' AND folder = 'task' AND element = 'kunena'"
		)->loadResult();

		$mail = [
			'joomla_send_mail'        => (bool) $joomlaMail,
			'kunena_send_emails'      => (bool) $p->get('sendEmails', 1),
			'allow_subscriptions'     => (bool) $p->get('allowSubscriptions', 1),
			'category_subscriptions'  => (string) $p->get('categorySubscriptions', 'post'),
			'topic_subscriptions'     => (string) $p->get('topicSubscriptions', 'every'),
			'mail_moderators'         => (int) $p->get('mailModerators', 0),
			'mail_administrators'     => (int) $p->get('mailAdministrators', 0),
			'mail_user_when_banned'   => (bool) $p->get('sendMailUserBanned', 0),
			'category_subscribers'    => $subsCat,
			'topic_subscribers'       => $subsTopic,
			'subscribers_by_category' => array_map(static fn (array $r): array => ['category_id' => (int) $r['category_id'], 'name' => (string) $r['name'], 'subscribers' => (int) $r['subscribers']], $perCat),
			'notification_queue'      => $this->kuMailQueue(),
			'kunena_scheduled_tasks'  => $task,
			'these_tools'             => 'No tool here queues or sends mail unless called with notify: true.',
		];

		if ($joomlaMail && $p->get('sendEmails', 1) && $task !== null) {
			if ($mailTask === []) {
				$notes[] = 'No "Kunena - Send the mail notifications queued" scheduled task (type add.mailsqueue) exists, so queued notifications are never sent.';
			} elseif (!\in_array(1, array_map(static fn (array $t): int => (int) $t['state'], $mailTask), true)) {
				$notes[] = 'The "Kunena - Send the mail notifications queued" scheduled task (id ' . (int) $mailTask[0]['id'] . ') is not enabled, so queued notifications are never sent.';
			} elseif ($taskPlugin !== null && !(int) $taskPlugin) {
				$notes[] = 'The "Task - Kunena" plugin is disabled, so Kunena\'s scheduled tasks (including the mail queue) never run.';
			}
		}

		// --- Posting rules ------------------------------------------------------
		$posting = [
			'guests_may_post'          => (bool) $p->get('pubWrite', 0),
			'hold_guest_posts'         => (bool) $p->get('holdGuestPosts', 0),
			'hold_new_users_posts'     => (int) $p->get('holdNewUsersPosts', 0),
			'flood_protection_seconds' => (int) $p->get('floodProtection', 0),
			'max_links'                => (int) $p->get('maxLinks', 6),
			'links_in_subject_refused' => (bool) $p->get('urlSubjectTopic', 0),
			'captcha'                  => (int) $p->get('captcha', 0),
			'ip_tracking'              => (bool) $p->get('ipTracking', 1),
			'log_moderation'           => (bool) $p->get('logModeration', 0),
		];

		$kunenaPlugins = $db->setQuery(
			"SELECT element, enabled FROM " . $db->quoteName('#__extensions') . " WHERE type = 'plugin' AND folder = 'kunena' ORDER BY element"
		)->loadAssocList('element', 'enabled') ?: [];

		// The read tools let core.manage on com_kunena see the whole forum, which matches Kunena's own rights while its
		// "Joomla" integration (plg_kunena_joomla) decides access: then that permission makes a Kunena administrator.
		if (empty($kunenaPlugins['joomla'])) {
			$notes[] = 'Kunena\'s "Joomla" access integration (plg_kunena_joomla) is off or missing. These tools\' read access follows Joomla\'s '
				. 'core.manage on com_kunena, which then may not match who Kunena itself treats as an administrator: check who has that permission.';
		}

		// --- Counters -----------------------------------------------------------
		$drift = array_values(array_filter($this->kuCategoryDrift(), static fn (array $c): bool => $c['drift']));

		if ($drift !== []) {
			$issues[] = \count($drift) . ' categor' . (\count($drift) === 1 ? 'y has' : 'ies have') . ' stored counters that differ from a fresh count. Run recount_kunena_statistics.';
		}

		$orphans = (int) $db->setQuery(
			'SELECT COUNT(*) FROM ' . $db->quoteName('#__kunena_messages') . ' m LEFT JOIN ' . $db->quoteName('#__kunena_topics') . ' t ON t.id = m.thread WHERE t.id IS NULL'
		)->loadResult();

		if ($orphans > 0) {
			$issues[] = $orphans . ' post(s) belong to no topic.';
		}

		// --- Kunena Discuss -----------------------------------------------------
		$discussRow = $db->setQuery(
			"SELECT enabled, params FROM " . $db->quoteName('#__extensions') . " WHERE type = 'plugin' AND folder = 'content' AND element = 'kunenadiscuss'"
		)->loadAssoc();
		$discuss = null;

		if ($discussRow) {
			$dp      = new Registry((string) $discussRow['params']);
			$links   = $this->kuDiscussMap();
			$broken  = [];

			foreach ($links as $topicId => $articles) {
				$t = $db->setQuery('SELECT hold, moved_id FROM ' . $db->quoteName('#__kunena_topics') . ' WHERE id = ' . (int) $topicId)->loadAssoc();

				if (!$t || ((int) $t['hold'] !== 0 && (int) $t['moved_id'] === 0)) {
					$broken[] = ['topic_id' => (int) $topicId, 'articles' => $articles, 'state' => $t ? $this->kuHoldLabel((int) $t['hold']) : 'missing'];
				}
			}

			if ($broken !== []) {
				$issues[] = \count($broken) . ' Kunena Discuss link(s) point at a hidden or missing topic; those article pages can return a 500 error.';
			}

			$discuss = [
				'version'          => $versions['discuss'],
				'enabled'          => (bool) $discussRow['enabled'],
				'create'           => ['0' => 'on the first reply', '1' => 'on the first visit'][(string) $dp->get('create', 0)] ?? (string) $dp->get('create', 0),
				'category_mapping' => (string) $dp->get('category_mapping', ''),
				'default_category' => (int) $dp->get('default_category', 0),
				'allow_categories' => (string) $dp->get('allow_categories', ''),
				'deny_categories'  => (string) $dp->get('deny_categories', ''),
				'topic_owner'      => $dp->get('topic_owner', '') === '' ? 'the article\'s author' : (int) $dp->get('topic_owner'),
				'bbcode'           => (string) $dp->get('bbcode', ''),
				'add_article_snippet' => (bool) $dp->get('add_article_snippet', 0),
				'links'            => $this->kuTableExists('kunenadiscuss') ? $this->kuCount('kunenadiscuss') : 0,
				'broken_links'     => $broken,
			];
		}

		return ToolResult::json([
			'ok'         => $issues === [],
			'versions'   => $versions,
			'enabled'    => (bool) $enabled,
			'totals'     => [
				'categories' => $this->kuCount('kunena_categories'),
				'topics'     => $this->kuCount('kunena_topics', 'hold = 0 AND moved_id = 0'),
				'posts'      => $this->kuCount('kunena_messages', 'hold = 0'),
				'unapproved' => $this->kuCount('kunena_messages', 'hold = 1'),
				'trashed'    => $this->kuCount('kunena_messages', 'hold IN (2,3)'),
				'users'      => $this->kuCount('kunena_users'),
			],
			'mail'       => $mail,
			'posting'    => $posting,
			'kunena_plugins' => array_map('boolval', $kunenaPlugins),
			'counter_drift' => $drift,
			'discuss'    => $discuss,
			'urls'       => $this->kuTableExists('forsef_urls')
				? '4SEF is installed and builds this forum\'s URLs: moving a topic or renaming a category alias gives it a new address, and the old one needs a 301 in 4SEF.'
				: 'Kunena builds its own URLs (no 4SEF tables found).',
			'issues'     => $issues,
			'notes'      => $notes,
		]);
	}
}
