<?php
/**
 * @package     MCP for AcyMailing
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacymailingfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;

/**
 * Shared helpers for every AcyMailing tool in the free (Starter) add-on.
 *
 * WHAT SHAPE THIS COMPONENT IS
 * ----------------------------
 * AcyMailing 10/11 (com_acym, Acyba) is not Joomla MVC. It ships its own
 * CMS-agnostic framework: a procedural glue layer (acym_* functions) loaded by
 * administrator/components/com_acym/Core/init.php, plus namespaced
 * AcyMailing\Classes\* "classes" (one per table) and AcyMailing\Helpers\*.
 * Booting it is one include; there is no service provider and no MVCFactory.
 *
 * THE EDITION GATE IS ONE CONFIG ROW, AND WE READ IT THE VENDOR'S WAY
 * -------------------------------------------------------------------
 * Starter, Essential and Enterprise are three different downloads, but the code
 * is ~99% identical. The only build-time difference that matters is
 * UpdateHelper::$level, which the installer writes into
 * #__acym_configuration.level ('Starter' | 'Essential' | 'Enterprise'). Every
 * feature gate in the product is acym_level(ACYM_ESSENTIAL|ACYM_ENTERPRISE)
 * (Helpers/global/version.php), which reads that row and additionally
 * downgrades an EXPIRED TRIAL to Starter. acyLevel() calls acym_level()
 * itself, so this add-on agrees with the admin UI by construction.
 * set_acym_config refuses to write `level` (or anything licence-shaped):
 * the gate is weak, and that is not permission to walk through it.
 *
 * THE /api/ URL GUARD
 * -------------------
 * init.php defines ACYM_LIVE, ACYM_MEDIA_URL and friends as CONSTANTS from
 * Uri::root() the first time it is included, so whatever root is current at
 * boot is baked into every unsubscribe link, tracking pixel and image URL for
 * the rest of the request, and a constant cannot be fixed afterwards. The
 * EasyBlog add-on observed Uri::root() resolving to https://host/api/ under
 * the ApiApplication; on the Joomla 6.2 test site (2026-10-19) it was already
 * the site root. ensureAcyLoaded() therefore boots inside withSiteRoot(),
 * which strips a trailing /api with Joomla's own public setter
 * Uri::root(false, $path) and restores it afterwards — a no-op where the root
 * is already right. get_acym_component_info reports the resolved ACYM_LIVE.
 *
 * THINGS THE TOOLS ABSORB (all read out of the 10.11.1 / 11.1.0 packages)
 * -----------------------------------------------------------------------
 *  - Mail name/subject/body/preheader are stored DOUBLE-ENCODED:
 *    MailClass::encode() runs mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1')
 *    on save and decode() reverses it on read. A raw SQL read of a subject
 *    containing "café" returns "cafÃ©". Every read here decodes those columns
 *    (acyDecodeMail), and every write goes through MailClass so it encodes.
 *  - UserClass::save() ends with sendConfirmation(), and under the API app
 *    acym_isAdmin() is false, so the "admin saves never send" exemption does
 *    not apply: creating an unconfirmed subscriber through the class mails a
 *    double-opt-in email. subscribe() mails the list's welcome email,
 *    unsubscribe() mails the goodbye email AND the admin unsubscribe
 *    notification. acyUserClass() switches all of that off by default; each
 *    write tool exposes an explicit opt-in.
 *  - #__acym_list.subscribers / unsubscribed_users are a CACHE refreshed only
 *    by an admin AJAX call (Controllers/Lists/Ajax.php). They are routinely
 *    wrong. Every count here is computed live from #__acym_user_has_list.
 *  - A campaign's recipients are deduplicated by the queue's PRIMARY KEY
 *    (mail_id, user_id) via INSERT IGNORE in CampaignClass::send(): someone on
 *    three of the selected lists is queued once. That is why AcyMailing is the
 *    standing workaround for Events Booking's per-event Mass Mail.
 *  - Recipient predicate (CampaignClass::send): user.active = 1 AND
 *    user_has_list.status = 1, plus user.confirmed = 1 when
 *    require_confirmation = 1. Counting anything else disagrees with the queue.
 */
trait AcymailingBootTrait
{
	/** Every #__acym_* table in 10.11.1 + 11.1.0 (mail_stat_detail is 11.x only). */
	protected static array $acymTables = [
		'action', 'automation', 'campaign', 'condition', 'configuration', 'custom_zone',
		'field', 'followup', 'followup_has_mail', 'form', 'history', 'list', 'mail',
		'mail_archive', 'mail_has_list', 'mail_override', 'mail_stat', 'mail_stat_detail',
		'mailbox_action', 'plugin', 'queue', 'rule', 'scenario', 'scenario_history_line',
		'scenario_process', 'scenario_queue', 'scenario_step', 'segment', 'step', 'tag',
		'url', 'url_click', 'user', 'user_has_field', 'user_has_list', 'user_stat',
	];

	/** Mail columns MailClass stores through utf8Encode (MailClass::FIELDS_ENCODING). */
	protected static array $acymEncodedMailFields = ['name', 'subject', 'body', 'autosave', 'preheader'];

