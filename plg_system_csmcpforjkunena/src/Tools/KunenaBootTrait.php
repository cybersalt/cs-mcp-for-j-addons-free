<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/**
 * Shared orientation and safety rails for every Kunena tool.
 *
 * Built against Kunena 7.1.1 (Cupramontana, 2026-11-10) and Kunena Discuss
 * 6.0.5 and 6.2.2, on Joomla 5.4 / 6.
 *
 * ---------------------------------------------------------------------------
 * HOW THESE TOOLS RUN KUNENA
 * ---------------------------------------------------------------------------
 *
 * Every write goes through Kunena's own classes (KunenaCategory, KunenaTopic,
 * KunenaMessage, KunenaPoll, KunenaBan...), so counters, user topics, read
 * marks, plugin events and the activity integration change exactly as when the
 * same thing is done in Kunena. kuRun() runs them inside an administrator
 * application whose identity is the MCP token's account (see
 * KunenaAdminApplication for why), so KunenaUserHelper::getMyself() is that
 * account and every Kunena permission check is made for it, from its real
 * Kunena rights: Kunena's "every back-end user is a global administrator"
 * shortcut is switched off for these tools (KunenaAdminApplication::isClient()).
 *
 * ---------------------------------------------------------------------------
 * MAIL
 * ---------------------------------------------------------------------------
 *
 * Kunena 7.1 does not mail from inside save(). Its controllers call
 * KunenaMessage::processNotification() after a post, which writes a row into
 * #__kunena_notifications_mailsqueue; the "Kunena" scheduled task
 * (plg_task_kunena) sends the queue later. Approving a post calls
 * sendNotification(..., true), which sends at once, and Kunena Discuss's reply
 * form calls the old sendNotification(), which also sends at once. Banning a
 * user mails them when sendMailUserBanned is on. Every tool here sends and
 * queues nothing unless it is called with notify: true, and every posting tool
 * reports the mail queue before and after.
 *
 * ---------------------------------------------------------------------------
 * KUNENA DISCUSS
 * ---------------------------------------------------------------------------
 *
 * #__kunenadiscuss maps an article (content_id) to its forum topic
 * (thread_id). The plugin renders that topic under the article; when the
 * topic is trashed it throws and the ARTICLE returns a 500 (cybersalt.com, 16
 * Nov 2026). So no tool here trashes, unapproves or permanently deletes a
 * topic, or the first post of a topic, that an article points to. Unlink it
 * first with set_kunena_discuss_link if that is really wanted.
 */
trait KunenaBootTrait
{
	private static ?bool $kuInstalledCache = null;

	private static ?array $kuTableListCache = null;

	// -----------------------------------------------------------------------
	// Presence and identity
	// -----------------------------------------------------------------------

	/** kunena_<area>, so a Tool access rule can pick out this add-on's areas. */
	public function getCategory(): string
	{
		return 'kunena_' . parent::getCategory();
	}

	protected function kuInstalled(): bool
	{
		if (self::$kuInstalledCache !== null) {
			return self::$kuInstalledCache;
		}

		self::$kuInstalledCache = is_dir(JPATH_ADMINISTRATOR . '/components/com_kunena')
			&& class_exists(\Kunena\Forum\Libraries\Forum\KunenaForum::class)
			&& $this->kuTableExists('kunena_topics');

		return self::$kuInstalledCache;
	}

	protected function kuNotInstalledError(): ToolResult
	{
		return ToolResult::json([
			'ok'    => false,
			'error' => 'Kunena (com_kunena with its Kunena Framework library) is not installed on this site, or its tables are missing.',
			'note'  => 'Kunena is free: kunena.org. This add-on was built against Kunena 7.1.1.',
		], true);
	}

	/** @return array{component:?string,library:?string,package:?string,discuss:?string} */
	protected function kuVersions(): array
	{
		$rows = $this->db->setQuery(
			$this->db->getQuery(true)
				->select([$this->db->quoteName('element'), $this->db->quoteName('type'), $this->db->quoteName('folder'), $this->db->quoteName('manifest_cache')])
				->from($this->db->quoteName('#__extensions'))
				->whereIn($this->db->quoteName('element'), ['com_kunena', 'kunena', 'pkg_kunena', 'kunenadiscuss'], \Joomla\Database\ParameterType::STRING)
		)->loadAssocList() ?: [];

		$out = ['component' => null, 'library' => null, 'package' => null, 'discuss' => null];

		foreach ($rows as $row) {
			$decoded = json_decode((string) $row['manifest_cache'], true);
			$version = \is_array($decoded) && !empty($decoded['version']) ? (string) $decoded['version'] : null;

			if ($row['element'] === 'com_kunena') {
				$out['component'] = $version;
			} elseif ($row['element'] === 'pkg_kunena') {
				$out['package'] = $version;
			} elseif ($row['element'] === 'kunena' && $row['type'] === 'library') {
				$out['library'] = $version;
			} elseif ($row['element'] === 'kunenadiscuss' && $row['folder'] === 'content') {
				$out['discuss'] = $version;
			}
		}

		return $out;
	}

	// -----------------------------------------------------------------------
	// Tables
	// -----------------------------------------------------------------------

	/** $name without the prefix, e.g. 'kunena_topics' or 'kunenadiscuss'. */
	protected function kuTableExists(string $name): bool
	{
		if (self::$kuTableListCache === null) {
			self::$kuTableListCache = $this->db->getTableList();
		}

		return \in_array($this->db->getPrefix() . $name, self::$kuTableListCache, true);
	}