	/**
	 * Config keys that are never written by set_acym_config. Licence/edition
	 * state first: writing `level` would hand out Essential/Enterprise for free.
	 */
	protected static array $acymConfigWriteBlocked = [
		'level', 'version', 'previous_version', 'Starter', 'Essential', 'Enterprise',
		'isTrial', 'expirationdate', 'lastlicensecheck', 'latestversion', 'license_key',
		'installcomplete', 'install_date', 'migration', 'walk_through',
		// Saving these makes ConfigurationClass::saveConfig() call acymailing.com
		// (ConfigurationController::modifyCron) — an outward side effect.
		'active_cron', 'cron_security', 'cron_key',
		// Runtime bookkeeping written by the cron, not settings.
		'cron_last', 'cron_next', 'cron_fromip', 'cron_report',
		// What runs on, and is written to, the server: the sendmail command, the
		// cron report's path, the upload folder and file types, PHP layout overrides.
		'sendmail_path', 'cron_savepath', 'uploadfolder', 'allowed_files', 'php_overrides',
		// JSON holding each sending method's credentials.
		'sending_method_list', 'sending_method_list_by_list',
	];

	/**
	 * Super Users only: who may use AcyMailing, and where it sends mail with the
	 * stored password (a changed SMTP host would be handed that password).
	 */
	protected static array $acymConfigSuperUserOnly = [
		'smtp_host', 'smtp_port', 'smtp_secured', 'smtp_username', 'amazon_host', 'amazon_username',
		'bounce_server', 'bounce_port', 'bounce_username', 'bounce_connection', 'bounce_secured', 'bounce_certif',
		// AcyMailing's own list (Controllers/Configuration/Listing.php::removeAdminOnlySettings,
		// 11.2.0): its Configuration save drops these for anyone without core.admin.
		'wp_access', 'rest_api', 'autologin_urls', 'autologin_groups', 'autologin_token_duration',
		'allowed_hosts', 'different_admin_url_toggle', 'different_admin_url_value', 'mailer_method',
	];

	/** Prefixes AcyMailing keeps for core.admin (same list, same source). */
	protected static array $acymConfigSuperUserOnlyPrefixes = [
		'acl_', 'acymailer_', 'amazon_', 'brevo_', 'elasticemail_', 'google_', 'mailgun_', 'outlook_',
		'postmark_', 'sendgrid_', 'sendinblue_', 'sendmail_', 'smtp_',
	];

	/**
	 * Stored password => the connection settings that clear it when changed,
	 * as AcyMailing's handleConnectionPasswords() does, so a password is never
	 * sent to a new server or over a weaker connection.
	 */
	protected static array $acymConnectionPasswords = [
		'bounce_password' => ['bounce_server', 'bounce_port', 'bounce_connection', 'bounce_secured', 'bounce_certif'],
		'smtp_password'   => ['smtp_host', 'smtp_port', 'smtp_secured'],
	];

	/**
	 * The OAuth tokens stored beside each password. AcyMailing doesn't clear
	 * them on a connection change, but an access token handed to a new server
	 * is as good as the password, so they are cleared with it.
	 */
	protected static array $acymConnectionTokens = [
		'bounce_password' => ['bounce_access_token', 'bounce_access_token_expiration', 'bounce_refresh_token', 'bounce_refresh_token_expiration', 'bounce_token'],
		'smtp_password'   => ['smtp_token', 'smtp_refresh_token'],
	];

	/** Only a Super User may write this key (AcyMailing's admin-only list, plus who may use it). */
	protected function acyIsSuperUserOnlyKey(string $name): bool
	{
		$lower = strtolower(trim($name));

		if (\in_array($lower, self::$acymConfigSuperUserOnly, true)) {
			return true;
		}

		foreach (self::$acymConfigSuperUserOnlyPrefixes as $prefix) {
			if (str_starts_with($lower, $prefix)) {
				return true;
			}
		}

		return false;
	}

	/** The ACL page behind each table; anything not named needs Configuration. */
	protected static array $acymTableAreas = [
		'user' => ['users'], 'user_has_field' => ['users'], 'user_has_list' => ['users'], 'history' => ['users'],
		'list' => ['lists'], 'tag' => ['lists', 'campaigns'],
		'campaign' => ['campaigns'], 'mail_has_list' => ['campaigns'], 'mail_archive' => ['campaigns'],
		'followup' => ['campaigns'], 'followup_has_mail' => ['campaigns'],
		'mail' => ['campaigns', 'mails'], 'custom_zone' => ['campaigns', 'mails'], 'mail_override' => ['override'],
		'mail_stat' => ['stats'], 'mail_stat_detail' => ['stats'], 'url' => ['stats'], 'url_click' => ['stats'], 'user_stat' => ['stats'],
		'queue' => ['queue'], 'segment' => ['segments'], 'field' => ['fields'], 'form' => ['forms'],
		'automation' => ['automation'], 'step' => ['automation'], 'action' => ['automation'], 'condition' => ['automation'],
		'scenario' => ['scenarios'], 'scenario_history_line' => ['scenarios'], 'scenario_process' => ['scenarios'],
		'scenario_queue' => ['scenarios'], 'scenario_step' => ['scenarios'],
		'mailbox_action' => ['bounces'], 'rule' => ['bounces'], 'plugin' => ['plugins'],
	];

	private static array $acyState = [];

	/** Subscribers one call may name (subscribe, unsubscribe, delete). */
	private static int $acyMaxSubscribersPerCall = 500;

	/**
	 * Refusal when the bulk subscribe / unsubscribe tools are asked to mail
	 * (welcome or goodbye emails) or to fire triggers, which on Enterprise set
	 * off automations, follow-ups and scenarios. Any number counts: a per-call
	 * threshold could simply be split over many calls.
	 */
	protected function acyListMailRefusal(User $actor, int $people, string $what): ?string
	{
		return $people > 0 ? $this->acyMassMailRefusal($actor, $what . ' for ' . $people . ' subscriber(s)') : null;
	}

	/** All tools in this add-on share one category so they never collide with core or siblings. */
	public function getCategory(): string
	{
		return 'acymailing';
	}

	// ------------------------------------------------------------------ boot

	protected function acyAdminBase(): ?string
	{
		$path = JPATH_ADMINISTRATOR . '/components/com_acym';

		return is_file($path . '/Core/init.php') ? $path : null;
	}

	protected function notInstalledError(): ToolResult
	{
		return ToolResult::error('AcyMailing (com_acym) is not installed on this site, or its install is incomplete (administrator/components/com_acym/Core/init.php is missing).');
	}

	/**
	 * Include AcyMailing's bootstrap exactly once, with Uri::root() pointing at
	 * the site rather than /api/ so the URL constants it defines are correct.
	 */
	protected function ensureAcyLoaded(): bool
	{
		if (\function_exists('acym_level') && \defined('ACYM_LIVE')) {
			return true;
		}

		if (array_key_exists('loaded', self::$acyState)) {
			return self::$acyState['loaded'];
		}

		$base = $this->acyAdminBase();
		if ($base === null) {
			return self::$acyState['loaded'] = false;
		}

		try {
			$this->withSiteRoot(static function () use ($base): void {
				include_once $base . '/Core/init.php';
			});
		} catch (\Throwable $e) {
			self::$acyState['boot_error'] = $e->getMessage();

			return self::$acyState['loaded'] = false;
		}

		return self::$acyState['loaded'] = \function_exists('acym_level');
	}

	/**
	 * Run $fn with Uri::root() resolving to the SITE root instead of /api/.
	 * Uses Joomla's public setter (Uri::root($pathonly, $path)) and restores
	 * the original path afterwards so core tools later in the request are
	 * unaffected.
	 */
	protected function withSiteRoot(callable $fn)
	{
		$original = (string) Uri::root(true);
		$fixed    = preg_replace('#/api$#', '', rtrim($original, '/'));

		if ($fixed === $original) {
			return $fn();
		}

		Uri::root(false, $fixed);

		try {
			return $fn();
		} finally {
			Uri::root(false, $original);
		}
	}

	/** The site root URL as a browser sees it (never the /api/ variant). */
	protected function acySiteRoot(): string
	{
		return $this->withSiteRoot(static fn (): string => Uri::root());
	}

	/**
	 * Collect and clear whatever AcyMailing pushed onto the application message
	 * queue (it reports most errors through acym_enqueueMessage()).
	 *
	 * @return array<int, string>
	 */
	protected function acyDrainMessages(): array
	{
		$out = [];

		try {
			$app = Factory::getApplication();
			if (method_exists($app, 'getMessageQueue')) {
				foreach ((array) $app->getMessageQueue(true) as $m) {
					$msg = trim(strip_tags((string) ($m['message'] ?? '')));
					// Server paths and the real table prefix never leave the site.
					if ($msg !== '' && class_exists('Cybersalt\\Component\\Csmcpforj\\Administrator\\MCP\\ErrorText')) {
						$msg = \Cybersalt\Component\Csmcpforj\Administrator\MCP\ErrorText::clean($msg);
					}
					if ($msg !== '') {
						$out[] = '[' . ($m['type'] ?? 'message') . '] ' . $msg;
					}
				}
			}
		} catch (\Throwable) {
			// Diagnostic only.
		}

		return $out;
	}

	// --------------------------------------------------------------- edition

	/**
	 * starter | essential | enterprise | unknown — decided by acym_level(), the
	 * vendor's own gate (which also demotes an expired trial to Starter).
	 */
	protected function acyLevel(): string
	{
		if (!$this->ensureAcyLoaded()) {
			return 'unknown';
		}

		try {
			if (acym_level(ACYM_ENTERPRISE)) {
				return 'enterprise';
			}
			if (acym_level(ACYM_ESSENTIAL)) {
				return 'essential';
			}
		} catch (\Throwable) {
			return 'unknown';
		}

		return 'starter';
	}

	/** Numeric rank for comparisons: starter 0, essential 1, enterprise 2. */
	protected function acyLevelRank(string $level): int
	{
		return ['starter' => 0, 'essential' => 1, 'enterprise' => 2][$level] ?? -1;
	}

	// ------------------------------------------------------------- permissions

	/** Joomla's Super Users group, which AcyMailing always lets in (ACYM_ADMIN_GROUP). */
	private static int $acyAdminGroup = 8;