	protected function kuCount(string $table, string $where = ''): int
	{
		return (int) $this->db->setQuery(
			'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__' . $table) . ($where !== '' ? ' WHERE ' . $where : '')
		)->loadResult();
	}

	/**
	 * Kunena's saved settings, straight from #__extensions (Kunena 7 keeps its
	 * configuration in com_kunena's params). A setting never saved is absent
	 * and Kunena uses config.xml's default.
	 */
	protected function kuParams(): Registry
	{
		$raw = (string) $this->db->setQuery(
			"SELECT params FROM " . $this->db->quoteName('#__extensions') . " WHERE type = 'component' AND element = 'com_kunena'"
		)->loadResult();

		return new Registry($raw !== '' ? $raw : '{}');
	}

	/** Settings holding keys or passwords: never shown, written only on purpose. */
	private static array $KU_SECRET_SETTINGS = ['stopForumSpamKey', 'ebayApiKey', 'blueskyappPasswordOfApp', 'XConsumerKey', 'XConsumerSecret', 'googleMapApiKey'];

	/**
	 * Every setting of Kunena's Configuration screen, from its config.xml:
	 * name => {tab, label, type, default, options}. Fields marked
	 * config="false" (screen helpers) are left out, as KunenaConfig does.
	 *
	 * @return array<string,array{tab:string,label:string,type:string,default:mixed,options:array,multiple:bool}>
	 */
	protected function kuConfigFields(): array
	{
		$file = JPATH_ADMINISTRATOR . '/components/com_kunena/config.xml';
		$xml  = is_file($file) ? simplexml_load_file($file) : false;

		if (!$xml) {
			return [];
		}

		$lang = Factory::getApplication()->getLanguage();
		// The Configuration screen's labels are spread over Kunena's admin language files.
		foreach (['com_kunena', 'com_kunena.views', 'com_kunena.models', 'com_kunena.controllers', 'com_kunena.libraries'] as $file) {
			$lang->load($file, JPATH_ADMINISTRATOR) || $lang->load($file, JPATH_ADMINISTRATOR . '/components/com_kunena');
		}
		$out = [];

		foreach ($xml->fieldset as $tab) {
			foreach ($tab->xpath('.//field') ?: [] as $field) {
				$a    = $field->attributes();
				$name = (string) ($a['name'] ?? '');

				if ($name === '' || str_starts_with($name, '@') || (string) ($a['config'] ?? '') === 'false' || (string) ($a['type'] ?? '') === 'spacer') {
					continue;
				}

				$options = [];

				foreach ($field->option as $o) {
					$options[(string) $o['value']] = \Joomla\CMS\Language\Text::_(trim((string) $o));
				}

				$out[$name] = [
					'tab'      => (string) $tab['name'],
					'label'    => \Joomla\CMS\Language\Text::_((string) ($a['label'] ?? '')),
					'type'     => (string) ($a['type'] ?? 'text'),
					'default'  => isset($a['default']) ? (string) $a['default'] : null,
					'options'  => $options,
					'multiple' => (string) ($a['multiple'] ?? '') === 'true',
				];
			}
		}

		return $out;
	}

	/**
	 * What each category's counters should be, counted fresh: visible topics
	 * (hold 0, not a shadow), the sum of their posts, and the last of them.
	 * Compared with what Kunena has stored.
	 *
	 * @return array<int,array{id:int,name:string,stored:array,actual:array,drift:bool}>
	 */
	protected function kuCategoryDrift(): array
	{
		$db   = $this->db;
		$cats = $db->setQuery(
			'SELECT id, name, parentid, numTopics, numPosts, last_topic_id, last_post_id, last_post_time FROM ' . $db->quoteName('#__kunena_categories') . ' ORDER BY id'
		)->loadAssocList('id') ?: [];
		$sums = $db->setQuery(
			'SELECT category_id, COUNT(*) AS topics, SUM(posts) AS posts FROM ' . $db->quoteName('#__kunena_topics')
			. ' WHERE hold = 0 AND moved_id = 0 GROUP BY category_id'
		)->loadAssocList('category_id') ?: [];
		$lasts = $db->setQuery(
			'SELECT t.category_id, t.id, t.last_post_id, t.last_post_time FROM ' . $db->quoteName('#__kunena_topics') . ' t'
			. ' WHERE t.hold = 0 AND t.moved_id = 0 ORDER BY t.last_post_time DESC, t.last_post_id DESC'
		)->loadAssocList() ?: [];

		$last = [];

		foreach ($lasts as $row) {
			$last[(int) $row['category_id']] ??= $row;
		}

		$out = [];

		foreach ($cats as $id => $c) {
			$actual = [
				'num_topics'     => (int) ($sums[$id]['topics'] ?? 0),
				'num_posts'      => (int) ($sums[$id]['posts'] ?? 0),
				'last_topic_id'  => (int) ($last[$id]['id'] ?? 0),
				'last_post_id'   => (int) ($last[$id]['last_post_id'] ?? 0),
				'last_post_time' => (int) ($last[$id]['last_post_time'] ?? 0),
			];
			$stored = [
				'num_topics'     => (int) $c['numTopics'],
				'num_posts'      => (int) $c['numPosts'],
				'last_topic_id'  => (int) $c['last_topic_id'],
				'last_post_id'   => (int) $c['last_post_id'],
				'last_post_time' => (int) $c['last_post_time'],
			];

			$out[(int) $id] = ['id' => (int) $id, 'name' => (string) $c['name'], 'stored' => $stored, 'actual' => $actual, 'drift' => $stored !== $actual];
		}

		return $out;
	}

	// -----------------------------------------------------------------------
	// Access
	// -----------------------------------------------------------------------

	/** Every tool: a signed-in account. */
	protected function kuRequireUser(User $actor): void
	{
		if ($actor->guest || (int) $actor->id === 0) {
			throw new \RuntimeException('Kunena tools require an authenticated user.');
		}
	}

	/**
	 * Kunena's administrator: core.manage on com_kunena (what its admin entry
	 * point checks), then any further Joomla action named. Forum actions
	 * (posting, moderating) are checked by Kunena itself, for this account,
	 * inside kuRun().
	 */
	protected function kuRequireManage(User $actor, string ...$actions): void
	{
		$this->kuRequireUser($actor);

		if (!$actor->authorise('core.manage', 'com_kunena')) {
			throw new \RuntimeException('This account lacks core.manage on com_kunena, which Kunena\'s administrator requires.');
		}

		foreach ($actions as $action) {
			if (!$actor->authorise($action, 'com_kunena')) {
				throw new \RuntimeException('This account is not granted ' . $action . ' on com_kunena.');
			}
		}
	}

	/**
	 * Members' email and IP addresses: one rule for every tool. Users: Manage
	 * (core.manage on com_users), as for list_kunena_users' include_email, or
	 * the account's own.
	 */
	protected function kuMaySeeContact(User $actor, int $ownerId = 0): bool
	{
		return ($ownerId > 0 && $ownerId === (int) $actor->id) || $actor->authorise('core.manage', 'com_users');
	}

	/** Drop ip / email keys from an output row the actor may not see them in. */
	protected function kuStripContact(array $row, User $actor, int $ownerId = 0): array
	{
		if (!$this->kuMaySeeContact($actor, $ownerId)) {
			unset($row['ip'], $row['email']);
		}

		return $row;
	}

	// -----------------------------------------------------------------------
	// Running Kunena's own code
	// -----------------------------------------------------------------------

	/**
	 * Run $fn with an administrator application installed as the global
	 * application and the MCP account as its identity and as Kunena's
	 * "myself", then restore.
	 *
	 * @template T
	 * @param  callable():T $fn
	 * @return T
	 */
	protected function kuRun(User $actor, callable $fn)
	{
		$original = Factory::$application;
		$obLevel  = ob_get_level();

		try {
			$container = Factory::getContainer();
			// A fresh, empty input: Kunena's code must not read the MCP request's
			// own parameters as if they were a form post. (Joomla 5's application
			// wants its CMS Input class; Joomla 6 only has the framework one.)
			$input     = class_exists(\Joomla\CMS\Input\Input::class) ? new \Joomla\CMS\Input\Input([]) : new \Joomla\Input\Input([]);
			$admin     = new KunenaAdminApplication($input, $container->get('config'), null, $container);
			$admin->setDispatcher($container->get(\Joomla\Event\DispatcherInterface::class));
			$admin->setLogger($container->get(\Psr\Log\LoggerInterface::class));
			$admin->setSession($container->get(\Joomla\Session\SessionInterface::class));
			$admin->setUserFactory($container->get(\Joomla\CMS\User\UserFactoryInterface::class));
			$admin->setMenuFactory($container->get(\Joomla\CMS\Menu\MenuFactoryInterface::class));
			$admin->loadLanguage();
			$admin->loadIdentity($actor);
			Factory::$application = $admin;

			// What Kunena's component boot (ForumComponent::boot()) loads: its
			// constants (KPATH_SITE, KURL_MEDIA...) and its bundled libraries.
			// Both files guard against a second load.
			require_once JPATH_ADMINISTRATOR . '/components/com_kunena/api/api.php';

			if (is_file(JPATH_LIBRARIES . '/kunena/External/autoload.php')) {
				require_once JPATH_LIBRARIES . '/kunena/External/autoload.php';
			}

			// Kunena reads "myself" once, when KunenaUserHelper is first loaded.
			// Read it again so it is this account whatever ran before.
			\Kunena\Forum\Libraries\User\KunenaUserHelper::initialize();

			// Kunena grants nothing to an account without a Kunena profile row
			// (KunenaAccess::isAdmin() checks exists() first), and creates that
			// row the first time a member uses the forum. Do the same here.
			$me = \Kunena\Forum\Libraries\User\KunenaUserHelper::getMyself();

			if ($me && (int) $me->userid > 0 && !$me->exists()) {
				$me->save();
			}
			\Kunena\Forum\Libraries\Forum\KunenaForum::setup();
			\Kunena\Forum\Libraries\Factory\KunenaFactory::loadLanguage('com_kunena', 'site');
			\Kunena\Forum\Libraries\Factory\KunenaFactory::loadLanguage('com_kunena', 'admin');

			return $fn();
		} finally {
			// Kunena collects moderation-log entries and writes them from its
			// shutdown handler, which only its own entry points register.
			try {
				\Kunena\Forum\Libraries\Log\KunenaLog::flush();
			} catch (\Throwable $e) {
				// The log is a record, never a reason to fail the action.
			}

			// Kunena's "myself" stays the MCP account, which is also this API
			// request's own identity, so nothing after us sees another user.
			Factory::$application = $original;

			// Kunena renders through output buffers in places; an exception in
			// between would leave one open and swallow our response.
			while (ob_get_level() > $obLevel) {
				ob_end_clean();
			}
		}
	}

	/**
	 * A forum member by Joomla user id (inside kuRun()), or null when no such
	 * Joomla account exists. A member who has never used the forum has no
	 * Kunena profile row yet; it is created, as Kunena's own user screen does
	 * when it saves a member, so moderator rights, bans and karma can be set.
	 */
	protected function kuMember(int $userId): ?\Kunena\Forum\Libraries\User\KunenaUser
	{
		if ($userId <= 0 || !(int) $this->db->setQuery('SELECT COUNT(*) FROM ' . $this->db->quoteName('#__users') . ' WHERE id = ' . $userId)->loadResult()) {
			return null;
		}

		$user = \Kunena\Forum\Libraries\User\KunenaUserHelper::get($userId);

		if (!$user->exists()) {
			$user->save();
			$user = \Kunena\Forum\Libraries\User\KunenaUserHelper::get($userId, true);
		}

		return $user;
	}

	/** Kunena's configuration object (inside kuRun()). */
	protected function kuConfig(): \Kunena\Forum\Libraries\Config\KunenaConfig
	{
		return \Kunena\Forum\Libraries\Factory\KunenaFactory::getConfig();
	}

	protected function kuMe(): \Kunena\Forum\Libraries\User\KunenaUser
	{
		return \Kunena\Forum\Libraries\User\KunenaUserHelper::getMyself();
	}

	/** What Kunena's controllers do after a moderation action, when the forum logs moderation. */
	protected function kuLog(int $type, string $operation, array $data = [], $category = null, $topic = null, $targetUser = null): void
	{
		if (!$this->kuSetting('logModeration', 0)) {
			return;
		}

		try {
			\Kunena\Forum\Libraries\Log\KunenaLog::log($type, $operation, $data, $category, $topic, $targetUser);
		} catch (\Throwable $e) {
			// The log is a record, never a reason to fail the action.
		}
	}

	protected function kuClearCache(): void
	{
		try {
			\Kunena\Forum\Libraries\Cache\KunenaCacheHelper::clear();
		} catch (\Throwable $e) {
			// Best effort, as Kunena's own callers treat it.
		}
	}

	/** Kunena's activity integration (inside kuRun()). */
	protected function kuActivity(): object
	{
		return \Kunena\Forum\Libraries\Factory\KunenaFactory::getActivityIntegration();
	}

	// -----------------------------------------------------------------------
	// Mail
	// -----------------------------------------------------------------------

	/** @return array{rows:int,unsent:int}|null null when the table is missing (Kunena before 7.1) */
	protected function kuMailQueue(): ?array
	{
		if (!$this->kuTableExists('kunena_notifications_mailsqueue')) {
			return null;
		}

		return [
			'rows'   => $this->kuCount('kunena_notifications_mailsqueue'),
			'unsent' => $this->kuCount('kunena_notifications_mailsqueue', 'send = 0'),
		];
	}

	/**
	 * Queue Kunena's own new-post notification for $message when $notify, as
	 * its post controller does; otherwise nothing. Returns what to report.
	 */
	protected function kuNotify(\Kunena\Forum\Libraries\Forum\Message\KunenaMessage $message, bool $notify, ?array $queueBefore): array
	{
		if (!$notify) {
			return [
				'notify'       => false,
				'result'       => 'nothing queued or sent: notify was false, so Kunena\'s notification step was not run',
				'queue_before' => $queueBefore,
				'queue_after'  => $this->kuMailQueue(),
			];
		}

		try {
			$queued = $message->processNotification();
			$result = $queued
				? 'handed to Kunena: a row was written to its notification queue, which the Kunena scheduled task sends to subscribers, moderators and administrators per Kunena\'s settings'
				: 'Kunena queued nothing: Joomla\'s "Send Mail" or Kunena\'s sendEmails setting is off';
		} catch (\Throwable $e) {
			// Inside kuRun() the application's identity is the MCP account.
			$result = 'the post WAS saved, but Kunena\'s notification step failed: ' . $this->exceptionTextForClient($e, Factory::getApplication()->getIdentity() ?? new User());
		}

		return [
			'notify'       => true,
			'result'       => $result,
			'queue_before' => $queueBefore,
			'queue_after'  => $this->kuMailQueue(),
		];
	}

	// -----------------------------------------------------------------------
	// Kunena Discuss
	// -----------------------------------------------------------------------

	/**
	 * Every topic an article renders under itself: the stored links, articles
	 * naming a topic with {kunena_discuss:N}, and, for a link that points at a
	 * shadow of a moved or merged topic, the topic it ended up as (Kunena
	 * Discuss follows moved_id before it stores the new id on the next view).
	 *
	 * @return array<int,int[]> topic id => article ids pointing at it
	 */
	protected function kuDiscussMap(): array
	{
		$links = [];

		if ($this->kuTableExists('kunenadiscuss')) {
			foreach ($this->db->setQuery('SELECT content_id, thread_id FROM ' . $this->db->quoteName('#__kunenadiscuss'))->loadAssocList() ?: [] as $row) {
				$links[] = [(int) $row['thread_id'], (int) $row['content_id']];
			}
		}

		$tagged = $this->db->setQuery(
			'SELECT id, introtext, `fulltext` FROM ' . $this->db->quoteName('#__content')
			. " WHERE state = 1 AND (introtext LIKE '%{kunena\\_discuss:%' OR `fulltext` LIKE '%{kunena\\_discuss:%')"
		)->loadAssocList() ?: [];

		foreach ($tagged as $row) {
			if (preg_match_all('/{kunena_discuss:(\d+)}/', $row['introtext'] . "\n" . $row['fulltext'], $m)) {
				foreach ($m[1] as $topicId) {
					if ((int) $topicId > 0) {
						$links[] = [(int) $topicId, (int) $row['id']];
					}
				}
			}
		}

		if ($links === []) {
			return [];
		}

		$moved = $this->db->setQuery(
			'SELECT id, moved_id FROM ' . $this->db->quoteName('#__kunena_topics') . ' WHERE moved_id > 0'
		)->loadAssocList('id', 'moved_id') ?: [];

		$map = [];

		foreach ($links as [$topicId, $articleId]) {
			$seen = [];

			while ($topicId > 0 && !isset($seen[$topicId])) {
				$seen[$topicId] = true;

				if (!\in_array($articleId, $map[$topicId] ?? [], true)) {
					$map[$topicId][] = $articleId;
				}

				$topicId = (int) ($moved[$topicId] ?? 0);
			}
		}

		return $map;
	}

	/** Refuse an action that would hide a topic an article renders under itself. */
	protected function kuRefuseDiscussTopic(int $topicId, string $action): void
	{
		$articles = $this->kuDiscussMap()[$topicId] ?? [];

		if ($articles !== []) {
			throw new \RuntimeException(
				'Topic ' . $topicId . ' is the Kunena Discuss topic of article(s) ' . implode(', ', $articles)
				. '. Kunena Discuss renders it under the article and the article page returns a 500 error when the topic is hidden, so '
				. $action . ' is refused. Unlink it first with set_kunena_discuss_link (action "unlink") if that is really wanted. Nothing was changed.'
			);
		}
	}

	// -----------------------------------------------------------------------
	// URLs
	// -----------------------------------------------------------------------

	/** A note for any change that moves or renames a forum URL, when 4SEF owns Kunena's URLs. */
	protected function kuUrlNote(): ?string
	{
		if (!$this->kuTableExists('forsef_urls')) {
			return null;
		}

		return '4SEF is installed and builds this forum\'s URLs, so this change gives the affected topics or categories new addresses. '
			. 'The old addresses stop working unless 4SEF redirects them: check them, and add a 301 in 4SEF where needed.';
	}

	protected function kuTopicLink(int $catid, int $topicId, int $mesid = 0): string
	{
		return 'index.php?option=com_kunena&view=topic&catid=' . $catid . '&id=' . $topicId . ($mesid > 0 ? '&mesid=' . $mesid : '');
	}

	// -----------------------------------------------------------------------
	// Arguments
	// -----------------------------------------------------------------------

	protected function kuLimit(array $arguments, int $default = 50, int $max = 200): int
	{
		return max(1, min($max, (int) ($arguments['limit'] ?? $default)));
	}

	protected function kuOffset(array $arguments): int
	{
		return max(0, (int) ($arguments['offset'] ?? 0));
	}

	/** Ids from `ids` (array) or `id`, deduplicated, positive only. */
	protected function kuIds(array $arguments, string $what, int $max = 200): array
	{
		$raw = $arguments['ids'] ?? (isset($arguments['id']) ? [$arguments['id']] : []);
		$ids = array_values(array_unique(array_filter(array_map('intval', (array) $raw), static fn (int $i): bool => $i > 0)));

		if ($ids === []) {
			throw new \InvalidArgumentException('ids is required: one or more ' . $what . ' ids.');
		}

		if (\count($ids) > $max) {
			throw new \InvalidArgumentException('At most ' . $max . ' ids per call; got ' . \count($ids) . '.');
		}

		return $ids;
	}

	protected function kuLike(string $value): string
	{
		return $this->db->quote('%' . $this->db->escape($value, true) . '%', false);
	}

	/**
	 * A posting time as a Unix timestamp, or null for "now". Accepts anything
	 * strtotime() reads; no zone means UTC. Kunena refuses a time in the future
	 * (KunenaMessage::check() resets it to now), so we refuse it first.
	 */
	protected function kuTime(mixed $value, string $field): ?int
	{
		if ($value === null || $value === '') {
			return null;
		}

		if (\is_int($value)) {
			$ts = $value;
		} else {
			$value = (string) $value;
			$ts    = strtotime($value . (preg_match('/(Z|[+-]\d{2}:?\d{2}|UTC)$/i', $value) ? '' : ' UTC'));
		}

		if ($ts === false || $ts <= 0) {
			throw new \InvalidArgumentException($field . ' is not a date. Use YYYY-MM-DD HH:MM:SS (UTC), an ISO date with a zone, or a Unix timestamp.');
		}

		if ($ts > time() + 60) {
			throw new \InvalidArgumentException($field . ' is in the future; Kunena does not allow posts dated in the future. Nothing was written.');
		}

		return $ts;
	}

	/** Post text: BBCode, line breaks kept. Kunena stores it raw and escapes HTML when it shows it. */
	protected function kuBody(array $arguments, string $key, bool $required = true): ?string
	{
		if (!\array_key_exists($key, $arguments) || $arguments[$key] === null) {
			if ($required) {
				throw new \InvalidArgumentException($key . ' is required.');
			}

			return null;
		}

		$text = trim(str_replace("\r", '', (string) $arguments[$key]));

		if ($text === '' && $required) {
			throw new \InvalidArgumentException($key . ' is empty.');
		}

		if (\strlen($text) > 16000000) {
			throw new \InvalidArgumentException($key . ' is larger than Kunena\'s message column holds. Nothing was written.');
		}

		return $text;
	}

	/** A subject that fits Kunena's subject columns (TINYTEXT, 255 bytes), refused rather than cut. */
	protected function kuSubject(string $subject): string
	{
		$subject = trim(preg_replace('/\s+/u', ' ', $subject) ?? '');

		if ($subject === '') {
			throw new \InvalidArgumentException('subject is required.');
		}

		if (\strlen($subject) > 255) {
			throw new \InvalidArgumentException('subject is ' . \strlen($subject) . ' bytes; Kunena\'s subject columns hold 255. Nothing was written.');
		}

		return $subject;
	}

	/** A Kunena setting, or $default when this Kunena version has no such setting (KunenaConfig throws for unknown keys). */
	protected function kuSetting(string $key, mixed $default = null): mixed
	{
		try {
			return $this->kuConfig()->{$key};
		} catch (\Throwable $e) {
			return $default;
		}
	}

	/**
	 * A file extension a web server may run or a browser may run script from.
	 * Never accepted for an attachment, whatever Kunena's settings say, and
	 * never written into its allowed file or image types.
	 */
	protected function kuActiveExtension(string $ext): bool
	{
		return (bool) preg_match(
			'/^(php\d*|phtml|pht|phar|phps|inc|pl|py|cgi|sh|bash|shtml|s?html?|xhtml|svgz?|xml|xsl|xslt|js|mjs|exe|dll|bat|cmd|com|asp|aspx|jsp|htaccess|htpasswd|user\.ini|ini|swf|jar)$/i',
			trim($ext, " .\t")
		);
	}

	/** HTML in a post is shown as text by Kunena, so it is almost always a mistake. */
	protected function kuHtmlWarning(string $text): ?string
	{
		return preg_match('/<\/?[a-z][a-z0-9]*(\s[^>]*)?>/i', $text)
			? 'The text contains HTML tags. Kunena does not render HTML in posts: readers will see the tags as text. Use BBCode ([b], [url=...], [img], [quote]...).'
			: null;
	}

	// -----------------------------------------------------------------------
	// Posting (KunenaTopicController::post(), in order)
	// -----------------------------------------------------------------------

	/**
	 * The part of Kunena's post controller after newTopic()/newReply(): the
	 * same checks, Kunena's save(), its moderation log, then the extras the
	 * form can carry (poll, private part, subscription), and the notification
	 * step only when asked. Runs inside kuRun().
	 *
	 * @param array{notify:bool,time:?int,subscribe:bool,private_text:?string,poll:?array,is_new_topic:bool,parent_id:int} $opts
	 */
	protected function kuSavePost(
		\Kunena\Forum\Libraries\Forum\Topic\KunenaTopic $topic,
		\Kunena\Forum\Libraries\Forum\Message\KunenaMessage $message,
		\Kunena\Forum\Libraries\Forum\Category\KunenaCategory $category,
		array $opts
	): array {
		$me       = $this->kuMe();
		$warnings = [];
		$isNew    = (bool) $opts['is_new_topic'];

		// Remove the IP address when Kunena does not track them.
		if (!$this->kuSetting('ipTracking', 1)) {
			$message->ip = '';
		}

		// Hold posts of new users when configured (moderators are exempt).
		if (!$me->isModerator($category) && (int) $me->posts < (int) $this->kuSetting('holdNewUsersPosts', 0)) {
			$message->hold = 1;
			$warnings[]    = 'Kunena holds the posts of accounts with fewer than ' . (int) $this->kuSetting('holdNewUsersPosts', 0)
				. ' posts for approval, so this post waits in the moderation queue.';
		}

		$this->kuCheckPostText($topic, $message, $category);

		// Kunena's flood protection (TopicController::post()): moderators are exempt.
		$flood = (int) $this->kuSetting('floodProtection', 0);

		if ($flood > 0 && !$me->isModerator($category)) {
			$last = (int) $this->db->setQuery(
				'SELECT MAX(time) FROM ' . $this->db->quoteName('#__kunena_messages') . ' WHERE userid = ' . (int) $me->userid
			)->loadResult();

			if ($last > 0 && $last + $flood > time()) {
				throw new \InvalidArgumentException('Kunena\'s flood protection allows one post every ' . $flood . ' seconds for this account; wait ' . ($last + $flood - time()) . ' s. Nothing was written.');
			}
		}

		if ($opts['time'] !== null) {
			// Back-dating is not in Kunena's post form: moderators of the category only.
			if (!$me->isModerator($category)) {
				throw new \RuntimeException('Only a moderator of this category may give a post a past time. Nothing was written.');
			}

			$message->time = $opts['time'];

			if (!$isNew && $topic->exists() && $opts['time'] <= (int) $topic->last_post_time) {
				$warnings[] = 'time is not after the topic\'s last post, so Kunena moved it to one second after that post (posts in a topic have unique, increasing times).';
			}
		}

		$activity = $this->kuActivity();

		if ((int) $message->hold === 0) {
			$isNew ? $activity->onBeforePost($message) : $activity->onBeforeReply($message);
		} else {
			$activity->onBeforeHold($message);
		}

		$queueBefore = $this->kuMailQueue();

		if ($message->save() !== true) {
			throw new \RuntimeException('Kunena refused the post (its check() or a Kunena plugin said no). Nothing was written.');
		}

		if ($this->kuSetting('ipTracking', 1)) {
			$me->ip = $message->ip;
			$me->save();
		}

		if ($me->isModerator($category)) {
			$this->kuLog(
				\Kunena\Forum\Libraries\Log\KunenaLog::TYPE_ACTION,
				$isNew ? \Kunena\Forum\Libraries\Log\KunenaLog::LOG_TOPIC_CREATE : \Kunena\Forum\Libraries\Log\KunenaLog::LOG_POST_CREATE,
				['mesid' => $message->id, 'parentid' => $opts['parent_id']],
				$category,
				$topic
			);
		}

		$extras = [];

		if (!empty($opts['poll'])) {
			if (!$category->allowPolls || !$topic->isAuthorised('poll.create')) {
				$warnings[] = 'The poll was NOT created: polls are off in this category or this account may not create them. The post itself was saved.';
			} else {
				$poll        = $topic->getPoll();
				$poll->title = (string) $opts['poll']['title'];

				if (!empty($opts['poll']['ends'])) {
					$poll->polltimetolive = (string) $opts['poll']['ends'];
				}

				$poll->setOptions($opts['poll']['options']);
				$poll->save();
				$topic->poll_id = $poll->id;
				$topic->save();
				$extras['poll_id'] = (int) $poll->id;
			}
		}

		if (!empty($opts['private_text'])) {
			$extras['private_id'] = $this->kuSavePrivate($message, (string) $opts['private_text']);
		}

		$mail = $this->kuNotify($message, (bool) $opts['notify'], $queueBefore);

		if (!empty($opts['subscribe']) && !$topic->getUserTopic()->subscribed) {
			$topic->subscribe(1);
			$activity->onAfterSubscribe($topic, 1);
			$extras['subscribed'] = true;
		}

		$this->kuClearCache();

		return ['warnings' => $warnings, 'extras' => $extras, 'mail' => $mail];
	}

	/**
	 * The text rules Kunena's post controller applies to a new or edited post:
	 * links in subjects, links and images for new members, visible content,
	 * and the external-link limit. Throws before anything is written.
	 */
	protected function kuCheckPostText(
		\Kunena\Forum\Libraries\Forum\Topic\KunenaTopic $topic,
		\Kunena\Forum\Libraries\Forum\Message\KunenaMessage $message,
		\Kunena\Forum\Libraries\Forum\Category\KunenaCategory $category
	): void {
		$me = $this->kuMe();

		if ($this->kuSetting('urlSubjectTopic', 0) && preg_match('/\b(?:(?:https?|ftp):\/\/|www\.)\S+/i', (string) $message->subject)) {
			throw new \InvalidArgumentException('Kunena is set to refuse links in subjects (urlSubjectTopic). Nothing was written.');
		}

		if (!$me->checkUserAllowedLinksImages() && preg_match('/\[(url|img)[=\]]|https?:\/\//i', (string) $message->message)) {
			throw new \InvalidArgumentException('Kunena does not allow this account to post links or images yet (too few posts). Its form would strip them; nothing was written.');
		}

		if (trim(preg_replace('/\[[^\]]*\]/u', '', (string) $message->message) ?? '') === '' && !preg_match('/\[(img|attachment|video|article)/i', (string) $message->message)) {
			throw new \InvalidArgumentException('The message has no visible content. Nothing was written.');
		}

		if (!$me->isModerator($category) && !$me->isAdmin()) {
			preg_match_all('#\[url=?([^\]]*)\]|https?://[^\s\[\]<>"]+#i', (string) $message->message, $m);
			$external = 0;

			foreach ($m[0] as $link) {
				if (!\Joomla\CMS\Uri\Uri::isInternal(preg_replace('#^\[url=?|\]$#i', '', $link))) {
					$external++;
				}
			}

			if (!$topic->isAuthorised('approve') && $external >= (int) $this->kuSetting('maxLinks', 6) + 1) {
				throw new \InvalidArgumentException('The message has ' . $external . ' links; Kunena\'s spam protection allows ' . (int) $this->kuSetting('maxLinks', 6) . '. Nothing was written.');
			}
		}
	}

	/** The "private message" part of a post (visible to its author and the moderators), as Kunena's postPrivate() writes it. */
	protected function kuSavePrivate(\Kunena\Forum\Libraries\Forum\Message\KunenaMessage $message, string $body): int
	{
		$me                 = $this->kuMe();
		$moderator          = $me->isModerator($message->getCategory());
		$parent             = $message->getParent();
		$author             = $message->getAuthor();
		$pAuthor            = $parent->getAuthor();
		$private            = new \Kunena\Forum\Libraries\KunenaPrivate\KunenaPrivateMessage();
		$private->author_id = $author->userid;
		$private->subject   = $message->subject;
		$private->body      = $body;
		$private->posts()->add($message->id);

		if ($author->exists()) {
			$private->users()->add($author->userid);
		}

		if ($pAuthor->exists() && ($moderator || $pAuthor->isModerator($message->getCategory()))) {
			$private->users()->add($pAuthor->userid);
		}

		$private->save();

		$this->kuLog(
			\Kunena\Forum\Libraries\Log\KunenaLog::TYPE_ACTION,
			\Kunena\Forum\Libraries\Log\KunenaLog::LOG_PRIVATE_POST_CREATE,
			['id' => $private->id, 'mesid' => $message->id],
			$message->getCategory(),
			$message->getTopic(),
			$pAuthor
		);

		return (int) $private->id;
	}

	/** A poll argument {title, options[], ends?} checked, or null. */
	protected function kuPollArg(array $arguments): ?array
	{
		if (empty($arguments['poll'])) {
			return null;
		}

		$poll    = (array) $arguments['poll'];
		$title   = trim((string) ($poll['title'] ?? ''));
		$options = array_values(array_filter(array_map(static fn ($o): string => trim((string) $o), (array) ($poll['options'] ?? [])), static fn (string $o): bool => $o !== ''));

		if ($title === '' || \count($options) < 2) {
			throw new \InvalidArgumentException('poll needs a title and at least two options. Nothing was written.');
		}

		if (mb_strlen($title) > 150) {
			throw new \InvalidArgumentException('poll title is ' . mb_strlen($title) . ' characters; Kunena holds 150. Nothing was written.');
		}

		foreach ($options as $o) {
			if (mb_strlen($o) > 100) {
				throw new \InvalidArgumentException('A poll option is longer than the 100 characters Kunena holds: "' . mb_substr($o, 0, 40) . '…". Nothing was written.');
			}
		}

		$ends = null;

		if (!empty($poll['ends'])) {
			$ts = strtotime((string) $poll['ends'] . (preg_match('/(Z|[+-]\d{2}:?\d{2}|UTC)$/i', (string) $poll['ends']) ? '' : ' UTC'));

			if ($ts === false) {
				throw new \InvalidArgumentException('poll.ends is not a date. Nothing was written.');
			}

			$ends = gmdate('Y-m-d H:i:s', $ts);
		}

		return ['title' => $title, 'options' => $options, 'ends' => $ends];
	}

	// -----------------------------------------------------------------------
	// Categories (Kunena's CategoryController::internalSave(), in order)
	// -----------------------------------------------------------------------

	/** Category fields this add-on writes: argument => KunenaCategory property. */
	private static array $KU_CATEGORY_FIELDS = [
		'name'            => 'name',
		'alias'           => 'alias',
		'description'     => 'description',
		'headerdesc'      => 'headerdesc',
		'topictemplate'   => 'topictemplate',
		'published'       => 'published',
		'locked'          => 'locked',
		'review'          => 'review',
		'allow_anonymous' => 'allowAnonymous',
		'post_anonymous'  => 'postAnonymous',
		'allow_polls'     => 'allowPolls',
		'allow_ratings'   => 'allowRatings',
		'topic_ordering'  => 'topicOrdering',
		'icon'            => 'icon',
		'iconset'         => 'iconset',
		'class_sfx'       => 'class_sfx',
		'access_type'     => 'accesstype',
		'access'          => 'access',
		'pub_access'      => 'pubAccess',
		'pub_recurse'     => 'pubRecurse',
		'admin_access'    => 'adminAccess',
		'admin_recurse'   => 'adminRecurse',
		'channels'        => 'channels',
	];

	/** Fields only a global Kunena administrator may set (others inherit them from the parent). */
	private static array $KU_CATEGORY_ACCESS = ['accesstype', 'access', 'pubAccess', 'pubRecurse', 'adminAccess', 'adminRecurse', 'channels', 'class_sfx', 'params'];

	/** Every category below $id, published or not (Kunena's getChildren() skips unpublished and unreadable ones). @return int[] */
	protected function kuDescendantCategoryIds(int $id): array
	{
		$rows     = $this->db->setQuery('SELECT id, parentid FROM ' . $this->db->quoteName('#__kunena_categories'))->loadAssocList() ?: [];
		$children = [];

		foreach ($rows as $r) {
			$children[(int) $r['parentid']][] = (int) $r['id'];
		}

		$out   = [];
		$stack = $children[$id] ?? [];

		while ($stack !== []) {
			$c = array_pop($stack);

			if (\in_array($c, $out, true)) {
				continue;
			}

			$out[] = $c;
			array_push($stack, ...($children[$c] ?? []));
		}

		return $out;
	}

	/** JSON-schema properties for the writable category fields. */
	protected function kuCategorySchema(): array
	{
		$bool = static fn (string $d): array => ['type' => 'boolean', 'description' => $d];

		return [
			'name'            => ['type' => 'string', 'description' => 'Category name.'],
			'alias'           => ['type' => 'string', 'description' => 'URL alias. Default from the name. Kunena keeps old aliases so old links still resolve.'],
			'parent_id'       => ['type' => 'integer', 'description' => 'Parent category; 0 makes it a section (a section holds categories, not topics).'],
			'description'     => ['type' => 'string', 'description' => 'Description (BBCode).'],
			'headerdesc'      => ['type' => 'string', 'description' => 'Header text shown above the topic list (BBCode).'],
			'topictemplate'   => ['type' => 'string', 'description' => 'Text pre-filled in a new topic\'s editor.'],
			'published'       => ['type' => 'integer', 'description' => '1 published, 0 unpublished.'],
			'locked'          => $bool('Locked: only moderators may post.'),
			'review'          => $bool('Moderated: posts wait for approval.'),
			'allow_anonymous' => $bool('Allow anonymous posts.'),
			'post_anonymous'  => $bool('Anonymous by default.'),
			'allow_polls'     => $bool('Allow polls.'),
			'allow_ratings'   => $bool('Allow topic ratings.'),
			'topic_ordering'  => ['type' => 'string', 'description' => 'Topic order: lastpost, creation, alpha, views, posts.'],
			'icon'            => ['type' => 'string', 'description' => 'Category icon (Font Awesome class or image).'],
			'iconset'         => ['type' => 'string', 'description' => 'Topic icon set (default "default").'],
			'class_sfx'       => ['type' => 'string', 'description' => 'CSS class suffix. Global administrators only.'],
			'access_type'     => ['type' => 'string', 'description' => '"joomla.level" (viewing access levels) or "joomla.group" (user groups). Global administrators only.'],
			'access'          => ['type' => 'integer', 'description' => 'Viewing access level id (joomla.level). Global administrators only.'],
			'pub_access'      => ['type' => 'integer', 'description' => 'Group allowed to read (joomla.group). Global administrators only.'],
			'pub_recurse'     => $bool('Include child groups of pub_access.'),
			'admin_access'    => ['type' => 'integer', 'description' => 'Second group allowed (joomla.group).'],
			'admin_recurse'   => $bool('Include child groups of admin_access.'),
			'channels'        => ['type' => 'string', 'description' => 'Comma-separated category ids shown as channels, or "THIS" / "CHILDREN".'],
			'access_post'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Joomla groups (or levels) that may START topics. Global administrators only.'],
			'access_reply'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Joomla groups (or levels) that may REPLY. Global administrators only.'],
			'params'          => ['type' => 'object', 'description' => 'Other category params to merge (a null value removes the key). Global administrators only.'],
			'moderators_add'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'User ids to make moderators of this category.'],
			'moderators_remove' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'User ids to remove as moderators of this category.'],
			'aliases_remove'  => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Old aliases to delete (the current alias cannot be deleted).'],
		];
	}

	/**
	 * Apply the category arguments and save, with Kunena's own rules. Runs
	 * inside kuRun(). Returns warnings.
	 */
	protected function kuSaveCategory(\Kunena\Forum\Libraries\Forum\Category\KunenaCategory $category, array $arguments): array
	{
		$me       = $this->kuMe();
		$exists   = $category->exists();
		$warnings = [];
		$parentId = \array_key_exists('parent_id', $arguments) ? (int) $arguments['parent_id'] : (int) $category->parentid;
		$parent   = \Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper::get($parentId);

		if ($parentId > 0 && !$parent->exists()) {
			throw new \InvalidArgumentException('No parent category with id ' . $parentId . '. Nothing was saved.');
		}

		if ($exists && $parentId === (int) $category->id) {
			throw new \InvalidArgumentException('A category cannot be its own parent. Nothing was saved.');
		}

		if ($exists && $parentId > 0 && \in_array($parentId, $this->kuDescendantCategoryIds((int) $category->id), true)) {
			throw new \InvalidArgumentException('Category ' . $parentId . ' is inside this category; moving it there would make a loop. Nothing was saved.');
		}

		if ($exists && !$category->isAuthorised('admin')) {
			throw new \RuntimeException('This account is not a Kunena administrator of "' . $category->name . '". Nothing was saved.');
		}

		if (!$exists && !$me->isAdmin($parent)) {
			throw new \RuntimeException('This account is not a Kunena administrator of the parent category' . ($parentId === 0 ? ' (a new section needs a global administrator)' : '') . '. Nothing was saved.');
		}

		if ($exists && $category->isCheckedOut((int) $me->userid)) {
			throw new \RuntimeException('"' . $category->name . '" is checked out by another user in Kunena\'s admin. Nothing was saved.');
		}

		$data = [];

		foreach (self::$KU_CATEGORY_FIELDS as $arg => $prop) {
			if (\array_key_exists($arg, $arguments)) {
				$value       = $arguments[$arg];
				$data[$prop] = \is_bool($value) ? (int) $value : $value;
			}
		}

		if (isset($data['name'])) {
			$data['name'] = trim((string) $data['name']);

			if ($data['name'] === '') {
				throw new \InvalidArgumentException('name cannot be empty. Nothing was saved.');
			}
		}

		if (!$exists && empty($data['name'])) {
			throw new \InvalidArgumentException('name is required for a new category. Nothing was saved.');
		}

		if (isset($data['accesstype']) && !\in_array($data['accesstype'], ['joomla.level', 'joomla.group'], true)) {
			throw new \InvalidArgumentException('access_type must be "joomla.level" or "joomla.group". Nothing was saved.');
		}

		// Kunena prints icon and class_sfx into class="..." attributes, and
		// builds a file path from iconset, all unescaped: class names only, and
		// an icon set that exists.
		foreach (['icon', 'class_sfx'] as $prop) {
			if (isset($data[$prop]) && !preg_match('/^[a-z0-9 _-]{0,100}$/i', (string) $data[$prop])) {
				throw new \InvalidArgumentException($prop . ' takes CSS class names only (letters, digits, spaces, "-" and "_", up to 100 characters). Nothing was saved.');
			}
		}

		if (isset($data['iconset'])) {
			$data['iconset'] = (string) $data['iconset'];

			if (!preg_match('/^[a-z0-9_-]+$/i', $data['iconset']) || !is_dir(JPATH_ROOT . '/media/kunena/topic_icons/' . $data['iconset'])) {
				throw new \InvalidArgumentException('iconset must be the name of a folder in media/kunena/topic_icons (e.g. "default"). Nothing was saved.');
			}
		}

		if (isset($data['topicOrdering']) && !\in_array($data['topicOrdering'], ['lastpost', 'creation', 'alpha', 'views', 'posts'], true)) {
			throw new \InvalidArgumentException('topic_ordering must be lastpost, creation, alpha, views or posts. Nothing was saved.');
		}

		if (isset($data['published']) && !\in_array((int) $data['published'], [0, 1], true)) {
			throw new \InvalidArgumentException('published must be 1 or 0. Nothing was saved.');
		}

		if (isset($data['published'])) {
			$data['published'] = (int) $data['published'];
		}

		// Moving needs admin rights in the old and the new parent.
		if ($parentId !== (int) $category->parentid || !$exists) {
			if (!$me->isAdmin($parent) || ($exists && !$me->isAdmin($category->getParent()))) {
				throw new \RuntimeException('Moving a category needs Kunena administrator rights in both the old and the new parent. Nothing was saved.');
			}

			$data['parentid'] = $parentId;
		}

		$paramPatch = (array) ($arguments['params'] ?? []);

		foreach (['access_post', 'access_reply'] as $key) {
			if (\array_key_exists($key, $arguments)) {
				$paramPatch[$key] = array_values(array_map('strval', array_map('intval', (array) $arguments[$key])));
			}
		}

		if ($paramPatch !== []) {
			$params = $category->params instanceof Registry ? $category->params : new Registry($category->params);

			foreach ($paramPatch as $k => $v) {
				$v === null ? $params->remove($k) : $params->set($k, $v);
			}

			$data['params'] = $params->toArray();
		}

		// Only a global administrator may set access control; others inherit it from the parent.
		if (!$me->isAdmin()) {
			$asked = array_intersect(array_keys($data), self::$KU_CATEGORY_ACCESS);

			if ($asked !== []) {
				$warnings[] = 'Not saved: ' . implode(', ', $asked) . ' (only a global Kunena administrator may change access; the category takes them from its parent).';

				foreach ($asked as $k) {
					unset($data[$k]);
				}
			}

			if (!$exists || $parentId !== (int) $category->parentid) {
				$inherit = [];

				foreach (self::$KU_CATEGORY_ACCESS as $k) {
					$inherit[$k] = $parent->{$k};
				}

				$category->bind($inherit, self::$KU_CATEGORY_ACCESS, true);
			}
		}

		if (!$exists) {
			// Kunena's admin form always posts every field; a category built in
			// code starts with nulls, which its table refuses (int $access).
			// Access fields default to the parent's, as Kunena's form shows them.
			$inheritFrom = $parent->exists() ? $parent : null;
			$data += [
				'accesstype'       => $inheritFrom ? (string) $inheritFrom->accesstype : 'joomla.level',
				'access'           => $inheritFrom ? (int) $inheritFrom->access : 1,
				'pubAccess'        => $inheritFrom ? (int) $inheritFrom->pubAccess : 1,
				'pubRecurse'       => $inheritFrom ? (int) $inheritFrom->pubRecurse : 1,
				'adminAccess'      => $inheritFrom ? (int) $inheritFrom->adminAccess : 0,
				'adminRecurse'     => $inheritFrom ? (int) $inheritFrom->adminRecurse : 1,
				'channels'         => 'THIS',
				'icon'             => '',
				'icon_id'          => 0,
				'locked'           => 0,
				'review'           => 0,
				'allowAnonymous'   => 0,
				'postAnonymous'    => 0,
				'allowPolls'       => 0,
				'allowRatings'     => 0,
				'hits'             => 0,
				'description'      => '',
				'headerdesc'       => '',
				'topictemplate'    => '',
				'class_sfx'        => '',
				'topicOrdering'    => 'lastpost',
				'iconset'          => 'default',
				'published'        => 1,
				'numTopics'        => 0,
				'numPosts'         => 0,
				'last_topic_id'    => 0,
				'last_post_id'     => 0,
				'last_post_time'   => 0,
				'checked_out'      => 0,
				'checked_out_time' => '1000-01-01 00:00:00',
			];

			// A non-global administrator's category keeps the params it took from
			// the parent above (access_post / access_reply), as in Kunena's admin.
			if (!isset($data['params']) && $me->isAdmin()) {
				$data['params'] = [];
			}

			$data['ordering'] = 99999;
		}

		$category->bind($data, array_keys($data), true);

		if (!$exists) {
			// Kunena's admin form always posts the forum index display choices
			// (3 = show parent and children); values already set are kept.
			$params  = $category->params instanceof Registry ? $category->params : new Registry($category->params);
			$display = $params->get('display');
			$index   = $params->get('display.index');

			if (($display === null || \is_object($display) || \is_array($display)) && ($index === null || \is_object($index) || \is_array($index))) {
				$params->def('display.index.parent', '3');
				$params->def('display.index.children', '3');
			}

			$category->params = $params;
		}

		if (!$category->save()) {
			throw new \RuntimeException('Kunena refused to save the category (most often an alias already used by another category or a Kunena view). Nothing was saved.');
		}

		foreach ((array) ($arguments['aliases_remove'] ?? []) as $alias) {
			if (!$category->deleteAlias((string) $alias)) {
				$warnings[] = 'Alias "' . $alias . '" was not deleted (it is the current alias or not this category\'s).';
			}
		}

		if (!$this->kuMarkCurrentAlias($category)) {
			$warnings[] = 'Kunena saved no alias row for "' . $category->alias . '"; Recount Statistics (recount_kunena_statistics) adds missing ones.';
		}

		foreach (['moderators_add' => true, 'moderators_remove' => false] as $arg => $value) {
			foreach ((array) ($arguments[$arg] ?? []) as $userId) {
				$user = \Kunena\Forum\Libraries\User\KunenaUserHelper::get((int) $userId);

				if (!$user->exists()) {
					$warnings[] = 'User ' . (int) $userId . ' does not exist; not ' . ($value ? 'added' : 'removed') . ' as moderator.';
					continue;
				}

				$category->setModerator($user, $value);
			}
		}

		$category->checkIn();
		$this->kuClearCache();

		if ($exists && (isset($data['alias']) || isset($data['parentid']))) {
			if ($note = $this->kuUrlNote()) {
				$warnings[] = $note;
			}
		} elseif (!$exists && $this->kuTableExists('forsef_urls')) {
			$warnings[] = '4SEF builds this forum\'s URLs and stores a new address the first time a page links to it: clear the site cache '
				. '(core clear_cache), open the forum index once, then check the new category\'s address answers 200.';
		}

		return $warnings;
	}

	/**
	 * Mark the category's current alias row as its default (state 1) and its old
	 * aliases 0, as Kunena's sample data and SQL-built forums have them. Kunena's
	 * save() writes every new alias row with the column default 0, in its admin
	 * too. Returns false when the current alias has no row.
	 */
	protected function kuMarkCurrentAlias(\Kunena\Forum\Libraries\Forum\Category\KunenaCategory $category): bool
	{
		$alias = (string) $category->alias !== '' ? (string) $category->alias : (string) $category->id;
		$db    = $this->db;
		$where = $db->quoteName('type') . " = 'catid' AND " . $db->quoteName('item') . ' = ' . $db->quote((string) (int) $category->id);

		$db->setQuery(
			'UPDATE ' . $db->quoteName('#__kunena_aliases')
			. ' SET ' . $db->quoteName('state') . ' = CASE WHEN ' . $db->quoteName('alias') . ' = ' . $db->quote($alias) . ' THEN 1 ELSE 0 END'
			. ' WHERE ' . $where
		)->execute();

		return (int) $db->setQuery(
			'SELECT COUNT(*) FROM ' . $db->quoteName('#__kunena_aliases') . ' WHERE ' . $where
			. ' AND ' . $db->quoteName('alias') . ' = ' . $db->quote($alias) . ' AND ' . $db->quoteName('state') . ' = 1'
		)->loadResult() === 1;
	}

	/** A category's alias rows: [alias => state], current first. */
	protected function kuCategoryAliasRows(int $id): array
	{
		$db = $this->db;

		return array_map('intval', $db->setQuery(
			'SELECT ' . $db->quoteName('alias') . ', ' . $db->quoteName('state') . ' FROM ' . $db->quoteName('#__kunena_aliases')
			. ' WHERE ' . $db->quoteName('type') . " = 'catid' AND " . $db->quoteName('item') . ' = ' . $db->quote((string) $id)
			. ' ORDER BY ' . $db->quoteName('state') . ' DESC, ' . $db->quoteName('alias')
		)->loadAssocList('alias', 'state') ?: []);
	}

	// -----------------------------------------------------------------------
	// Presentation
	// -----------------------------------------------------------------------

	protected function kuHoldLabel(int $hold): string
	{
		return match ($hold) {
			0       => 'published',
			1       => 'unapproved',
			2       => 'deleted',
			3       => 'topic_deleted',
			4       => 'empty',
			default => 'unknown(' . $hold . ')',
		};
	}

	protected function kuDate(int $unix): ?string
	{
		return $unix > 0 ? gmdate('Y-m-d H:i:s', $unix) . ' UTC' : null;
	}

	protected function kuExcerpt(?string $text, int $max = 200): string
	{
		$plain = preg_replace('/\[[^\]]{1,80}\]/u', '', (string) $text) ?? '';
		$plain = trim(preg_replace('/\s+/u', ' ', $plain) ?? '');

		return mb_strlen($plain) > $max ? rtrim(mb_substr($plain, 0, $max - 1)) . '…' : $plain;
	}

	/** A #__kunena_topics row (array or object) for output. */
	protected function kuFormatTopicRow(array|object $row, array $discuss = []): array
	{
		$row = (array) $row;
		$id  = (int) $row['id'];
		$out = [
			'id'          => $id,
			'category_id' => (int) $row['category_id'],
			'subject'     => (string) $row['subject'],
			'state'       => $this->kuHoldLabel((int) $row['hold']),
			'hold'        => (int) $row['hold'],
			'sticky'      => (int) $row['ordering'] > 0,
			'locked'      => (int) $row['locked'] === 1,
			'posts'       => (int) $row['posts'],
			'hits'        => (int) $row['hits'],
			'attachments' => (int) $row['attachments'],
			'poll_id'     => (int) $row['poll_id'],
			'first_post'  => ['id' => (int) $row['first_post_id'], 'time' => $this->kuDate((int) $row['first_post_time']), 'user_id' => (int) $row['first_post_userid']],
			'last_post'   => ['id' => (int) $row['last_post_id'], 'time' => $this->kuDate((int) $row['last_post_time']), 'user_id' => (int) $row['last_post_userid']],
			'link'        => $this->kuTopicLink((int) $row['category_id'], $id),
		];

		if ((int) $row['moved_id'] > 0) {
			$out['moved_to'] = (int) $row['moved_id'];
			$out['note']     = 'This is a shadow of a topic that was moved or merged into topic ' . (int) $row['moved_id'] . '.';
		}

		if (isset($discuss[$id])) {
			$out['discuss_articles'] = $discuss[$id];
		}

		return $out;
	}

	/** A #__kunena_messages row joined with its text, for output. */
	protected function kuFormatMessageRow(array|object $row, bool $full = false): array
	{
		$row = (array) $row;
		$out = [
			'id'        => (int) $row['id'],
			'topic_id'  => (int) $row['thread'],
			'parent'    => (int) $row['parent'],
			'category_id' => (int) $row['catid'],
			'subject'   => (string) $row['subject'],
			'author'    => ['user_id' => (int) $row['userid'], 'name' => (string) $row['name'], 'guest' => (int) $row['userid'] === 0],
			'time'      => $this->kuDate((int) $row['time']),
			'state'     => $this->kuHoldLabel((int) $row['hold']),
			'hold'      => (int) $row['hold'],
		];

		if (!empty($row['modified_by'])) {
			$out['modified'] = ['by' => (int) $row['modified_by'], 'time' => $this->kuDate((int) $row['modified_time']), 'reason' => (string) $row['modified_reason']];
		}

		if ($full) {
			$out['message'] = (string) ($row['message'] ?? '');
			$out['ip']      = (string) $row['ip'];
			$out['email']   = (string) $row['email'];
		} else {
			$out['excerpt'] = $this->kuExcerpt($row['message'] ?? '');
		}

		return $out;
	}

	/** A KunenaCategory for output. */
	protected function kuFormatCategory(\Kunena\Forum\Libraries\Forum\Category\KunenaCategory $c, bool $full = false): array
	{
		$params = $c->params instanceof Registry ? $c->params : new Registry($c->params);
		$out    = [
			'id'           => (int) $c->id,
			'parent_id'    => (int) $c->parentid,
			'name'         => (string) $c->name,
			'alias'        => (string) $c->alias,
			'section'      => (int) $c->parentid === 0,
			'published'    => (int) $c->published,
			'locked'       => (int) $c->locked === 1,
			'review'       => (int) $c->review === 1,
			'ordering'     => (int) $c->ordering,
			'access'       => ['type' => (string) $c->accesstype, 'access' => (int) $c->access, 'pub_access' => (int) $c->pubAccess, 'admin_access' => (int) $c->adminAccess],
			'access_post'  => array_map('intval', (array) $params->get('access_post', [2, 6, 8])),
			'access_reply' => array_map('intval', (array) $params->get('access_reply', [2, 6, 8])),
			'num_topics'   => (int) $c->numTopics,
			'num_posts'    => (int) $c->numPosts,
			'last'         => ['topic_id' => (int) $c->last_topic_id, 'post_id' => (int) $c->last_post_id, 'time' => $this->kuDate((int) $c->last_post_time)],
			'link'         => 'index.php?option=com_kunena&view=category&catid=' . (int) $c->id,
		];

		if ($full) {
			$out += [
				'description'     => (string) $c->description,
				'headerdesc'      => (string) $c->headerdesc,
				'topictemplate'   => (string) $c->topictemplate,
				'icon'            => (string) $c->icon,
				'iconset'         => (string) $c->iconset,
				'class_sfx'       => (string) $c->class_sfx,
				'topic_ordering'  => (string) $c->topicOrdering,
				'allow_anonymous' => (int) $c->allowAnonymous === 1,
				'post_anonymous'  => (int) $c->postAnonymous === 1,
				'allow_polls'     => (int) $c->allowPolls === 1,
				'allow_ratings'   => (int) $c->allowRatings === 1,
				'pub_recurse'     => (int) $c->pubRecurse,
				'admin_recurse'   => (int) $c->adminRecurse,
				'channels'        => (string) $c->channels,
				'params'          => $params->toArray(),
				'checked_out'     => (int) $c->checked_out,
			];
		}

		return $out;
	}
}