	/** AcyMailing's ACL pages (acym_getPagesForAcl) => the name its Configuration screen shows. */
	private static array $acyAreaLabels = [
		'automation'    => 'Automation',
		'bounces'       => 'Mailbox actions',
		'campaigns'     => 'Emails',
		'configuration' => 'Configuration',
		'fields'        => 'Custom fields',
		'forms'         => 'Subscription forms',
		'lists'         => 'Lists',
		'mails'         => 'Templates',
		'override'      => 'Emails override',
		'plugins'       => 'Add-ons',
		'queue'         => 'Queue',
		'scenarios'     => 'Scenario',
		'segments'      => 'Segments',
		'stats'         => 'Statistics',
		'users'         => 'Subscribers',
	];

	/**
	 * Refuse unless the account could do this in AcyMailing's own back end: the
	 * AI must never do more than the Joomla account it acts for.
	 *
	 * Two gates, the same two the back end has. core.manage on com_acym
	 * (back/acym.php) to reach AcyMailing at all, then the ACL page behind each
	 * controller (AcymController::call -> acym_isAllowed): the acl_<page> config
	 * row is "all" or a comma list of Joomla groups, and Super Users always pass.
	 * Any one of $areas is enough; none means core.manage alone.
	 *
	 * acym_isAllowed() is not called directly because it reads the session's
	 * user and memoised config. This checks $actor against the live row.
	 */
	protected function acyRequire(User $actor, string ...$areas): void
	{
		// Each tool reports a missing AcyMailing with its own clearer error.
		if ($this->acyAdminBase() === null) {
			return;
		}

		// Exactly AcyMailing's two gates: core.manage (acym_hasBackofficeAccess),
		// then the page's acl_ row with only the Super Users group (8) exempt,
		// as acym_isAllowed() does.
		if (!$actor->authorise('core.manage', 'com_acym')) {
			throw new \RuntimeException('Refused: the Joomla account this AI app acts for does not have AcyMailing\'s "Access Administration Interface" permission (core.manage). MCP for J never lets the AI do more than that account could do in AcyMailing itself. A Super User can grant it in AcyMailing\'s Options, on the Permissions tab.');
		}

		if ($areas === []) {
			return;
		}

		$config = $this->acyConfigAll();
		// Direct and inherited groups, as acym_isAllowed() reads them.
		$groups = Access::getGroupsByUser((int) $actor->id);

		foreach ($areas as $area) {
			$allowed = (string) ($config['acl_' . $area] ?? '');

			if ($allowed === 'all') {
				return;
			}

			$allowed   = array_map('intval', explode(',', $allowed));
			$allowed[] = self::$acyAdminGroup;

			if (array_intersect($groups, $allowed) !== []) {
				return;
			}
		}

		$labels = array_map(static fn (string $a): string => self::$acyAreaLabels[$a] ?? $a, $areas);

		throw new \RuntimeException('Refused: the Joomla account this AI app acts for has no access to AcyMailing\'s ' . implode(' or ', $labels) . ' page. MCP for J never lets the AI do more than that account could do in AcyMailing itself. A Super User can allow its group in AcyMailing, under Configuration, Security, Access control.');
	}

	// ---------------------------------------------------------------- tables

	protected function acyTable(string $short): string
	{
		return $this->db->getPrefix() . 'acym_' . $short;
	}

	/**
	 * @param string|array<int,string> $name
	 * @return string|array<int,string>
	 */
	protected function acyQn(string|array $name, ?string $as = null): string|array
	{
		return $this->db->quoteName($name, $as);
	}

	protected function acyTableExists(string $short): bool
	{
		$key = 'tbl_' . $short;
		if (!array_key_exists($key, self::$acyState)) {
			try {
				self::$acyState[$key] = \in_array($this->acyTable($short), $this->db->getTableList(), true);
			} catch (\Throwable) {
				self::$acyState[$key] = false;
			}
		}

		return self::$acyState[$key];
	}

	// ---------------------------------------------------------------- config

	/** Live config map, read with SQL (acym_config() memoises in a static). */
	protected function acyConfigAll(): array
	{
		$rows = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->acyQn(['name', 'value']))
				->from($this->acyQn($this->acyTable('configuration')))
		)->loadAssocList() ?: [];

		$out = [];
		foreach ($rows as $r) {
			$out[(string) $r['name']] = (string) $r['value'];
		}

		return $out;
	}

	protected function acyConfig(string $key, string $default = ''): string
	{
		$all = $this->acyConfigAll();

		return array_key_exists($key, $all) ? $all[$key] : $default;
	}

	/** Does this config key (or column name) hold a credential? */
	protected function acyIsSecretName(string $name): bool
	{
		return (bool) preg_match('/(password|passwd|passphrase|secret|token|apikey|api_key|_key$|^key$|license|oauth|credential|dkim_private|sending_method_list)/i', $name);
	}

	/**
	 * Is this key off limits to set_acym_config? Compared in lower case because
	 * #__acym_configuration.name uses a case-insensitive collation: REPLACE INTO
	 * with "LEVEL" hits the `level` row.
	 */
	protected function acyIsWriteBlocked(string $name): bool
	{
		return \in_array(strtolower($name), array_map('strtolower', self::$acymConfigWriteBlocked), true);
	}

	/** Should require_confirmation gate the recipient set? */
	protected function acyRequiresConfirmation(): bool
	{
		return $this->acyConfig('require_confirmation', '1') === '1';
	}

	// ------------------------------------------------------------- subscribers

	/**
	 * A UserClass with every mail-sending side effect OFF unless asked for.
	 *
	 * @param array{send_confirmation?: bool, send_welcome?: bool, send_unsubscribe?: bool, fire_triggers?: bool, notify_admins?: bool} $opts
	 */
	protected function acyUserClass(array $opts = []): object
	{
		// UserClass::delete() first runs onlyManageableUsers(), which under a
		// non-admin client narrows the ids to subscribers of the current Joomla
		// user's front-end management lists. The admin client skips it; so do we.
		$c = new class () extends \AcyMailing\Classes\UserClass {
			public function onlyManageableUsers(array &$elements): void
			{
			}
		};
		$c->checkVisitor         = false;
		$c->sendConf              = (bool) ($opts['send_confirmation'] ?? false);
		$c->sendWelcomeEmail      = (bool) ($opts['send_welcome'] ?? false);
		$c->sendUnsubscribeEmail  = (bool) ($opts['send_unsubscribe'] ?? false);
		$c->triggers              = (bool) ($opts['fire_triggers'] ?? false);
		$c->blockNotifications    = !($opts['notify_admins'] ?? false);

		return $c;
	}

	/**
	 * AcyMailing's default subscriber language, never the MCP token owner's.
	 * acym_getDefaultUserLanguage() is 11.x only; 10.x falls back to the
	 * newsletter default, then to the site's default language.
	 */
	protected function acyDefaultLanguage(): string
	{
		try {
			if (\function_exists('acym_getDefaultUserLanguage')) {
				return (string) acym_getDefaultUserLanguage();
			}
			if (\function_exists('acym_getDefaultNewsletterLanguage')) {
				return (string) acym_getDefaultNewsletterLanguage();
			}
		} catch (\Throwable) {
		}

		return (string) \Joomla\CMS\Component\ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
	}

	/**
	 * CampaignClass with the admin-client behaviour: delete() otherwise runs
	 * onlyManageableCampaigns(), which off the admin client keeps only
	 * campaigns whose mail.creator_id is the CURRENT Joomla user — so under MCP
	 * a campaign written by anyone but the token owner silently "deletes" 0 rows.
	 */
	protected function acyCampaignClass(): object
	{
		return new class () extends \AcyMailing\Classes\CampaignClass {
			public function onlyManageableCampaigns(array &$elements): void
			{
			}
		};
	}

	/** Find a subscriber row by id or email (email match is case-insensitive like the unique index). */
	protected function acyFindSubscriber(?int $id, ?string $email): ?array
	{
		$q = $this->db->getQuery(true)->select('*')->from($this->acyQn($this->acyTable('user')));

		if ($id !== null && $id > 0) {
			$q->where($this->acyQn('id') . ' = ' . (int) $id);
		} elseif ($email !== null && trim($email) !== '') {
			$q->where('LOWER(' . $this->acyQn('email') . ') = ' . $this->db->quote(strtolower(trim($email))));
		} else {
			return null;
		}

		$row = $this->db->setQuery($q, 0, 1)->loadAssoc();

		return $row ?: null;
	}

	/** Remove the per-subscriber secret before returning a row. */
	protected function acyPublicSubscriber(array $row): array
	{
		if (array_key_exists('key', $row)) {
			$row['has_key'] = !empty($row['key']);
			unset($row['key']);
		}

		foreach (['id', 'active', 'cms_id', 'confirmed', 'tracking'] as $k) {
			if (isset($row[$k])) {
				$row[$k] = (int) $row[$k];
			}
		}

		return $row;
	}

	/**
	 * Resolve subscriber identifiers (ids and/or emails) to ids.
	 *
	 * @return array{ids: array<int,int>, missing: array<int,string>}
	 */
	protected function acyResolveSubscribers(array $arguments): array
	{
		$ids     = [];
		$missing = [];

		foreach ((array) ($arguments['subscriber_ids'] ?? []) as $v) {
			if ((int) $v > 0) {
				$ids[] = (int) $v;
			}
		}
		if (isset($arguments['subscriber_id']) && (int) $arguments['subscriber_id'] > 0) {
			$ids[] = (int) $arguments['subscriber_id'];
		}

		$emails = (array) ($arguments['emails'] ?? []);
		if (isset($arguments['email'])) {
			$emails[] = $arguments['email'];
		}

		// One call never reaches more than this many people (each email is one
		// lookup, and deletes and unsubscribes cannot be undone).
		if (\count($ids) + \count($emails) > self::$acyMaxSubscribersPerCall) {
			throw new \RuntimeException('At most ' . self::$acyMaxSubscribersPerCall . ' subscribers per call (got ' . (\count($ids) + \count($emails)) . '). Nothing was changed. Split the request into smaller batches.');
		}

		foreach ($emails as $e) {
			$row = $this->acyFindSubscriber(null, (string) $e);
			if ($row) {
				$ids[] = (int) $row['id'];
			} else {
				$missing[] = (string) $e;
			}
		}

		if ($ids !== []) {
			$found = $this->db->setQuery(
				$this->db->getQuery(true)->select($this->acyQn('id'))
					->from($this->acyQn($this->acyTable('user')))
					->whereIn($this->acyQn('id'), array_values(array_unique($ids)))
			)->loadColumn() ?: [];
			$found = array_map('intval', $found);

			foreach (array_diff(array_unique($ids), $found) as $gone) {
				$missing[] = 'id ' . $gone;
			}
			$ids = $found;
		}

		return ['ids' => array_values(array_unique($ids)), 'missing' => $missing];
	}

	/**
	 * Validate list ids against #__acym_list.
	 *
	 * @return array{ids: array<int,int>, missing: array<int,int>}
	 */
	protected function acyResolveLists(array $listIds): array
	{
		$listIds = array_values(array_unique(array_filter(array_map('intval', $listIds), static fn (int $v): bool => $v > 0)));
		if ($listIds === []) {
			return ['ids' => [], 'missing' => []];
		}

		$found = array_map('intval', $this->db->setQuery(
			$this->db->getQuery(true)->select($this->acyQn('id'))
				->from($this->acyQn($this->acyTable('list')))
				->whereIn($this->acyQn('id'), $listIds)
		)->loadColumn() ?: []);

		return ['ids' => $found, 'missing' => array_values(array_diff($listIds, $found))];
	}

	/** Subscription rows (list id => status/dates/list name) for one subscriber. */
	protected function acySubscriptions(int $userId): array
	{
		$rows = $this->db->setQuery(
			$this->db->getQuery(true)
				->select(['ul.list_id', 'ul.status', 'ul.subscription_date', 'ul.unsubscribe_date', 'l.name', 'l.type'])
				->from($this->acyQn($this->acyTable('user_has_list'), 'ul'))
				->join('LEFT', $this->acyQn($this->acyTable('list'), 'l') . ' ON l.id = ul.list_id')
				->where('ul.user_id = ' . (int) $userId)
				->order('ul.list_id ASC')
		)->loadAssocList() ?: [];

		return array_map(static function (array $r): array {
			return [
				'list_id'           => (int) $r['list_id'],
				'list_name'         => $r['name'],
				'list_type'         => $r['type'],
				'status'            => ((int) $r['status']) === 1 ? 'subscribed' : 'unsubscribed',
				'subscription_date' => $r['subscription_date'],
				'unsubscribe_date'  => $r['unsubscribe_date'],
			];
		}, $rows);
	}

	// ------------------------------------------------------------------ mail

	/** Reverse MailClass::utf8Encode on a raw #__acym_mail row. */
	protected function acyDecodeMail(array $row): array
	{
		foreach (self::$acymEncodedMailFields as $f) {
			if (isset($row[$f]) && \is_string($row[$f]) && $row[$f] !== '') {
				$row[$f] = mb_convert_encoding($row[$f], 'ISO-8859-1', 'UTF-8');
			}
		}

		return $row;
	}

	/** Raw mail row (decoded), or null. */
	protected function acyMailRow(int $mailId): ?array
	{
		$row = $this->db->setQuery(
			$this->db->getQuery(true)->select('*')
				->from($this->acyQn($this->acyTable('mail')))
				->where('id = ' . (int) $mailId)
		)->loadAssoc();

		return $row ? $this->acyDecodeMail($row) : null;
	}

	/** Raw campaign row joined to nothing, or null. */
	protected function acyCampaignRow(int $campaignId): ?array
	{
		$row = $this->db->setQuery(
			$this->db->getQuery(true)->select('*')
				->from($this->acyQn($this->acyTable('campaign')))
				->where('id = ' . (int) $campaignId)
		)->loadAssoc();

		return $row ?: null;
	}

	/**
	 * A mail plus its translations. With multilingual on, CampaignClass::send()
	 * queues each subscriber under the translation's mail id (parent_id = the
	 * campaign's mail), so queue counts and deletes must cover all of them.
	 *
	 * @return array<int,int>
	 */
	protected function acyMailFamily(int $mailId): array
	{
		$ids = array_map('intval', $this->db->setQuery(
			'SELECT id FROM ' . $this->acyQn($this->acyTable('mail')) . ' WHERE parent_id = ' . (int) $mailId
		)->loadColumn() ?: []);

		return array_values(array_unique(array_merge([(int) $mailId], $ids)));
	}

	/** Queue rows waiting for a mail or any of its translations. */
	protected function acyQueuedCount(int $mailId): int
	{
		return (int) $this->db->setQuery(
			'SELECT COUNT(*) FROM ' . $this->acyQn($this->acyTable('queue')) . ' WHERE mail_id IN (' . implode(',', $this->acyMailFamily($mailId)) . ')'
		)->loadResult();
	}

	/** List ids attached to a mail. */
	protected function acyMailListIds(int $mailId): array
	{
		return array_map('intval', $this->db->setQuery(
			$this->db->getQuery(true)->select('list_id')
				->from($this->acyQn($this->acyTable('mail_has_list')))
				->where('mail_id = ' . (int) $mailId)
		)->loadColumn() ?: []);
	}

	/**
	 * Count the people a campaign to these lists would actually be queued for,
	 * using CampaignClass::send()'s predicate, plus the naive per-list sum.
	 *
	 * @param array<int,int> $listIds
	 * @return array{distinct_recipients: int, per_list: array<int, array{list_id:int, eligible:int}>, naive_sum: int, duplicates_avoided: int, requires_confirmation: bool}
	 */
	protected function acyRecipientCount(array $listIds): array
	{
		$requireConf = $this->acyRequiresConfirmation();
		$perList     = [];
		$naive       = 0;
		$distinct    = 0;

		if ($listIds !== []) {
			$base = $this->db->getQuery(true)
				->from($this->acyQn($this->acyTable('user_has_list'), 'ul'))
				->join('INNER', $this->acyQn($this->acyTable('user'), 'u') . ' ON u.id = ul.user_id')
				->where('u.active = 1')
				->where('ul.status = 1')
				->whereIn('ul.list_id', $listIds);
			if ($requireConf) {
				$base->where('u.confirmed = 1');
			}

			$q = clone $base;
			$q->select(['ul.list_id', 'COUNT(*) AS n'])->group('ul.list_id');
			foreach ($this->db->setQuery($q)->loadAssocList() ?: [] as $r) {
				$perList[] = ['list_id' => (int) $r['list_id'], 'eligible' => (int) $r['n']];
				$naive    += (int) $r['n'];
			}

			$q2 = clone $base;
			$q2->select('COUNT(DISTINCT ul.user_id)');
			$distinct = (int) $this->db->setQuery($q2)->loadResult();
		}

		return [
			'distinct_recipients'   => $distinct,
			'per_list'              => $perList,
			'naive_sum'             => $naive,
			'duplicates_avoided'    => $naive - $distinct,
			'requires_confirmation' => $requireConf,
		];
	}

	/**
	 * Who a mail says it is from, where replies and bounces go, and who gets a
	 * blind copy of every personalised send (each with that person's unsubscribe
	 * and profile links). Every dry run shows this, so a BCC can't hide from the
	 * person approving the send.
	 */
	protected function acyEnvelope(array $mail): array
	{
		return [
			'from_name'      => (string) ($mail['from_name'] ?? ''),
			'from_email'     => (string) ($mail['from_email'] ?? ''),
			'reply_to_name'  => (string) ($mail['reply_to_name'] ?? ''),
			'reply_to_email' => (string) ($mail['reply_to_email'] ?? ''),
			'bounce_email'   => (string) ($mail['bounce_email'] ?? ''),
			'bcc'            => (string) ($mail['bcc'] ?? ''),
			'custom_headers' => trim((string) ($mail['headers'] ?? '')) !== '',
			'note'           => 'Empty fields use AcyMailing\'s Configuration defaults. A bcc address receives a copy of every personalised email, including each recipient\'s unsubscribe and profile links.',
		];
	}

	/**
	 * Everything a send-now campaign needs before queueing, shared by
	 * queue_acym_campaign and preview_acym_campaign_send.
	 *
	 * @return array{error?: string, campaign?: array, mail?: array, list_ids?: array<int,int>, reach?: array, summary?: array}
	 */
	protected function acyQueuePlan(int $cid, bool $allowScheduled = false): array
	{
		$campaign = $this->acyCampaignRow($cid);
		if (!$campaign) {
			return ['error' => 'No AcyMailing campaign with id ' . $cid . '.'];
		}
		$mailId = (int) $campaign['mail_id'];
		$mail   = $this->acyMailRow($mailId);
		$queued = $this->acyQueuedCount($mailId);

		if ($campaign['sending_type'] !== 'now' && !($allowScheduled && $campaign['sending_type'] === 'scheduled')) {
			return ['error' => 'Campaign ' . $cid . ' has sending_type "' . $campaign['sending_type'] . '". Only classic send-now campaigns are queued here; scheduled and automatic campaigns are Essential/Enterprise features.'];
		}
		if ((int) $campaign['draft'] !== 1 || (int) $campaign['sent'] === 1 || $queued > 0) {
			return ['error' => 'Campaign ' . $cid . ' is not an unsent draft (draft=' . $campaign['draft'] . ', sent=' . $campaign['sent'] . ', queued=' . $queued . ').'];
		}
		if (!$mail || trim(strip_tags((string) $mail['body'])) === '' && !str_contains((string) $mail['body'], '<img')) {
			return ['error' => 'The campaign mail has no body.'];
		}

		// Segments and A/B splits (Enterprise) narrow or divide the recipients
		// inside CampaignClass::send() through filter plugins this count cannot
		// reproduce, so the dry-run number would be wrong. Refuse rather than
		// approve a send whose size we cannot state.
		$params = json_decode((string) $campaign['sending_params'], true) ?: [];
		$odd    = array_keys(array_filter(['segment' => !empty($params['segment']), 'abtest' => !empty($params['abtest']), 'resendTarget' => !empty($params['resendTarget'])]));
		if ($odd !== []) {
			return ['error' => 'Campaign ' . $cid . ' uses ' . implode(' / ', $odd)
				. ' sending parameters. Their recipient set is computed by AcyMailing filter plugins this tool cannot predict, so it will not queue it. Send it from the AcyMailing admin.'];
		}

		$listIds = $this->acyMailListIds($mailId);
		if ($listIds === []) {
			return ['error' => 'Campaign ' . $cid . ' has no target lists (update_acym_campaign list_ids).'];
		}

		$reach   = $this->acyRecipientCount($listIds);
		$level   = $this->acyLevel();
		$cfg     = $this->acyConfigAll();
		$process = $level === 'starter'
			? 'Starter: nothing sends until an administrator opens AcyMailing > Queue and processes it (or clicks Send on the campaign summary, which processes in browser batches).'
			: 'Essential/Enterprise: queue_type=' . ($cfg['queue_type'] ?? '') . ', active_cron=' . ($cfg['active_cron'] ?? '0') . '. With the cron active the queue is delivered automatically in batches of ' . ($cfg['queue_nbmail_auto'] ?? '?') . '.';

		return [
			'campaign' => $campaign,
			'mail'     => $mail,
			'list_ids' => $listIds,
			'reach'    => $reach,
			'summary'  => [
				'campaign_id'          => $cid,
				'mail_id'              => $mailId,
				'subject'              => $mail['subject'],
				'lists'                => $listIds,
				'recipients'           => $reach,
				'envelope'             => $this->acyEnvelope($mail),
				'edition'              => $level,
				'what_processes_queue' => $process,
				'mailer'               => $this->acyMailerSummary(),
			],
		];
	}

	/**
	 * MCP for J 2.17.0+ has a restricted "Send mass mail" switch (Options →
	 * Restricted tools) plus a "Use restricted tools" permission. Tools that
	 * only send on one path (resume, activate, welcome mails) check it here for
	 * that path; tools that always send declare requiresPrivilege() instead.
	 * On older cores, which have no such switch, nothing changes.
	 *
	 * @return string|null The refusal, or null when allowed (the use is logged).
	 */
	protected function acyMassMailRefusal(User $actor, string $what): ?string
	{
		$rt = 'Cybersalt\\Component\\Csmcpforj\\Administrator\\MCP\\RestrictedTools';
		if (!class_exists($rt) || !\array_key_exists('mass_mail', $rt::PRIVILEGES)) {
			return null;
		}

		if (!$rt::switchedOn('mass_mail')) {
			return 'Refused: ' . $what . ' sends email to subscribers, and "Send mass mail" is switched off on this site. '
				. 'A Super User must switch it on in Components → MCP for J → Options → Restricted tools (and switch it off again afterwards). '
				. 'This cannot be enabled by the AI: tell the user.';
		}
		if (!$actor->authorise($rt::ACTION, 'com_csmcpforj')) {
			return 'Refused: ' . $what . ' sends email to subscribers, and your account lacks the "Use restricted tools" permission '
				. '(Components → MCP for J → Options → Permissions). This cannot be granted by the AI: tell the user.';
		}

		$log = 'Cybersalt\\Component\\Csmcpforj\\Administrator\\Log\\ActivityLog';
		if (class_exists($log)) {
			try {
				$log::warning('mcp', 'restricted', 'Restricted action (mass_mail) by ' . $actor->username . ': ' . $what . '.', ['user_id' => (int) $actor->id]);
			} catch (\Throwable) {
			}
		}

		return null;
	}

	/** What will happen to mail handed to AcyMailing's mailer on this site. */
	protected function acyMailerSummary(): array
	{
		$cfg = $this->acyConfigAll();

		return [
			'mailer_method' => $cfg['mailer_method'] ?? '',
			'from_email'    => $cfg['from_email'] ?? '',
			'from_name'     => $cfg['from_name'] ?? '',
			'queue_type'    => $cfg['queue_type'] ?? '',
			'active_cron'   => (int) ($cfg['active_cron'] ?? 0),
		];
	}

	// --------------------------------------------------------------- helpers

	protected function acyLimit(array $arguments, int $default = 50, int $max = 500): int
	{
		$l = (int) ($arguments['limit'] ?? $default);

		return max(1, min($max, $l));
	}

	protected function acyOffset(array $arguments): int
	{
		return max(0, (int) ($arguments['offset'] ?? 0));
	}

	/**
	 * A message from AcyMailing's $class->errors or a caught exception, safe to
	 * hand to the AI. AcymClass::save() puts the raw database error (SQL, real
	 * table prefix) into errors; only Super Users see that, and even then with
	 * server paths and the prefix replaced, as MCP for J's ErrorText does.
	 */
	protected function acyCleanVendorError(string $message, User $actor): string
	{
		$et = 'Cybersalt\\Component\\Csmcpforj\\Administrator\\MCP\\ErrorText';
		if (class_exists($et) && method_exists($et, 'clean')) {
			$message = $et::clean($message);
		}

		if (!$actor->authorise('core.admin') && preg_match('/SQLSTATE|error in your SQL syntax|Duplicate entry|Unknown column|Table \'[^\']*\' doesn\'t exist|#__\w|mysqli|PDOException|Deadlock found|Lock wait timeout|Data too long/', $message)) {
			return 'AcyMailing reported a database error. A Super User can see the details in AcyMailing or the site\'s logs.';
		}

		return $message;
	}

	/** @param array<int,mixed> $errors */
	protected function acyCleanVendorErrors(array $errors, User $actor): array
	{
		return array_values(array_map(fn ($m): string => $this->acyCleanVendorError(\is_scalar($m) ? (string) $m : (string) json_encode($m), $actor), $errors));
	}

	/** Refusal used by every tool that can send or destroy something. */
	protected function acyConfirmRequired(string $what): ToolResult
	{
		return ToolResult::error($what . ' This tool will not act without confirm: true. Re-run with confirm: true once you have reviewed the dry-run output.');
	}

	protected function acyNullDate(?string $d): ?string
	{
		if ($d === null || $d === '' || str_starts_with($d, '0000-00-00')) {
			return null;
		}

		return $d;
	}
}
